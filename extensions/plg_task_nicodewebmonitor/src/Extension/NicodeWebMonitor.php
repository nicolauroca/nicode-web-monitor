<?php
/** @license GPL-2.0-or-later */
namespace Nicode\Plugin\Task\NicodeWebMonitor\Extension;
defined('_JEXEC') or die;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\User\User;
use Joomla\Component\Scheduler\Administrator\Event\ExecuteTaskEvent;
use Joomla\Component\Scheduler\Administrator\Task\Status;
use Joomla\Component\Scheduler\Administrator\Traits\TaskPluginTrait;
use Joomla\Database\DatabaseInterface;
use Joomla\Event\SubscriberInterface;
use Nicode\Component\NicodeWebMonitor\Administrator\Service\CredentialVault;
use Nicode\Component\NicodeWebMonitor\Administrator\Service\SiteRegistry;
final class NicodeWebMonitor extends CMSPlugin implements SubscriberInterface {
    use TaskPluginTrait;
    protected $autoloadLanguage = true;
    protected const TASKS_MAP = ['nicode.monitor'=>['langConstPrefix'=>'PLG_TASK_NWM','form'=>'monitor','method'=>'monitor'],
        'nicode.operations'=>['langConstPrefix'=>'PLG_TASK_NWM_OPERATIONS','form'=>'operations','method'=>'operations']];
    public function __construct(array $config, private DatabaseInterface $db) { parent::__construct($config); }
    public static function getSubscribedEvents(): array {
        return ['onTaskOptionsList'=>'advertiseRoutines','onExecuteTask'=>'standardRoutineHandler','onContentPrepareForm'=>'enhanceTaskItemForm'];
    }
    protected function operations(ExecuteTaskEvent $event):int{
        try{
            $this->getApplication()->bootComponent('com_nicodewebmonitor');$params=$event->getArgument('params');$owner=new User((int)$event->getArgument('subject')->get('created_by'));$runner=new User((int)($params->user_id??0));
            if(!$owner->id||$owner->block||!$owner->authorise('core.admin','com_nicodewebmonitor')||!$runner->id||$runner->block||!$runner->authorise('core.admin','com_nicodewebmonitor'))throw new \RuntimeException('Task permissions changed');
            $vault=new CredentialVault($this->getApplication()->get('secret'));
            $deadline=hrtime(true)+20000000000;
            $result=['backups'=>(new \Nicode\Component\NicodeWebMonitor\Administrator\Service\BackupSchedules($this->db,$vault,$runner))->run()];
            $lanes=['cloning','files','users','adminaccess','adminactivity','security','vulnerabilities','deployments','jobs','reports','update_campaigns','automatic_policies','lifecycle','integrity','quality'];$offset=intdiv(time(),60)%count($lanes);$lanes=[...array_slice($lanes,$offset),...array_slice($lanes,0,$offset)];
            $client=new \Nicode\Component\NicodeWebMonitor\Administrator\Service\ControlClient(timeoutMs:15000);
            foreach($lanes as $lane){
                $remaining=(int)(($deadline-hrtime(true))/1000000);if($remaining<($lane==='reports'?6000:16000))continue;
                try{
                    $result[$lane]=match($lane){
                        'cloning'=>(new \Nicode\Component\NicodeWebMonitor\Administrator\Service\CloneCoordinator($this->db,$vault,$runner))->tick(),
                        'files'=>(new \Nicode\Component\NicodeWebMonitor\Administrator\Service\FileEditorCoordinator($this->db,$vault,$runner))->tick(),
                        'users'=>(new \Nicode\Component\NicodeWebMonitor\Administrator\Service\RemoteUserCoordinator($this->db,$vault,$runner))->tick(),
                        'adminaccess'=>(new \Nicode\Component\NicodeWebMonitor\Administrator\Service\AdminAccessCoordinator($this->db,$vault,$runner))->tick(),
                        'adminactivity'=>(new \Nicode\Component\NicodeWebMonitor\Administrator\Service\AdminActivity($this->db,$vault,$runner))->tick(),
                        'security'=>(new \Nicode\Component\NicodeWebMonitor\Administrator\Service\SecurityCoordinator($this->db,$vault,$runner))->tick(),
                        'vulnerabilities'=>(new \Nicode\Component\NicodeWebMonitor\Administrator\Service\SecurityCoordinator($this->db,$vault,$runner))->vulnerabilityTick(),
                        'quality'=>(new \Nicode\Component\NicodeWebMonitor\Administrator\Service\QualityCoordinator($this->db,$vault,$runner))->scheduleTick(),
                        'integrity'=>(new \Nicode\Component\NicodeWebMonitor\Administrator\Service\IntegrityCoordinator($this->db,$vault,$runner))->tick(),
                        'lifecycle'=>(new \Nicode\Component\NicodeWebMonitor\Administrator\Service\LifecycleCoordinator($this->db,$vault,$runner))->tick(),
                        'jobs'=>(new \Nicode\Component\NicodeWebMonitor\Administrator\Service\Jobs($this->db,$vault,$runner,control:$client))->run(),
                        'reports'=>(new \Nicode\Component\NicodeWebMonitor\Administrator\Service\ReportSchedules($this->db,$runner))->run(),
                        'automatic_policies'=>(new \Nicode\Component\NicodeWebMonitor\Administrator\Service\AutomaticPolicies($this->db,$vault,$runner))->tick(),
                        'update_campaigns'=>(new \Nicode\Component\NicodeWebMonitor\Administrator\Service\UpdateCampaigns($this->db,$vault,$runner,client:$client))->tick(),
                        'deployments'=>(new \Nicode\Component\NicodeWebMonitor\Administrator\Service\DeploymentCampaigns($this->db,$vault,$runner,new \Nicode\Component\NicodeWebMonitor\Administrator\Service\ArtifactStore($this->db,$this->getApplication()->get('secret')),client:$client))->tick(),
                    };
                }catch(\Throwable){$result[$lane]=['status'=>'attention_required'];}
            }
            // Business uncertainty remains in its own durable record; the scheduler must keep reading it.
            $this->snapshot['output']=json_encode($result,JSON_THROW_ON_ERROR);return Status::OK;
        }catch(\Throwable){$this->snapshot['output']='Operations unavailable: review permissions and existing results before retrying.';return Status::KNOCKOUT;}
    }
    protected function monitor(ExecuteTaskEvent $event): int {
        try {
            $this->getApplication()->bootComponent('com_nicodewebmonitor');
            $params = $event->getArgument('params');
            $owner = new User((int)$event->getArgument('subject')->get('created_by'));
            if (!$owner->id || $owner->block || !$owner->authorise('core.admin', 'com_nicodewebmonitor')) {
                throw new \RuntimeException('Task owner cannot delegate monitoring');
            }
            $user = new User((int)($params->user_id ?? 0));
            if (!$user->id || $user->guest || $user->block) { throw new \RuntimeException('Unavailable user'); }
            $registry = new SiteRegistry($this->db, new CredentialVault($this->getApplication()->get('secret')), $user);
            $result = $registry->monitor((int)($params->limit ?? 5), (int)($params->budget ?? 20));
            try{$result['references']=(new \Nicode\Component\NicodeWebMonitor\Administrator\Service\ReleaseCatalog($this->db))->refresh($user);}
            catch(\Throwable){$result['references']=['status'=>'unavailable'];}
            $config = \Joomla\CMS\Component\ComponentHelper::getParams('com_nicodewebmonitor');
            $result['notifications'] = (new \Nicode\Component\NicodeWebMonitor\Administrator\Service\Notifications($this->db, $user))->run(
                (bool)$config->get('notifications_enabled', false), (string)$config->get('notification_recipient', ''), 5);
            $result['incident_delivery']=(new \Nicode\Component\NicodeWebMonitor\Administrator\Service\EventDelivery($this->db,new CredentialVault($this->getApplication()->get('secret')),$user))->run(5);
            $this->snapshot['output'] = json_encode($result, JSON_THROW_ON_ERROR);
            return $result['status']==='complete' && $result['failed']===0 && in_array($result['notifications']['status'], ['complete','disabled'], true) ? Status::OK : Status::KNOCKOUT;
        } catch (\Throwable) {
            $this->snapshot['output'] = 'Monitoring unavailable: check component installation, user permissions and task limits.';
            return Status::KNOCKOUT;
        }
    }
}
