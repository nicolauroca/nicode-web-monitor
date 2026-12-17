<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeConnector\Administrator\Service;
use Joomla\CMS\Factory;use Joomla\CMS\User\User;use Joomla\Database\DatabaseInterface;
use Nicode\Plugin\System\NicodeWebMonitor\Maintenance as M;
use Nicode\Component\NicodeConnector\Administrator\Connection\PublicAddress;

/** Local Root consent only. Central selects labels and never supplies paths or database credentials. */
final class CloneSetup
{
    public function __construct(private DatabaseInterface $db,private User $user,#[\SensitiveParameter] private string $secret) {}
    private function permit():void {$fresh=new User((int)$this->user->id);if($fresh->guest||$fresh->block||$fresh->requireReset||!$fresh->authorise('core.admin'))throw new \RuntimeException('Access denied',403);}
    private function params():array {return json_decode($this->db->setQuery("SELECT params FROM #__extensions WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor'")->loadResult()??'{}',true,64,JSON_THROW_ON_ERROR);}
    private function save(array $p):void {$this->db->setQuery('UPDATE #__extensions SET params='.$this->db->quote(json_encode($p,JSON_THROW_ON_ERROR))." WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor'")->execute();}
    private function native():M\NativeClone {return new M\NativeClone($this->db,$this->secret);}
    private function locked(\Closure $callback):mixed {$key=$this->db->quote('nwm-connector:'.substr(hash('sha256',$this->db->getPrefix().JPATH_ROOT),0,40));if(!(int)$this->db->setQuery('SELECT GET_LOCK('.$key.',0)')->loadResult())throw new \RuntimeException('clone_busy');try{return $callback();}finally{$this->db->setQuery('SELECT RELEASE_LOCK('.$key.')')->loadResult();}}
    private function roots():array {$roots=[JPATH_ROOT];$document=$_SERVER['DOCUMENT_ROOT']??'';if(is_string($document)&&$document!==''&&is_dir($document))$roots[]=realpath($document);return array_values(array_unique($roots));}
    private static function normal(string $path):string {return strtolower(str_replace('\\','/',rtrim($path,'/\\')));}
    private function directory(string $input,array $roots,bool $empty):string {
        $path=str_replace('\\','/',rtrim(trim($input),'/\\'));if(!preg_match('~^(?:[A-Za-z]:/|/)~',$path)||str_starts_with($path,'//')||str_contains($path,"\0")||preg_match('~(?:^|/)\.\.?(/|$)~',$path)||is_link($path))throw new \RuntimeException('clone_storage_invalid');
        if(!is_dir($path)){
            if(file_exists($path)||!($parent=realpath(dirname($path)))||is_link(dirname($path)))throw new \RuntimeException('clone_storage_invalid');$candidate=str_replace('\\','/',$parent).'/'.basename($path);if(self::normal($candidate)!==self::normal($path))throw new \RuntimeException('clone_storage_invalid');
            // Validate the final new directory before creating it, including a parent shared with a web root.
            foreach($roots as $web){$root=realpath($web);if(!$root)throw new \RuntimeException('clone_storage_invalid');$a=self::normal($candidate);$b=self::normal($root);if($a===$b||str_starts_with($a,$b.'/')||str_starts_with($b,$a.'/'))throw new \RuntimeException('clone_storage_invalid');}
            if(!mkdir($candidate,0700))throw new \RuntimeException('clone_storage_invalid');$path=$candidate;
        }
        $path=M\CloneStore::privateRoot($path,$roots);if($empty&&scandir($path)!==['.','..'])throw new \RuntimeException('clone_destination_not_empty');return $path;
    }
    private static function urls(string $text):array {
        if(strlen($text)>32768)throw new \RuntimeException('clone_plan_invalid');$out=[];foreach(preg_split('/\r?\n/',trim($text)) as $line){$line=trim($line);if($line==='')continue;$out[]=PublicAddress::url($line);}if(count($out)>20)throw new \RuntimeException('clone_limit');$out=array_values(array_unique($out));sort($out,SORT_STRING);return $out;
    }
    public function state():array {
        $this->permit();$p=$this->params();$profiles=[];foreach($p['clone_profiles']??[] as $id=>$row){$public=array_intersect_key($row,array_flip(['id','label','revision','enabled','root','administrator_email','source_urls']));$database=json_decode((new CredentialVault($this->secret))->open('clone-profile:'.$id,$row['database']),true,16,JSON_THROW_ON_ERROR);unset($database['password']);$profiles[]=$public+['database'=>$database];}
        $web=$this->roots();$parent=dirname(end($web));return ['storage'=>$p['clone_storage']??'','url'=>$p['clone_url']??'','recommended'=>str_replace('\\','/',$parent).'/nicode-clones-'.substr(hash_hmac('sha256',JPATH_ROOT,$this->secret),0,16),'source'=>$p['clone_source_policy']??[],'profiles'=>$profiles,'records'=>$this->native()->localRecords()];
    }
    public function storage(string $path,string $ownUrl,bool $confirmed):void {
        $this->permit();if(!$confirmed)throw new \RuntimeException('clone_confirmation');$ownUrl=PublicAddress::url($ownUrl);
        $this->locked(function()use($path,$ownUrl){$p=$this->params();if(!empty($p['clone_storage'])&&self::normal($p['clone_storage'])!==self::normal($path)){
                $vault=new M\CredentialVault($this->secret);$store=new M\CloneStore($p['clone_storage'],$this->roots(),$vault->seal(...),$vault->open(...));if($store->operations('source')||$store->operations('target'))throw new \RuntimeException('clone_busy');
            }
            if(!empty($p['clone_url'])&&$p['clone_url']!==$ownUrl)$this->native()->assertRetirable();$p['clone_storage']=$this->directory($path,$this->roots(),false);$p['clone_url']=$ownUrl;
            if(empty($p['maintenance_storage'])){$gate=$p['clone_storage'].'/gate';if(is_link($gate)||(!is_dir($gate)&&!mkdir($gate,0700)))throw new \RuntimeException('clone_storage_invalid');new M\MaintenanceGate($gate,JPATH_ROOT);$p['maintenance_storage']=$gate;}
            $this->save($p);
        });
    }
    public function source(bool $enabled,string $targets,string $revision,bool $confirmed):void {
        $this->permit();if(!$confirmed)throw new \RuntimeException('clone_confirmation');$urls=self::urls($targets);if($enabled&&!$urls)throw new \RuntimeException('clone_plan_invalid');$this->locked(function()use($enabled,$urls,$revision){$p=$this->params();if(($p['clone_source_policy']['revision']??'')!==$revision)throw new \RuntimeException('clone_plan_changed');if(empty($p['clone_storage']))throw new \RuntimeException('clone_storage_invalid');$p['clone_source_policy']=['actor'=>(int)$this->user->id,'enabled'=>$enabled,'revision'=>bin2hex(random_bytes(16)),'targets'=>$urls];$this->save($p);});
    }
    public function profile(string $slot,string $label,string $root,#[\SensitiveParameter] array $database,string $email,string $sources,string $revision,bool $confirmed):string {
        $this->permit();if(!$confirmed)throw new \RuntimeException('clone_confirmation');if($slot==='')$slot=bin2hex(random_bytes(16));if(!preg_match('/^[a-f0-9]{32}$/D',$slot)||!mb_check_encoding($label,'UTF-8')||mb_strlen(trim($label))<1||mb_strlen($label)>120||preg_match('/[\x00-\x1f\x7f]/',$label)||strlen($email)>100||!filter_var($email,FILTER_VALIDATE_EMAIL)||preg_match('/^clone-user-[0-9]+@example\.invalid$/iD',$email))throw new \RuntimeException('clone_plan_invalid');$urls=self::urls($sources);if(!$urls)throw new \RuntimeException('clone_plan_invalid');
        return $this->locked(function()use($slot,$label,$root,$database,$email,$urls,$revision){$p=$this->params();if(empty($p['clone_storage']))throw new \RuntimeException('clone_storage_invalid');$old=$p['clone_profiles'][$slot]??null;if(($old['revision']??'')!==$revision)throw new \RuntimeException('clone_plan_changed');if(!$old&&count($p['clone_profiles']??[])>=10)throw new \RuntimeException('clone_limit');
            $vault=new CredentialVault($this->secret);if(($database['password']??'')===''&&$old){$prior=json_decode($vault->open('clone-profile:'.$slot,$old['database']),true,16,JSON_THROW_ON_ERROR);if(array_intersect_key($database,array_flip(['host','port','user','database','ca']))===array_intersect_key($prior,array_flip(['host','port','user','database','ca'])))$database['password']=$prior['password'];}
            $database=M\CloneConfiguration::database($database);$connection=M\CloneConfiguration::connect($database);try{M\CloneDatabase::preflight($connection);}finally{$connection->close();}$path=$this->directory($root,[...$this->roots(),$p['clone_storage']],true);foreach($p['clone_profiles']??[] as $other=>$profile)if($other!==$slot){$a=self::normal($profile['root']);$b=self::normal($path);if($a===$b||str_starts_with($a,$b.'/')||str_starts_with($b,$a.'/'))throw new \RuntimeException('clone_storage_invalid');}
            $p['clone_profiles'][$slot]=['id'=>$slot,'actor'=>(int)$this->user->id,'label'=>trim($label),'revision'=>bin2hex(random_bytes(16)),'enabled'=>true,'root'=>$path,'database'=>$vault->seal('clone-profile:'.$slot,json_encode($database,JSON_THROW_ON_ERROR)),'administrator_email'=>$email,'source_urls'=>$urls];$this->save($p);return $slot;
        });
    }
    public function disable(string $slot,string $revision,bool $confirmed):void {
        $this->permit();if(!$confirmed)throw new \RuntimeException('clone_confirmation');$this->locked(function()use($slot,$revision){$p=$this->params();if(!isset($p['clone_profiles'][$slot])||$p['clone_profiles'][$slot]['revision']!==$revision)throw new \RuntimeException('clone_plan_changed');$p['clone_profiles'][$slot]['enabled']=false;$p['clone_profiles'][$slot]['revision']=bin2hex(random_bytes(16));$this->save($p);});
    }
    public function retireProfile(string $slot,string $revision,bool $confirmed):void {
        $this->permit();if(!$confirmed)throw new \RuntimeException('clone_confirmation');$this->locked(function()use($slot,$revision){$p=$this->params();$profile=$p['clone_profiles'][$slot]??null;if(!$profile||$profile['revision']!==$revision||$profile['enabled']!==false)throw new \RuntimeException('clone_plan_changed');$vault=new M\CredentialVault($this->secret);$store=new M\CloneStore($p['clone_storage'],$this->roots(),$vault->seal(...),$vault->open(...));foreach($store->operations('target') as $op){$d=$store->read('target',$op)['data'];if($d['binding']['slot']===$slot&&!in_array($d['state'],['complete','cancelled','revoked','reviewed','expired'],true))throw new \RuntimeException('clone_busy');}unset($p['clone_profiles'][$slot]);$this->save($p);});
    }
    public function cancel(string $role,string $op,bool $confirmed):void {$this->permit();$this->native()->cancelLocal($role,$op,$confirmed);}
    public function review(string $role,string $op):array {$this->permit();return $this->native()->localReview($role,$op);}
    public function resolve(string $role,string $op,string $hash,bool $confirmed):void {$this->permit();$this->native()->resolveLocal($role,$op,$hash,$confirmed);}
    public function access(string $op,bool $confirmed):array {$this->permit();return $this->native()->localAccess($op,$confirmed);}
    public function retireAccess(string $op,bool $confirmed):void {$this->permit();$this->native()->retireLocalAccess($op,$confirmed);}
}
