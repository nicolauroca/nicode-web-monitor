<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeConnector\Administrator\Service;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeIntegrity;
use Nicode\Plugin\System\NicodeWebMonitor\Transport\BackupEndpoint;

/** Local root owns storage/runner. Enabling the independent grant remains a separate decision. */
final class IntegritySetup
{
    public function __construct(private DatabaseInterface $db,private User $user,private string $secret){}
    private function permit():void{if($this->user->guest||$this->user->block||!$this->user->authorise('core.admin'))throw new \RuntimeException('Access denied',403);}
    private function params():array{return json_decode($this->db->setQuery("SELECT params FROM #__extensions WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor'")->loadResult()??'{}',true,32,JSON_THROW_ON_ERROR);}
    public function state():array{
        $this->permit();$p=$this->params();$r=null;if(!empty($p['integrity_storage']))$r=(new NativeIntegrity($this->db,$p))->current();
        return ['ready'=>!empty($p['integrity_storage']),'storage'=>$p['integrity_storage']??'','recommended'=>rtrim(sys_get_temp_dir(),'/\\').'/nicode-integrity-'.substr(hash_hmac('sha256',JPATH_ROOT,$this->secret),0,32),'current'=>$r];
    }
    public function prepare(string $path,bool $confirmed):void{
        $this->permit();if(!$confirmed||!extension_loaded('zip'))throw new \RuntimeException('Local confirmation and ZIP required');
        $this->locked(function()use($path){$p=$this->params();if(!empty($p['integrity_storage']))return;$path=$path!==''?$path:$this->state()['recommended'];$path=str_replace('\\','/',$path);
            if(!preg_match('~^(?:[A-Za-z]:/|/)~',$path)||str_starts_with($path,'//')||str_contains($path,"\0")||is_link($path))throw new \RuntimeException('Private directory required');
            if(!is_dir($path)&&!mkdir($path,0700))throw new \RuntimeException('Private directory unavailable');BackupEndpoint::privateDirectory($path,JPATH_ROOT);
            $p['integrity_storage']=realpath($path);$p['integrity_runner']=(int)$this->user->id;
            $this->db->setQuery('UPDATE #__extensions SET params='.$this->db->quote(json_encode($p,JSON_THROW_ON_ERROR))." WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor'")->execute();
        });
    }
    public function cancel(string $op,bool $confirmed):void{$this->permit();if(!$confirmed)throw new \RuntimeException('Confirmation required');$this->locked(fn()=>(new NativeIntegrity($this->db,$this->params()))->cancel($op));}
    private function locked(\Closure $f):void{$key=$this->db->quote('nwm-connector:'.substr(hash('sha256',$this->db->getPrefix().JPATH_ROOT),0,40));if(!(int)$this->db->setQuery('SELECT GET_LOCK('.$key.',0)')->loadResult())throw new \RuntimeException('Connection busy');try{$f();}finally{$this->db->setQuery('SELECT RELEASE_LOCK('.$key.')')->loadResult();}}
}
