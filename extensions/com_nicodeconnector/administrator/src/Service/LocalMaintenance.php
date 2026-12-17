<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeConnector\Administrator\Service;

use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;

/** Local administrator establishes a short maintenance window; remote requests cannot attest it. */
final class LocalMaintenance
{
    public function __construct(private DatabaseInterface $db,private string $secret){}
    public function state():array{
        $p=$this->params();
        return ['recommended'=>rtrim(sys_get_temp_dir(),'/\\').'/nicode-'.substr(hash_hmac('sha256',JPATH_ROOT,$this->secret),0,32),
            'control_allowed'=>(array)$p->get('control_allowed',[]),
            'storage'=>(string)$p->get('maintenance_root',''),'window_until'=>(int)$p->get('maintenance_window_until',0),
            'extension_window_until'=>(int)$p->get('extension_window_until',0),'deployment_window_until'=>(int)$p->get('deployment_window_until',0),'offline'=>(bool)\Joomla\CMS\Factory::getConfig()->get('offline')];
    }
    public function prepare(User $user,string $path,bool $privateConfirmed,bool $writersStopped,bool $recoveryVerified,bool $setOffline,int $deploymentMinutes=15):void{
        $this->locked(fn()=>$this->prepareUnlocked($user,$path,$privateConfirmed,$writersStopped,$recoveryVerified,$setOffline,$deploymentMinutes));
    }
    private function prepareUnlocked(User $user,string $path,bool $privateConfirmed,bool $writersStopped,bool $recoveryVerified,bool $setOffline,int $deploymentMinutes):void{
        if((int)$this->db->setQuery("SELECT COUNT(*) FROM #__nwm_connector_file_operations WHERE state IN ('executing','verifying','uncertain')")->loadResult())throw new \RuntimeException('Revisa primero el cambio de archivos pendiente en Conector → Archivos.');
        if((int)$this->db->setQuery("SELECT COUNT(*) FROM #__nwm_connector_user_operations WHERE state IN ('executing','verifying','uncertain')")->loadResult())throw new \RuntimeException('Revisa primero el cambio de usuarios pendiente en Conector → Usuarios.');
        if($user->guest||$user->block||!$user->authorise('core.admin')||!$privateConfirmed||!$writersStopped||!$recoveryVerified)throw new \RuntimeException('Local confirmation required',403);
        $existing=$this->params()->toArray();
        if(!empty($existing['maintenance_storage'])&&is_dir($existing['maintenance_storage'])){
            $gate=new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\MaintenanceGate($existing['maintenance_storage'],JPATH_ROOT);
            if($gate->currentOwner()!==null)throw new \RuntimeException('local_maintenance_reserved');
        }
        if(!empty($existing['update_storage'])&&(file_exists($existing['update_storage'].'/automatic-window.json')||is_link($existing['update_storage'].'/automatic-window.json'))){
            $automatic=(new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\AutomaticWindow($this->db,$existing))->state();
            if($automatic&&!in_array($automatic['state'],['available','finished'],true))throw new \RuntimeException('Review the automatic window first');
        }
        if(!in_array($deploymentMinutes,[15,60,240],true))throw new \InvalidArgumentException('Invalid deployment window');
        $path=$path!==''?$path:$this->state()['recommended'];
        $path=str_replace('\\','/',$path);
        if(!preg_match('~^(?:[A-Za-z]:/|/)~',$path)||str_starts_with($path,'//')||str_contains($path,"\0")||is_link($path))throw new \RuntimeException('Private directory required');
        if(!is_dir($path)&&!mkdir($path,0700))throw new \RuntimeException('Cannot create private directory');
        $root=realpath($path);$web=realpath(JPATH_ROOT);$a=strtolower(str_replace('\\','/',$root));$b=strtolower(str_replace('\\','/',$web));
        if($a===$b||str_starts_with($a,$b.'/')||str_starts_with($b,$a.'/'))throw new \RuntimeException('Private directory overlaps web root');
        foreach(['updates','updates/journal','updates/prepared','gate','backups','backups/site-operations','backups/sites','backups/site-trees','backups/site-databases','backups/site-verify'] as $name){
            $child=$root.'/'.$name;if(is_link($child)||(!is_dir($child)&&!mkdir($child,0700)))throw new \RuntimeException('Private directory unavailable');
        }
        if($setOffline){
            $file=JPATH_CONFIGURATION.'/configuration.php';$config=\Joomla\CMS\Factory::getConfig();
            SafeConfiguration::apply($file,$config,hash_file('sha256',$file),['offline'=>true]);
        }
        $p=$this->params();$p->set('maintenance_root',$root);$p->set('update_storage',$root.'/updates');$p->set('backup_storage',$root.'/backups');$p->set('maintenance_storage',$root.'/gate');
        $p->set('maintenance_runner',(int)$user->id);
        $p->set('maintenance_window_until',time()+900);$p->set('extension_window_until',time()+60*$deploymentMinutes);$p->set('deployment_window_until',time()+60*$deploymentMinutes);$p->set('writers_stopped',true);$p->set('recovery_verified',true);$this->save($p);
    }
    public function close(User $user):void{$this->locked(fn()=>$this->closeUnlocked($user));}
    public function policy(User $user,array $allowed):void{
        if($user->guest||$user->block||!$user->authorise('core.admin'))throw new \RuntimeException('Access denied',403);
        $known=['cache_clear','config_read','config_cache','config_debug','config_offline'];
        if(!array_is_list($allowed)||array_diff($allowed,$known))throw new \InvalidArgumentException('Invalid action policy');
        $this->locked(function()use($allowed){$p=$this->params();$p->set('control_allowed',array_values(array_unique($allowed)));$this->save($p);});
    }
    private function closeUnlocked(User $user):void{
        if($user->guest||$user->block||!$user->authorise('core.admin','com_nicodeconnector'))throw new \RuntimeException('Access denied',403);
        $p=$this->params();$p->set('maintenance_window_until',0);$p->set('extension_window_until',0);$p->set('deployment_window_until',0);$p->set('writers_stopped',false);$p->set('recovery_verified',false);$this->save($p);
    }
    private function params():Registry{return new Registry($this->db->setQuery("SELECT params FROM #__extensions WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor'")->loadResult()??'{}');}
    private function save(Registry $p):void{$this->db->setQuery("UPDATE #__extensions SET params=".$this->db->quote($p->toString())." WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor'")->execute();}
    private function locked(\Closure $callback):void{
        $lock=$this->db->quote('nwm-connector:'.substr(hash('sha256',$this->db->getPrefix().JPATH_ROOT),0,40));
        if(!(int)$this->db->setQuery('SELECT GET_LOCK('.$lock.',0)')->loadResult())throw new \RuntimeException('connection_busy');
        try{$callback();}finally{$this->db->setQuery('SELECT RELEASE_LOCK('.$lock.')')->loadResult();}
    }
}
