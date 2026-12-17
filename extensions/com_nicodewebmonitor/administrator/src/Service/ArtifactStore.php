<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;

/** Local administrator-approved code, private bytes, per-target expiring download leases. */
final class ArtifactStore
{
    public function __construct(private DatabaseInterface $db,private string $secret,private ?string $testStorage=null) {}
    public function directory(): string
    {
        $path=$this->testStorage??rtrim(sys_get_temp_dir(),'/\\').'/nicode-artifacts-'.substr(hash_hmac('sha256',JPATH_ROOT,$this->secret),0,32);
        if (is_link($path)) throw new \RuntimeException('private_storage_unavailable');
        if (!is_dir($path)&&!mkdir($path,0700)) throw new \RuntimeException('private_storage_unavailable');
        $real=realpath($path);$site=realpath(JPATH_ROOT);
        $a=strtolower(str_replace('\\','/',$real));$b=strtolower(str_replace('\\','/',$site));
        if (!$real||$a===$b||str_starts_with($a,$b.'/')||str_starts_with($b,$a.'/')) throw new \RuntimeException('private_storage_unavailable');
        return $real;
    }
    public function path(string $id): string { if(!preg_match('/^[a-f0-9]{32}$/D',$id))throw new \InvalidArgumentException('invalid_artifact');return $this->directory().'/'.$id.'.zip'; }
    public function add(User $user,string $source,string $label,array $profile,bool $confirmed): string
    {
        if($user->guest||$user->block||!$user->authorise('core.admin')||!$confirmed)throw new \RuntimeException('Local root approval required',403);
        $profile=DeploymentPlan::profile($profile);$label=trim($label);
        if($label===''||strlen($label)>120||preg_match('/[\x00-\x1f\x7f]/',$label)||!is_file($source)||is_link($source)||filesize($source)>67108864)throw new \InvalidArgumentException('invalid_package');
        $dir=$this->directory();if(is_link($dir.'/catalog.lock'))throw new \RuntimeException('private_storage_unavailable');$lock=fopen($dir.'/catalog.lock','c');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB)){if($lock)fclose($lock);throw new \RuntimeException('catalog_busy');}
        try{
            $size=0;$count=0;foreach(new \DirectoryIterator($dir) as $entry){if($entry->isDot()||$entry->getFilename()==='catalog.lock')continue;if($entry->isLink()||!$entry->isFile()||!preg_match('/^[a-f0-9]{32}\.zip$/D',$entry->getFilename()))throw new \RuntimeException('private_storage_unavailable');$size+=$entry->getSize();$count++;}
            if($count>=20||$size+filesize($source)>536870912||disk_free_space($dir)<3*filesize($source)+67108864)throw new \RuntimeException('artifact_quota');
            $hash=hash_file('sha256',$source);$report=DeploymentArchive::inspect($source,$hash);$report['code_analysis']=PackageCodeReview::inspect($source,$hash);$id=bin2hex(random_bytes(16));$path=$this->path($id);
            $out=fopen($path,'xb');if(!$out)throw new \RuntimeException('private_storage_unavailable');
            try{$in=fopen($source,'rb');if(!$in)throw new \RuntimeException('upload_unavailable');try{if(stream_copy_to_stream($in,$out)!==$report['bytes']||!fflush($out)||!fsync($out))throw new \RuntimeException('artifact_not_durable');}finally{fclose($in);}}finally{fclose($out);}
            try{
                if(!hash_equals($hash,hash_file('sha256',$path)))throw new \RuntimeException('package_integrity_failed');
                chmod($path,0600);
                $row=(object)['id'=>$id,'label'=>$label,'sha256'=>$hash,'bytes'=>$report['bytes'],'state'=>'review','report'=>json_encode($report,JSON_THROW_ON_ERROR),'profile'=>json_encode($profile,JSON_THROW_ON_ERROR),'created_by'=>(int)$user->id,'created_at'=>time()];$this->db->insertObject('#__nwm_artifacts',$row);
            }catch(\Throwable $e){unlink($path);throw $e;}
            return $id;
        }finally{flock($lock,LOCK_UN);fclose($lock);}
    }
    public function get(string $id): array
    {
        $this->path($id);$row=$this->db->setQuery('SELECT * FROM #__nwm_artifacts WHERE id='.$this->db->quote($id))->loadAssoc();
        if(!$row||$row['state']!=='approved')throw new \RuntimeException('artifact_unavailable');
        $report=json_decode($row['report'],true,32,JSON_THROW_ON_ERROR);$analysis=$report['code_analysis']??[];
        if(!PackageCodeReview::eligible($analysis)||!hash_equals($row['sha256'],$analysis['package_sha256'])||!hash_equals($analysis['review_hash'],(string)($report['code_approval']['review_hash']??'')))throw new \RuntimeException('artifact_review_required');
        return $row;
    }
    public function review(User $user,string $id):array
    {
        if($user->guest||$user->block||!$user->authorise('core.manage','com_nicodewebmonitor')||!$user->authorise('nwm.deploy','com_nicodewebmonitor'))throw new \RuntimeException('Access denied',403);
        $this->path($id);$row=$this->db->setQuery("SELECT * FROM #__nwm_artifacts WHERE state IN ('review','approved') AND id=".$this->db->quote($id))->loadAssoc();if(!$row)throw new \RuntimeException('artifact_unavailable');return $row;
    }
    public function approve(User $user,string $id,string $reviewHash,bool $confirmed,bool $risks):void
    {
        $user=new User((int)$user->id);if($user->guest||$user->block||$user->requireReset||!$user->authorise('core.admin')||!$confirmed)throw new \RuntimeException('Root confirmation required',403);
        $row=$this->review($user,$id);$report=json_decode($row['report'],true,32,JSON_THROW_ON_ERROR);$a=$report['code_analysis']??[];
        if(!PackageCodeReview::eligible($a)||!hash_equals($a['review_hash'],$reviewHash)||!hash_equals($row['sha256'],$a['package_sha256']))throw new \RuntimeException('artifact_review_required');
        if(array_filter($a['findings'],static fn($f)=>$f['severity']!=='info')&&!$risks)throw new \RuntimeException('artifact_risk_confirmation_required');
        $fresh=PackageCodeReview::inspect($this->path($id),$row['sha256']);if(!hash_equals($reviewHash,$fresh['review_hash']))throw new \RuntimeException('artifact_review_changed');
        if($row['state']==='approved')return;
        $report['code_approval']=['actor'=>(int)$user->id,'at'=>time(),'review_hash'=>$reviewHash,'risks_confirmed'=>$risks];$this->db->setQuery("UPDATE #__nwm_artifacts SET state='approved',report=".$this->db->quote(json_encode($report,JSON_THROW_ON_ERROR)).' WHERE id='.$this->db->quote($id)." AND state='review'")->execute();if($this->db->getAffectedRows()!==1)throw new \RuntimeException('artifact_review_changed');
    }
    public function recent(User $user): array
    {
        if($user->guest||$user->block||!$user->authorise('nwm.deploy','com_nicodewebmonitor')||!$user->authorise('core.manage','com_nicodewebmonitor'))throw new \RuntimeException('Access denied',403);
        return $this->db->setQuery("SELECT id,label,sha256,bytes,created_at,state FROM #__nwm_artifacts WHERE state IN ('review','approved') ORDER BY created_at DESC",0,20)->loadAssocList();
    }
    public function retire(User $user,string $id,bool $confirmed): void
    {
        if($user->guest||$user->block||!$user->authorise('core.admin')||!$confirmed)throw new \RuntimeException('Root confirmation required',403);
        $this->review($user,$id);
        $active=(int)$this->db->setQuery('SELECT COUNT(*) FROM #__nwm_deployment_targets t JOIN #__nwm_deployments d ON d.id=t.deployment WHERE d.artifact='.$this->db->quote($id)." AND (t.state NOT IN ('verified','cancelled','excluded') OR t.lease_until>=".time().')')->loadResult();
        if($active)throw new \RuntimeException('Retain archives while operations or download leases remain active');
        $path=$this->path($id);if(is_link($path)||!is_file($path)||!unlink($path))throw new \RuntimeException('Archive removal unavailable');
        $this->db->setQuery("UPDATE #__nwm_artifacts SET state='retired' WHERE id=".$this->db->quote($id))->execute();
    }
    /** Return an already opened file so delivery does not reopen a different pathname. */
    public function download(array $server,array $query): array
    {
        if(!in_array(strtolower((string)($server['HTTPS']??'')),['on','1'],true)||($server['REQUEST_METHOD']??'')!=='GET'||array_diff(array_keys($query),['option','task','lease'])||!preg_match('/^[a-f0-9]{32}$/D',$query['lease']??'')||!preg_match('/^Bearer ([a-f0-9]{64})$/D',$server['HTTP_AUTHORIZATION']??'',$m))throw new \RuntimeException('Download denied',403);
        $row=$this->db->setQuery('SELECT t.lease_hash,t.lease_until,a.id,a.sha256,a.bytes FROM #__nwm_deployment_targets t JOIN #__nwm_deployments d ON d.id=t.deployment JOIN #__nwm_artifacts a ON a.id=d.artifact WHERE t.lease='.$this->db->quote($query['lease'])." AND a.state='approved' AND d.state<>'cancelled'")->loadAssoc();
        if(!$row||(int)$row['lease_until']<time()||!hash_equals($row['lease_hash'],hash('sha256',$m[1])))throw new \RuntimeException('Download denied',403);
        $this->get($row['id']);
        $path=$this->path($row['id']);if(!is_file($path)||is_link($path)||filesize($path)!==(int)$row['bytes']||!hash_equals($row['sha256'],hash_file('sha256',$path)))throw new \RuntimeException('Artifact unavailable',409);
        $file=fopen($path,'rb');if(!$file)throw new \RuntimeException('Artifact unavailable',409);
        return ['file'=>$file,'bytes'=>(int)$row['bytes']];
    }
}
