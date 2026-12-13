<?php
declare(strict_types=1);
namespace Nicode\Plugin\System\NicodeWebMonitor\Maintenance;
use Joomla\Database\DatabaseInterface;
use Joomla\CMS\Factory;
use Nicode\Plugin\System\NicodeWebMonitor\Connection\SafeHttp;
use Nicode\Plugin\System\NicodeWebMonitor\Transport\BackupEndpoint;
/** Akeeba v3 only; local journal reserves every effect and never retries an uncertain step. */
final class BackupProvider
{
    public function __construct(private DatabaseInterface $db,private array $settings,private ?\Closure $api=null){}
    public function handle(string $action,array $input):array{
        if($action==='backup_profiles')return $this->perform($action,$input);
        $op=$input['operation']??'';if(!is_string($op)||!preg_match('/^[a-z0-9-]{8,64}$/D',$op))throw new \InvalidArgumentException();
        $gate=new MaintenanceGate($this->settings['maintenance_storage']??'',JPATH_ROOT);$owner='backup_site:'.$op;
        if($action==='backup_status'&&$gate->currentOwner()!==$owner)return $this->perform($action,$input);
        return $gate->run($owner,fn()=>$this->perform($action,$input));
    }
    private function perform(string $action,array $input):array{
        $manifest=$this->db->setQuery("SELECT manifest_cache FROM #__extensions WHERE type='component' AND element='com_akeebabackup' AND enabled=1")->loadResult();
        if(!$manifest||version_compare(json_decode($manifest,true)['version']??'0','10.5.0','<')||empty($this->settings['backup_api_token']))throw new \RuntimeException('provider_not_available');
        $profiles=array_values(array_unique(array_map('intval',(array)($this->settings['backup_profiles']??[]))));
        if($action==='backup_profiles'){
            $result=[];foreach($profiles as $id){$label=$this->db->setQuery('SELECT description FROM #__akeebabackup_profiles WHERE id='.$id)->loadResult();if(is_string($label))$result[]=['id'=>$id,'label'=>mb_substr($label,0,120)];}return ['provider'=>'akeeba','profiles'=>$result];
        }
        $op=$input['operation']??null;if(!is_string($op)||!preg_match('/^[a-z0-9-]{8,64}$/D',$op))throw new \InvalidArgumentException();
        $base=($this->settings['backup_storage']??'').'/provider';BackupEndpoint::privateDirectory(dirname($base),JPATH_ROOT);
        if(!is_dir($base)&&!mkdir($base,0700))throw new \RuntimeException('Private journal unavailable');BackupEndpoint::privateDirectory($base,JPATH_ROOT);
        $lock=fopen($base.'/lock','c+b');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB)){if($lock)fclose($lock);throw new \RuntimeException('Backup busy');}
        try{
            $path=$base.'/'.$op.'.json';if(is_link($path))throw new \RuntimeException('Invalid journal');
            $state=is_file($path)?json_decode(file_get_contents($path),true,16,JSON_THROW_ON_ERROR):null;
            if($action==='backup_status'){
                if(!$state)return ['operation'=>$op,'status'=>'not_found'];
                if($state['status']==='uncertain'){
                    $row=$this->db->setQuery('SELECT id,status FROM #__akeebabackup_backups WHERE description='.$this->db->quote('Nicode Web Monitor '.$op).' ORDER BY id DESC',0,2)->loadAssocList();
                    if(count($row)===1&&in_array($row[0]['status'],['complete','fail'],true)){$state['status']=$row[0]['status']==='complete'?'complete':'failed';$state['record_id']=(int)$row[0]['id'];$this->write($path,$state);}
                }
                return $this->publicState($state);
            }
            if($action==='backup_start'){
                $profile=$input['profile']??null;if(!is_int($profile)||!in_array($profile,$profiles,true))throw new \InvalidArgumentException();
                if($state){if($state['profile']!==$profile)throw new \RuntimeException('Operation differs');return $this->publicState($state);}
                foreach(new \DirectoryIterator($base) as $entry){if(!$entry->isFile()||$entry->isLink()||$entry->getExtension()!=='json')continue;$other=json_decode(file_get_contents($entry->getPathname()),true);if(in_array($other['status']??'',['running','uncertain'],true))throw new \RuntimeException('Unresolved backup exists');}
                $state=['operation'=>$op,'profile'=>$profile,'status'=>'uncertain','step'=>-1,'progress'=>0,'record_id'=>0,'backupid'=>'','next_at'=>0];$method='startBackup';$payload=['profile'=>$profile,'description'=>'Nicode Web Monitor '.$op];
            }else{
                if($action!=='backup_step'||!$state)throw new \InvalidArgumentException();
                if(!is_int($input['expected_step']??null))throw new \InvalidArgumentException();
                if($input['expected_step']!==$state['step'])return $this->publicState($state);
                if($state['status']!=='running'||$state['next_at']>microtime(true))return $this->publicState($state);
                if(!in_array((int)$state['profile'],$profiles,true))throw new \RuntimeException('action_not_permitted');
                $method='stepBackup';$payload=['backupid'=>$state['backupid']];$state['status']='uncertain';
            }
            $this->write($path,$state); // Durable before API request; a crash cannot re-arm a step.
            try{
                $reply=$this->query($method,$payload);
                if(!is_bool($reply['HasRun']??null)||!is_int($reply['stepNumber']??null)||$reply['stepNumber']<=$state['step']||!is_int($reply['Progress']??null)||$reply['Progress']<0||$reply['Progress']>100||!is_string($reply['backupid']??null)||strlen($reply['backupid'])>256)throw new \RuntimeException('Invalid provider receipt');
                $state['backupid']=$reply['backupid'];$state['step']=$reply['stepNumber'];$state['progress']=$reply['Progress'];$state['record_id']=(int)($reply['BackupID']??$state['record_id']);
                $state['status']=!empty($reply['Error'])?'failed':($reply['HasRun']?'running':'complete');if($state['status']==='complete')$state['completed_at']=time();$state['warnings']=count((array)($reply['Warnings']??[]));$state['next_at']=microtime(true)+max(0,min(60,(int)($reply['sleepTime']??0)/1000));$this->write($path,$state);
            }catch(\Throwable){/* Preserve uncertainty. Status inspection may prove provider completion. */}
            return $this->publicState($state);
        }finally{flock($lock,LOCK_UN);fclose($lock);}
    }
    private function query(string $method,array $payload):array{
        if($this->api)return ($this->api)($method,$payload);
        $user=new \Joomla\CMS\User\User((int)($this->settings['backup_service_user']??0));
        if(!$user->id||$user->block||$user->authorise('core.admin')||!$user->authorise('core.login.api')||$user->authorise('core.api')||!$user->authorise('core.api','com_akeebabackup')||!$user->authorise('akeebabackup.backup','com_akeebabackup')||$user->authorise('akeebabackup.configure','com_akeebabackup')||$user->authorise('akeebabackup.download','com_akeebabackup'))throw new \RuntimeException('provider_not_available');
        $token=(new CredentialVault(Factory::getApplication()->get('secret')))->open('akeeba-api',$this->settings['backup_api_token']);
        $url=$this->settings['backup_api_base'].'/api/index.php/v3/akeebabackup/'.$method;
        $r=(new SafeHttp())->request($url,'POST',['Accept'=>'application/json','Content-Type'=>'application/x-www-form-urlencoded','X-Joomla-Token'=>$token],http_build_query($payload),1048576,30000,0);
        $json=json_decode($r['body'],true,32,JSON_THROW_ON_ERROR);if($r['status']!==200||($json['status']??0)!==200||!is_array($json['data']??null))throw new \RuntimeException('Provider request unconfirmed');return $json['data'];
    }
    private function write(string $path,array $state):void{
        $tmp=$path.'.'.bin2hex(random_bytes(8)).'.tmp';$f=fopen($tmp,'xb');if(!$f)throw new \RuntimeException('Journal unavailable');
        try{$bytes=json_encode($state,JSON_THROW_ON_ERROR);if(fwrite($f,$bytes)!==strlen($bytes)||!fflush($f)||!fsync($f))throw new \RuntimeException('Journal not durable');}finally{fclose($f);}
        try{if(!rename($tmp,$path))throw new \RuntimeException('Journal unavailable');}finally{if(is_file($tmp))unlink($tmp);}
    }
    private function publicState(array $s):array{return array_intersect_key($s,array_flip(['operation','profile','status','step','progress','record_id','warnings','completed_at']))+['completed_at'=>0,'restore_verified'=>false,'provider'=>'akeeba'];}
}
