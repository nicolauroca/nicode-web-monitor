<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
final class GuidedMaintenance
{
    public function __construct(private DatabaseInterface $db,private CredentialVault $vault,private User $user,private ?ControlClient $client=null,private int $providerBudgetMs=30000){}
    /** Read-only local preflight. It does not claim that a remote grant remains valid. */
    public function ready(int $site,string $capability):void{
        $spec=CapabilityPolicy::get($capability);SiteAccess::permit($this->user,$site,$spec['acl']);
        $row=$this->db->setQuery('SELECT * FROM #__nwm_sites WHERE id='.$site)->loadAssoc();if(!$row)throw new \RuntimeException('Site missing');
        $sealed=$this->db->setQuery('SELECT credential FROM #__nwm_'.$spec['table'].'_credentials WHERE site='.$site)->loadResult();if(!$sealed)throw new \RuntimeException('capability_not_accepted');
        $token=$this->vault->open($row['site_id'].$spec['suffix'],$sealed);
        if($row['connection_type']==='local'){$plugin=$this->db->setQuery("SELECT enabled,params FROM #__extensions WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor'")->loadAssoc();$settings=json_decode($plugin['params']??'{}',true);if(!$plugin||!(int)$plugin['enabled']||($settings['site_id']??'')!==$row['site_id']||!CapabilityPolicy::authenticate($capability,$token,$settings))throw new \RuntimeException('action_not_permitted');}
    }
    public function call(int $site,string $capability,string $action,array $fields=[],bool $write=false,bool $confirmed=false,?string $localArchive=null):array{
        $spec=CapabilityPolicy::get($capability);
        [$expected,$verb]=CapabilityPolicy::ACTIONS[$action]??throw new \InvalidArgumentException('Invalid action');
        if($capability!==$expected||$write!==($verb==='POST'))throw new \InvalidArgumentException('Invalid action capability or method');
        SiteAccess::permit($this->user,$site,$spec['acl']);
        if($capability==='filemanage')SiteAccess::permit($this->user,$site,'nwm.files');
        if($capability==='usermanage')SiteAccess::permit($this->user,$site,'nwm.users');
        if($this->user->guest||$this->user->block||!$this->user->authorise('core.manage','com_nicodewebmonitor')||!$this->user->authorise($spec['acl'],'com_nicodewebmonitor')||($write&&!$confirmed))throw new \RuntimeException('Access denied',403);
        $row=$this->db->setQuery('SELECT * FROM #__nwm_sites WHERE id='.$site)->loadAssoc();
        if(!$row)throw new \RuntimeException('Site missing');
        $sealed=$this->db->setQuery('SELECT credential FROM #__nwm_'.$spec['table'].'_credentials WHERE site='.$site)->loadResult();
        if(!$sealed)throw new \RuntimeException('capability_not_accepted');
        $token=$this->vault->open($row['site_id'].$spec['suffix'],$sealed);
        if($row['connection_type']==='local'){
            $plugin=$this->db->setQuery("SELECT enabled,params FROM #__extensions WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor'")->loadAssoc();
            $settings=json_decode($plugin['params']??'{}',true);
            if(!$plugin||!(int)$plugin['enabled']||($settings['site_id']??'')!==$row['site_id']||!CapabilityPolicy::authenticate($capability,$token,$settings))throw new \RuntimeException('action_not_permitted');
            if(in_array($capability,['clonesource','clonetarget'],true))return (new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeClone($this->db,\Joomla\CMS\Factory::getApplication()->get('secret'),$capability,hash('sha256',$token)))->handle($action,$fields);
            if($capability==='autoupdates')return (new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\AutomaticUpdates($this->db,$settings,new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\ProviderUpdates($this->db,new \Nicode\Plugin\System\NicodeWebMonitor\Connection\SafeHttp(),JVERSION,$this->providerBudgetMs)))->handle($action,$fields);
            if($capability==='deployments')return (new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\DeploymentProvider($this->db,$settings))->handle($action,$fields,$localArchive);
            if($capability==='updates'){
                $provider=new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\ProviderUpdates($this->db,new \Nicode\Plugin\System\NicodeWebMonitor\Connection\SafeHttp(),JVERSION,$this->providerBudgetMs);
                if($action==='offers')return ['items'=>array_map(static fn($offer)=>array_intersect_key($offer,array_flip(['extension_id','from','to','hash_algorithm'])),$provider->offers((int)$fields['extension_id']))];
                if($action==='prepare_update')return $provider->prepare((int)$fields['extension_id'],$fields['from'],$fields['to'],$settings,(bool)\Joomla\CMS\Factory::getConfig()->get('offline'));
                throw new \RuntimeException('action_not_permitted');
            }
            if($capability==='core'){
                if($action==='core_cancel')return (new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\CoreDispatch($settings['update_storage']??'',new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\MaintenanceGate($settings['maintenance_storage']??'',JPATH_ROOT),JPATH_ROOT))->cancel($fields['operation'],$fields['expected_plan']);
                $provider=new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\CoreProvider($this->db,$settings,new \Nicode\Plugin\System\NicodeWebMonitor\Connection\SafeHttp());
                if($action==='core_offers')return ['items'=>array_map(static fn($o)=>array_intersect_key($o,array_flip(['extension_id','from','to','hash_algorithm'])),$provider->offers())];
                if($action==='core_prepare'&&$write)return $provider->prepare($fields['from'],$fields['to'],(bool)\Joomla\CMS\Factory::getConfig()->get('offline'));
                throw new \RuntimeException('action_not_permitted');
            }
            if($capability==='backups'&&in_array($action,['backup_profiles','backup_start','backup_step','backup_status'],true))return (new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\BackupProvider($this->db,$settings))->handle($action,$fields);
            if(in_array($capability,['files','filemanage'],true))return (new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeRemoteFiles($this->db,\Joomla\CMS\Factory::getApplication()->get('secret'),$capability,hash('sha256',$token)))->handle($action,$fields);
            if(in_array($capability,['users','usermanage'],true))return (new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeRemoteUsers($this->db,\Joomla\CMS\Factory::getApplication()->get('secret'),$capability,hash('sha256',$token)))->handle($action,$fields);
            if($capability==='access')return (new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeAdminAccess($this->db,\Joomla\CMS\Factory::getApplication()->get('secret'),$settings['access_token_hash']??''))->handle($action,$fields);
            if($capability==='adminactivity')return (new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeAdminActivity($this->db,\Joomla\CMS\Factory::getApplication()->get('secret'),$settings['activity_token_hash']??''))->feed(filter_var($fields['after'],FILTER_VALIDATE_INT)===false?-1:(int)$fields['after']);
            if($capability==='security')return (new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeSecurity($this->db,$settings))->handle($action,$fields);
            if($capability==='integrity')return (new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeIntegrity($this->db,$settings))->handle($action,$fields);
            if($capability==='lifecycle')return (new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeLifecycle($this->db,$settings))->handle($action,$fields);
            if($capability!=='actions')throw new \RuntimeException('Use independent maintenance worker for the central site');
            return (new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeActions($settings))->run($action,$fields);
        }
        if($localArchive!==null)throw new \RuntimeException('local_transport_only');
        return ($this->client??new ControlClient())->call($row,$token,$action,$fields,$write);
    }
}
