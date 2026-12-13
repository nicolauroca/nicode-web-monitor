<?php
declare(strict_types=1);
namespace Nicode\Plugin\System\NicodeWebMonitor\Maintenance;
final class NativeActions
{
    public const ALLOWED=['cache_clear','config_read','config_cache','config_debug','config_offline'];
    public function __construct(private array $settings){}
    public function run(string $action,array $input):array{
        if(!in_array($action,['cache_clear','config_preview','config_apply'],true))throw new \InvalidArgumentException('Invalid action');
        $db=\Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);$key=$db->quote('nwm-connector:'.substr(hash('sha256',$db->getPrefix().JPATH_ROOT),0,40));
        if(!(int)$db->setQuery('SELECT GET_LOCK('.$key.',0)')->loadResult())throw new \RuntimeException('Maintenance busy');$file=null;
        try{
            if($action!=='config_preview'&&!empty($this->settings['maintenance_storage'])){
                $dir=$this->settings['maintenance_storage'];$gate=new MaintenanceGate($dir,JPATH_ROOT);$lock=$dir.'/maintenance.lock';
                if(is_link($lock))throw new \RuntimeException('Maintenance busy');$file=fopen($lock,'c');
                if(!$file||!flock($file,LOCK_EX|LOCK_NB)||$gate->currentOwner()!==null)throw new \RuntimeException('Maintenance busy');
            }
            return $this->perform($action,$input);
        }finally{if(is_resource($file)){flock($file,LOCK_UN);fclose($file);}$db->setQuery('SELECT RELEASE_LOCK('.$key.')')->loadResult();}
    }
    private function perform(string $action,array $input):array{
        $allowed=$this->settings['control_allowed']??[];if(is_object($allowed))$allowed=(array)$allowed;
        if($action==='cache_clear'){
            if(!in_array('cache_clear',$allowed,true))throw new \RuntimeException('action_not_permitted');
            $groups=$input['groups'];$safe=['_system','com_content','com_modules','com_plugins','mod_menu','page'];
            if(!is_array($groups)||!array_is_list($groups)||!$groups||count($groups)>6||array_diff($groups,$safe))throw new \InvalidArgumentException();
            foreach(array_unique($groups) as $group)if(!\Joomla\CMS\Factory::getCache($group)->clean())throw new \RuntimeException('cache_clear_failed');
            return ['status'=>'complete','groups'=>array_values(array_unique($groups))];
        }
        if(!in_array('config_read',$allowed,true))throw new \RuntimeException('action_not_permitted');
        $config=\Joomla\CMS\Factory::getConfig();$path=JPATH_CONFIGURATION.'/configuration.php';
        if($action==='config_preview')return SafeConfiguration::read($path,$config);
        $changes=$input['changes'];
        if(!is_array($changes))throw new \InvalidArgumentException();
        foreach(array_keys($changes) as $key){
            $scope=match($key){'caching','cachetime','gzip'=>'config_cache','debug'=>'config_debug','offline'=>'config_offline',default=>throw new \InvalidArgumentException()};
            if(!in_array($scope,$allowed,true))throw new \RuntimeException('action_not_permitted');
        }
        return SafeConfiguration::apply($path,$config,$input['before_hash'],$changes)+['status'=>'complete'];
    }
}
