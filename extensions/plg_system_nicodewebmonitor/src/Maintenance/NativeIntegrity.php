<?php
declare(strict_types=1);
namespace Nicode\Plugin\System\NicodeWebMonitor\Maintenance;
use Joomla\CMS\Factory;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Nicode\Plugin\System\NicodeWebMonitor\Connection\SafeHttp;
use Nicode\Plugin\System\NicodeWebMonitor\Transport\BackupEndpoint;

/** One replaceable read-only observation. Only local CLI downloads and reads core files. */
final class NativeIntegrity
{
    public function __construct(private DatabaseInterface $db,private array $settings,private ?SafeHttp $http=null,private ?\Closure $referenceFactory=null){}
    private function root():string{$path=$this->settings['integrity_storage']??'';BackupEndpoint::privateDirectory($path,JPATH_ROOT);return $path;}
    private function read(string $path):array{if(is_link($path)||!is_file($path)||filesize($path)>8388608)throw new \RuntimeException('integrity_record_unavailable');return json_decode(file_get_contents($path),true,32,JSON_THROW_ON_ERROR);}
    private function write(string $path,array $data):void{
        if(is_link($path))throw new \RuntimeException('integrity_record_unavailable');$tmp=$path.'.'.bin2hex(random_bytes(8));$f=fopen($tmp,'xb');if(!$f)throw new \RuntimeException('integrity_storage_unavailable');
        try{$b=json_encode($data,JSON_THROW_ON_ERROR);if(strlen($b)>8388608||fwrite($f,$b)!==strlen($b)||!fflush($f)||!fsync($f))throw new \RuntimeException('integrity_storage_unavailable');}finally{fclose($f);}
        if(!rename($tmp,$path)){unlink($tmp);throw new \RuntimeException('integrity_storage_unavailable');}
    }
    private function lock(\Closure $f):array{
        $path=$this->root().'/scan.lock';if(is_link($path))throw new \RuntimeException('integrity_storage_unavailable');$h=fopen($path,'c');if(!$h||!flock($h,LOCK_EX|LOCK_NB)){if($h)fclose($h);throw new \RuntimeException('integrity_busy');}
        try{return $f();}finally{flock($h,LOCK_UN);fclose($h);}
    }
    private function authorized():void{
        $user=new User((int)($this->settings['integrity_runner']??0));
        if($user->guest||$user->block||!$user->authorise('core.admin')||!preg_match('/^[a-f0-9]{64}$/D',$this->settings['integrity_token_hash']??''))throw new \RuntimeException('integrity_not_prepared');
    }
    private function baseline():string{
        $raw=$this->db->setQuery("SELECT manifest_cache FROM #__extensions WHERE type='file' AND element='joomla'")->loadColumn();
        return hash('sha256',json_encode([JVERSION,$raw,hash_file('sha256',JPATH_ROOT.'/libraries/src/Version.php'),hash_file('sha256',JPATH_ROOT.'/administrator/manifests/files/joomla.xml')],JSON_THROW_ON_ERROR));
    }
    public function start(string $op):array{
        if(!preg_match('/^integrity-[a-f0-9]{32}$/D',$op))throw new \InvalidArgumentException('Invalid scan');$this->authorized();
        return $this->lock(function()use($op){$path=$this->root().'/scan.json';$old=is_file($path)?$this->read($path):null;
            if($old&&$old['operation']===$op)return $this->public($old);
            if($old&&in_array($old['status'],['queued','scanning'],true))throw new \RuntimeException('integrity_busy');
            $counts=array_fill_keys(['matched',...CoreIntegrity::TYPES],0);
            $r=['operation'=>$op,'status'=>'queued','version'=>CoreIntegrity::version(JVERSION),'created_at'=>time(),'completed_at'=>0,'checked'=>0,'total'=>0,'counts'=>$counts,'findings'=>[],'source'=>null,'reason'=>'','baseline'=>$this->baseline(),'credential'=>$this->settings['integrity_token_hash']];
            $this->write($path,$r);return $this->public($r);
        });
    }
    private function public(array $r):array{return CoreIntegrity::receipt($r,$r['operation']);}
    public function status(string $op):array{
        if(!preg_match('/^integrity-[a-f0-9]{32}$/D',$op))throw new \InvalidArgumentException('Invalid scan');$r=$this->read($this->root().'/scan.json');if($r['operation']!==$op)throw new \RuntimeException('integrity_record_unavailable');return $this->public($r);
    }
    public function current():?array{$file=$this->root().'/scan.json';return file_exists($file)?$this->public($this->read($file)):null;}
    public function cancel(string $op):array{
        if(!preg_match('/^integrity-[a-f0-9]{32}$/D',$op))throw new \InvalidArgumentException('Invalid scan');
        return $this->lock(function()use($op){$path=$this->root().'/scan.json';$r=is_file($path)?$this->read($path):null;
            if(!$r||$r['operation']!==$op){if($r&&in_array($r['status'],['queued','scanning'],true))throw new \RuntimeException('integrity_busy');$r=['operation'=>$op,'status'=>'cancelled','version'=>CoreIntegrity::version(JVERSION),'created_at'=>time(),'completed_at'=>time(),'checked'=>0,'total'=>0,'counts'=>array_fill_keys(['matched',...CoreIntegrity::TYPES],0),'findings'=>[],'source'=>null,'reason'=>''];}
            elseif(in_array($r['status'],['queued','scanning'],true)){$r['status']='cancelled';$r['completed_at']=time();}
            $this->write($path,$r);return $this->public($r);
        });
    }
    private function reference(string $version):array{
        if($this->referenceFactory){$ref=($this->referenceFactory)($version);$this->write($this->root().'/reference.json',$ref);return $ref;} // Fixtures only.
        $path=$this->root().'/reference.json';
        if(is_file($path)){$ref=$this->read($path);if(($ref['source']['version']??'')===$version)return $ref;}
        $http=$this->http??new SafeHttp();$reply=$http->request('https://api.github.com/repos/joomla/joomla-cms/releases/tags/'.$version,'GET',['Accept'=>'application/vnd.github+json'],null,1048576,15000);
        if($reply['status']!==200)throw new \RuntimeException('integrity_reference_unavailable');$source=CoreIntegrity::source($version,json_decode($reply['body'],true,32,JSON_THROW_ON_ERROR));$zip=$this->root().'/download.zip';
        if(is_link($zip))throw new \RuntimeException('integrity_storage_unavailable');if(is_file($zip)&&!unlink($zip))throw new \RuntimeException('integrity_storage_unavailable');
        try{$http->request($source['url'],'GET',[],null,134217728,30000,3,$zip);$ref=CoreIntegrity::reference($zip,$source);$this->write($path,$ref);return $ref;}
        finally{if(is_file($zip)&&!is_link($zip))unlink($zip);}
    }
    /** Bounded CLI turn, no changes to any observed site file or configuration. */
    public function tick(int $limit=150,int $budgetMs=2000):array{
        if(PHP_SAPI!=='cli')throw new \RuntimeException('Independent CLI required');$limit=max(1,min(150,$limit));$budgetMs=max(10,min(2000,$budgetMs));
        return $this->lock(function()use($limit,$budgetMs){$path=$this->root().'/scan.json';if(!is_file($path))return ['status'=>'idle'];$r=$this->read($path);if(!in_array($r['status'],['queued','scanning'],true))return $this->public($r);
            $gateLock=null;
            try{
                try{$this->authorized();if(!hash_equals($r['credential'],$this->settings['integrity_token_hash']))throw new \RuntimeException();}catch(\Throwable){$r['status']='revoked';$r['reason']='integrity_permission_revoked';return $this->finish($r);}
                if(!hash_equals($r['baseline'],$this->baseline())){$r['status']='interrupted';$r['reason']='integrity_core_changed';return $this->finish($r);}
                if($r['status']==='queued'){$ref=$this->reference($r['version']);$r['source']=$ref['source'];$r['total']=count($ref['files']);$r['status']='scanning';$this->write($path,$r);return $this->public($r);}
                $ref=$this->read($this->root().'/reference.json');if(($ref['source']??null)!==$r['source'])throw new \RuntimeException('integrity_reference_changed');
                // Cooperate with Nicode writers for this turn without creating a durable effect owner.
                if(!empty($this->settings['maintenance_storage'])){
                    $g=new MaintenanceGate($this->settings['maintenance_storage'],JPATH_ROOT);$lock=$this->settings['maintenance_storage'].'/maintenance.lock';if(is_link($lock))throw new \RuntimeException('integrity_maintenance_busy');$gateLock=fopen($lock,'c');
                    if(!$gateLock||!flock($gateLock,LOCK_EX|LOCK_NB)||$g->currentOwner()!==null){$r['reason']='integrity_maintenance_busy';$this->write($path,$r);return $this->public($r);}
                }
                $start=hrtime(true);$n=0;$bytes=0;$r['reason']='';
                foreach(array_slice($ref['files'],$r['checked'],null,true) as $file=>$expected){
                    if(++$n>$limit||($n>1&&($bytes>8388608||hrtime(true)-$start>$budgetMs*1000000)))break;
                    $kind=CoreIntegrity::observe(JPATH_ROOT,$file,$expected);$r['checked']++;$r['counts'][$kind]++;$bytes+=$expected['bytes'];
                    if($kind!=='matched'&&count($r['findings'])<1000)$r['findings'][]=['path'=>$file,'type'=>$kind];
                }
                if(!hash_equals($r['baseline'],$this->baseline())){$r['status']='interrupted';$r['reason']='integrity_core_changed';return $this->finish($r);}
                if($r['checked']===$r['total']){$r['status']='complete';return $this->finish($r);}$this->write($path,$r);return $this->public($r);
            }catch(\Throwable $e){$r['status']='failed';$r['reason']=in_array($e->getMessage(),['tls_verification_failed','timeout','dns_failed','public_address_required','connection_failed','integrity_reference_unavailable','integrity_checksum_mismatch','integrity_archive_invalid','integrity_limit','integrity_version_mismatch','integrity_reference_changed'],true)?$e->getMessage():'integrity_scan_failed';return $this->finish($r);}
            finally{if(is_resource($gateLock)){flock($gateLock,LOCK_UN);fclose($gateLock);}}
        });
    }
    private function finish(array $r):array{$r['completed_at']=time();$this->write($this->root().'/scan.json',$r);return $this->public($r);}
    public function handle(string $action,array $fields):array{return match($action){'integrity_start'=>$this->start($fields['operation']),'integrity_status'=>$this->status($fields['operation']),'integrity_cancel'=>$this->cancel($fields['operation']),default=>throw new \InvalidArgumentException('Invalid integrity action')};}
}
