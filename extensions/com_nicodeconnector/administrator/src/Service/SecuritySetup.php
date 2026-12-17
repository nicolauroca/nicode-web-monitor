<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeConnector\Administrator\Service;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeSecurity;
use Nicode\Plugin\System\NicodeWebMonitor\Maintenance\SecurityAntivirus;
use Nicode\Plugin\System\NicodeWebMonitor\Transport\BackupEndpoint;

/** Local global root owns scope, private paths and optional antivirus executable. */
final class SecuritySetup
{
    public function __construct(private DatabaseInterface $db,private User $user,private string $secret){}
    private function permit():void{if($this->user->guest||$this->user->block||!$this->user->authorise('core.admin'))throw new \RuntimeException('Access denied',403);}
    private function params(bool $component=false):array{return json_decode($this->db->setQuery("SELECT params FROM #__extensions WHERE ".($component?"type='component' AND element='com_nicodeconnector'":"type='plugin' AND folder='system' AND element='nicodewebmonitor'"))->loadResult()??'{}',true,32,JSON_THROW_ON_ERROR);}
    private function lock(\Closure $f):mixed{$key=$this->db->quote('nwm-connector:'.substr(hash('sha256',$this->db->getPrefix().JPATH_ROOT),0,40));if(!(int)$this->db->setQuery('SELECT GET_LOCK('.$key.',0)')->loadResult())throw new \RuntimeException('security_busy');try{return $f();}finally{$this->db->setQuery('SELECT RELEASE_LOCK('.$key.')')->loadResult();}}
    public function state():array{
        $this->permit();$p=$this->params();$current=null;$storageProblem='';if(!empty($p['security_storage']))try{$current=(new NativeSecurity($this->db,$p))->current();}catch(\Throwable){$storageProblem='security_not_prepared';}$av=null;$problem='';if(!empty($p['security_clamav']))try{$av=(new SecurityAntivirus($p['security_clamav'],$p['security_clamav_database']??''))->facts();}catch(\Throwable){$problem='security_av_configuration';}
        return ['ready'=>!empty($p['security_storage'])&&$storageProblem==='','storage_problem'=>$storageProblem,'storage'=>$p['security_storage']??'','recommended'=>rtrim(sys_get_temp_dir(),'/\\').'/nicode-security-'.substr(hash_hmac('sha256',JPATH_ROOT,$this->secret),0,32),
            'scopes'=>$p['security_scopes']??array_replace(array_fill_keys(SecurityContract::SCOPES,false),array_fill_keys(['core','extensions','added','malware'],true)),
            'revision'=>$p['security_revision']??'','current'=>$current,'clamav'=>$p['security_clamav']??'','database'=>$p['security_clamav_database']??'','av'=>$av,'av_problem'=>$problem,
            'extension_advisories'=>($this->params(true)['extension_advisories']??false)===true,'proc_open'=>function_exists('proc_open')];
    }
    public function save(string $path,array $selected,string $executable,string $database,string $expected,bool $confirmed,bool $advisories):void{
        $this->permit();if(!$confirmed)throw new \RuntimeException('security_review_required');$scope=SecurityContract::scopes($selected);if($scope['core']&&!extension_loaded('zip'))throw new \RuntimeException('security_reference_unavailable');
        $this->lock(function()use($path,$scope,$executable,$database,$expected,$advisories){$p=$this->params();$c=$this->params(true);if(($p['security_revision']??'')!==$expected)throw new \RuntimeException('security_scope_changed');
            if(!empty($p['security_storage']))$path=$p['security_storage'];elseif($path==='')$path=$this->state()['recommended'];$path=str_replace('\\','/',$path);
            if(!preg_match('~^(?:[A-Za-z]:/|/)~',$path)||str_starts_with($path,'//')||str_contains($path,"\0")||is_link($path))throw new \RuntimeException('security_not_prepared');
            \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\SecurityStore::privatePath($path);
            if(!is_dir($path)&&!mkdir($path,0700))throw new \RuntimeException('security_not_prepared');BackupEndpoint::privateDirectory($path,JPATH_ROOT);
            if($executable!==''){if(!$scope['malware'])throw new \RuntimeException('security_av_unavailable');(new SecurityAntivirus($executable,$database))->facts();$executable=realpath($executable);$database=realpath($database);}else $database='';
            $p['security_storage']=realpath($path);$p['security_runner']=(int)$this->user->id;$p['security_scopes']=$scope;$p['security_clamav']=$executable;$p['security_clamav_database']=$database;
            $p['security_revision']=SecurityContract::hash([$p['security_storage'],$p['security_runner'],$scope,$executable,$database]);$c['extension_advisories']=$advisories;
            $this->db->transactionStart(true);try{$this->db->setQuery('UPDATE #__extensions SET params='.$this->db->quote(json_encode($p,JSON_THROW_ON_ERROR))." WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor'")->execute();$this->db->setQuery('UPDATE #__extensions SET params='.$this->db->quote(json_encode($c,JSON_THROW_ON_ERROR))." WHERE type='component' AND element='com_nicodeconnector'")->execute();$this->db->transactionCommit(true);}catch(\Throwable $e){$this->db->transactionRollback(true);throw $e;}
        });
    }
    public function start(bool $confirmed):array{$this->permit();if(!$confirmed)throw new \RuntimeException('security_review_required');$p=$this->params();return (new NativeSecurity($this->db,$p))->start('security-'.bin2hex(random_bytes(16)),time(),$p['security_revision']??'',true);}
    public function cancel(string $op,bool $confirmed):array{$this->permit();if(!$confirmed)throw new \RuntimeException('security_review_required');return (new NativeSecurity($this->db,$this->params()))->cancel($op);}
    public function review(string $op,string $id,string $hash,array $groups,string $reason,bool $confirmed):array{$this->permit();if(!$confirmed)throw new \RuntimeException('security_review_required');return (new NativeSecurity($this->db,$this->params()))->review($op,$id,$hash,$groups,$reason,true);}
}
