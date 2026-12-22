<?php
/** @license GPL-2.0-or-later */
namespace Nicode\Plugin\System\NicodeWebMonitor\Extension;

use Joomla\CMS\Event\Application\AfterInitialiseEvent;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Version;
use Joomla\Database\DatabaseInterface;
use Joomla\Event\SubscriberInterface;
use Nicode\Plugin\System\NicodeWebMonitor\Inventory\Collector;
use Nicode\Plugin\System\NicodeWebMonitor\Transport\Endpoint;
use Nicode\Plugin\System\NicodeWebMonitor\Transport\BackupEndpoint;
use Nicode\Plugin\System\NicodeWebMonitor\Maintenance\SiteSnapshot;

defined('_JEXEC') or die;

final class NicodeWebMonitor extends CMSPlugin implements SubscriberInterface
{
    public function __construct(array $config, private DatabaseInterface $database)
    {
        parent::__construct($config);
    }

    public static function getSubscribedEvents(): array
    {
        return ['onAfterInitialise'=>'serve','onAfterRoute'=>'administrativeRoute','onUserAfterLogin'=>'acceptedLogin','onUserLoginFailure'=>'failedLogin','onUserAfterLogout'=>'completedLogout','onUserAfterSave'=>'changedUser','onExtensionAfterSave'=>'changedExtension','onExtensionBeforeSave'=>'beforeExtensionSave'];
    }

    public function serve(AfterInitialiseEvent $event): void
    {
        $app = $event->getApplication();
        if($app->isClient('site')||$app->isClient('administrator'))(new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeRemoteUsers($this->database,$app->get('secret')))->refreshSession($app);
        if($app->isClient('administrator')){
            $this->guardAdministrativeSession($app);
            if($app->getInput()->get->getCmd('option', '')==='com_nicodeconnector'&&$app->getInput()->get->getString('task', '')==='access.entry'){
                (new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\AdminAccessBrowser($this->database,$app))->run();return;
            }
        }

        if (!$app->isClient('site') || $app->getInput()->get->getString('option', '') !== 'com_nicodewebmonitor') {
            return;
        }
        $task = $app->getInput()->get->getString('task', '');
        // Central and connector may share the same Joomla.
        if (in_array($task,['connection.claim','capability.claim','health','deployment.artifact','api'],true)) return;
        if(!in_array(strtolower((string)($_SERVER['HTTPS']??'')),['on','1'],true)){
            $this->respond($app,$task,403,['protocol_version'=>1,'error'=>'https_required']);return;
        }
        try{
            $budget=(new \Nicode\Plugin\System\NicodeWebMonitor\Transport\RequestBudget(
                $this->database,'connector',$app->get('secret')))->consume(
                    in_array($task,['backup','backup_tree','backup_database','backup_site','update_extension','update_core','capability.verify','control'],true)?'maintenance':($task==='clone.transfer'?'clone_transfer':'inventory'),
                    (string)($_SERVER['REMOTE_ADDR']??''));
        }catch(\Throwable){
            $this->respond($app,$task,503,['protocol_version'=>1,'error'=>'security_unavailable']);return;
        }
        if(!$budget['ok']){
            $this->respond($app,$task,429,['protocol_version'=>1,'error'=>'rate_limited'],$budget['retry_after']);return;
        }
        if ($task === 'capability.verify') {
            $status=401;$body=['ok'=>false,'error'=>'unauthorized'];
            try{
                $capability=(string)($_GET['capability']??'');$grantId=(string)($_GET['grant_id']??'');
                if(($_SERVER['REQUEST_METHOD']??'')!=='GET'||count($_GET)!==5||($_GET['site_id']??'')!==$this->params->get('site_id')
                    ||!preg_match('/^[a-f0-9]{64}$/D',$grantId))throw new \RuntimeException();
                if(preg_match('/^Bearer ([a-f0-9]{64})$/D',(string)($_SERVER['HTTP_AUTHORIZATION']??''),$m)
                    &&\Nicode\Plugin\System\NicodeWebMonitor\Maintenance\CapabilityPolicy::authenticate($capability,$m[1],$this->params->toArray())
                    &&hash_equals((string)$this->params->get('grant_'.$capability,''),$grantId)){
                    $status=200;$body=['ok'=>true,'site_id'=>$this->params->get('site_id'),'capability'=>$capability,'grant_id'=>$grantId];
                }
            }catch(\Throwable){}
        } elseif ($task === 'clone.transfer') {
            $endpoint=new \Nicode\Plugin\System\NicodeWebMonitor\Transport\CloneTransferEndpoint((string)$this->params->get('site_id',''));$raw=file_get_contents('php://input',false,null,0,1);
            [$status,$body]=$endpoint->handle($_SERVER,$_GET,$raw===false?'':$raw,fn($action,$op,$token,$index)=>(new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeClone($this->database,$app->get('secret')))->transfer($action,$op,$token,$index));
        } elseif ($task === 'control') {
            $endpoint=new \Nicode\Plugin\System\NicodeWebMonitor\Transport\ControlEndpoint($this->params->toArray());
            $raw=file_get_contents('php://input',false,null,0,1048577);
            [$status,$body]=$endpoint->handle($_SERVER,$_GET,$raw===false?'':$raw,function(string $action,array $input)use($app):array{
                if(str_starts_with($action,'clone_')){$cap=\Nicode\Plugin\System\NicodeWebMonitor\Maintenance\CapabilityPolicy::ACTIONS[$action][0];$field=\Nicode\Plugin\System\NicodeWebMonitor\Maintenance\CapabilityPolicy::get($cap)['hash'];return (new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeClone($this->database,$app->get('secret'),$cap,(string)$this->params->get($field,'')))->handle($action,$input);}
                if(str_starts_with($action,'access_'))return (new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeAdminAccess($this->database,$app->get('secret'),(string)$this->params->get('access_token_hash','')))->handle($action,$input);
                if($action==='activity_feed')return (new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeAdminActivity($this->database,$app->get('secret'),(string)$this->params->get('activity_token_hash','')))->feed(filter_var($input['after'],FILTER_VALIDATE_INT)===false?-1:(int)$input['after']);
                if(str_starts_with($action,'security_'))return (new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeSecurity($this->database,$this->params->toArray()))->handle($action,$input);
                if(str_starts_with($action,'integrity_'))return (new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeIntegrity($this->database,$this->params->toArray()))->handle($action,$input);
                if(str_starts_with($action,'files_')){$cap=\Nicode\Plugin\System\NicodeWebMonitor\Maintenance\CapabilityPolicy::ACTIONS[$action][0];$field=\Nicode\Plugin\System\NicodeWebMonitor\Maintenance\CapabilityPolicy::get($cap)['hash'];return (new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeRemoteFiles($this->database,$app->get('secret'),$cap,(string)$this->params->get($field,'')))->handle($action,$input);}
                if(str_starts_with($action,'users_')){$cap=\Nicode\Plugin\System\NicodeWebMonitor\Maintenance\CapabilityPolicy::ACTIONS[$action][0];$field=\Nicode\Plugin\System\NicodeWebMonitor\Maintenance\CapabilityPolicy::get($cap)['hash'];return (new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeRemoteUsers($this->database,$app->get('secret'),$cap,(string)$this->params->get($field,'')))->handle($action,$input);}
                if(str_starts_with($action,'lifecycle_'))return (new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeLifecycle($this->database,$this->params->toArray()))->handle($action,$input);
                if(str_starts_with($action,'automatic_'))return (new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\AutomaticUpdates($this->database,$this->params->toArray()))->handle($action,$input);
                if(str_starts_with($action,'deploy_'))return (new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\DeploymentProvider($this->database,$this->params->toArray()))->handle($action,$input);
                if($action==='core_cancel')return (new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\CoreDispatch($this->params->get('update_storage',''),new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\MaintenanceGate($this->params->get('maintenance_storage',''),JPATH_ROOT),JPATH_ROOT))->cancel($input['operation'],$input['expected_plan']);
                if(in_array($action,['core_offers','core_prepare'],true)){
                    $provider=new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\CoreProvider($this->database,$this->params->toArray(),new \Nicode\Plugin\System\NicodeWebMonitor\Connection\SafeHttp());
                    return $action==='core_offers'?['items'=>array_map(static fn($o)=>array_intersect_key($o,array_flip(['extension_id','from','to','hash_algorithm'])),$provider->offers())]:$provider->prepare($input['from'],$input['to'],(bool)$app->get('offline'));
                }
                if(in_array($action,['offers','prepare_update'],true)){
                    $id=$input['extension_id'];if(!is_scalar($id)||!preg_match('/^[1-9][0-9]{0,9}$/D',(string)$id))throw new \InvalidArgumentException();
                    $provider=new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\ProviderUpdates($this->database,new \Nicode\Plugin\System\NicodeWebMonitor\Connection\SafeHttp(),(new Version())->getShortVersion());
                    if($action==='offers')return ['items'=>array_map(static fn($offer)=>array_intersect_key($offer,array_flip(['extension_id','name','type','element','from','to','source_id','hash_algorithm'])),$provider->offers((int)$id))];
                    return $provider->prepare((int)$id,$input['from'],$input['to'],$this->params->toArray(),(bool)$app->get('offline'));
                }
                if(str_starts_with($action,'backup_'))return (new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\BackupProvider($this->database,$this->params->toArray()))->handle($action,$input);
                return (new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeActions($this->params->toArray()))->run($action,$input);
            });
        } elseif ($task === 'update_core') {
            $endpoint = new \Nicode\Plugin\System\NicodeWebMonitor\Transport\UpdateEndpoint(
                (string)$this->params->get('site_id',''), (string)$this->params->get('core_token_hash',''),
                [(string)$this->params->get('clone_source_token_hash',''),(string)$this->params->get('clone_target_token_hash',''),(string)$this->params->get('token_hash',''), (string)$this->params->get('backup_token_hash',''),
                    (string)$this->params->get('update_token_hash',''),(string)$this->params->get('action_token_hash',''),(string)$this->params->get('deployment_token_hash',''),(string)$this->params->get('automatic_token_hash',''),(string)$this->params->get('lifecycle_token_hash',''),(string)$this->params->get('access_token_hash',''),(string)$this->params->get('activity_token_hash',''),(string)$this->params->get('files_token_hash',''),(string)$this->params->get('file_manage_token_hash',''),(string)$this->params->get('users_token_hash',''),(string)$this->params->get('user_manage_token_hash',''),(string)$this->params->get('security_token_hash',''),(string)$this->params->get('integrity_token_hash','')], 'core_update');
            $body = file_get_contents('php://input', false, null, 0, 4097);
            [$status,$body] = $endpoint->handle($_SERVER,$_GET,$body === false ? '' : $body,
                fn (string $id, bool $execute,bool $review=false,?string $expectedPlan=null) => (new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\CoreDispatch(
                    (string)$this->params->get('update_storage',''),
                    new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\MaintenanceGate(
                        (string)$this->params->get('maintenance_storage',''), JPATH_ROOT), JPATH_ROOT))->handle($id,$execute,(bool)$app->get('offline'),$expectedPlan));
        } elseif ($task === 'update_extension') {
            $storage = (string)$this->params->get('update_storage', '');
            $endpoint = new \Nicode\Plugin\System\NicodeWebMonitor\Transport\UpdateEndpoint(
                (string)$this->params->get('site_id', ''), (string)$this->params->get('update_token_hash', ''),
                [(string)$this->params->get('clone_source_token_hash',''),(string)$this->params->get('clone_target_token_hash',''),(string)$this->params->get('token_hash', ''), (string)$this->params->get('backup_token_hash', ''), (string)$this->params->get('core_token_hash',''),(string)$this->params->get('action_token_hash',''),(string)$this->params->get('deployment_token_hash',''),(string)$this->params->get('automatic_token_hash',''),(string)$this->params->get('lifecycle_token_hash',''),(string)$this->params->get('access_token_hash',''),(string)$this->params->get('activity_token_hash',''),(string)$this->params->get('files_token_hash',''),(string)$this->params->get('file_manage_token_hash',''),(string)$this->params->get('users_token_hash',''),(string)$this->params->get('user_manage_token_hash',''),(string)$this->params->get('security_token_hash',''),(string)$this->params->get('integrity_token_hash','')]);
            $body = file_get_contents('php://input', false, null, 0, 4097);
            [$status, $body] = $endpoint->handle($_SERVER, $_GET, $body === false ? '' : $body,
                function (string $id, bool $execute, bool $review, ?string $expectedReview) use ($app, $storage): array {
                    $provider = new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeExtensionUpdate(
                        $this->database, $storage, JPATH_ROOT, (bool)$app->get('offline'),
                        (string)$this->params->get('maintenance_storage',''));
                    return $id === '' ? $provider->preparations() : $provider->handle($id, $execute, $review, $expectedReview);
                });
        } elseif (in_array($task, ['backup', 'backup_tree', 'backup_database', 'backup_site'], true)) {
            $storage = (string) $this->params->get('backup_storage', '');
            $endpoint = new BackupEndpoint((string) $this->params->get('site_id', ''),
                (string) $this->params->get('backup_token_hash', ''),
                [(string)$this->params->get('clone_source_token_hash',''),(string)$this->params->get('clone_target_token_hash',''),(string)$this->params->get('token_hash',''),(string)$this->params->get('update_token_hash',''),(string)$this->params->get('core_token_hash',''),(string)$this->params->get('action_token_hash',''),(string)$this->params->get('deployment_token_hash',''),(string)$this->params->get('automatic_token_hash',''),(string)$this->params->get('lifecycle_token_hash',''),(string)$this->params->get('access_token_hash',''),(string)$this->params->get('activity_token_hash',''),(string)$this->params->get('files_token_hash',''),(string)$this->params->get('file_manage_token_hash',''),(string)$this->params->get('users_token_hash',''),(string)$this->params->get('user_manage_token_hash',''),(string)$this->params->get('security_token_hash',''),(string)$this->params->get('integrity_token_hash','')], $storage, JPATH_ROOT, $task === 'backup_tree', $task === 'backup_database', $task === 'backup_site');
            // Bound the read even when Content-Length is missing or false.
            $body = file_get_contents('php://input', false, null, 0, 4097);
            [$status, $body] = $endpoint->handle($_SERVER, $_GET, $body === false ? '' : $body,
                function (string $id) use ($app, $storage, $task): array {
                    // Offline alone does not stop cron/admin/external writers. A local operator
                    // must stop them and arm this single operation for a short maintenance window.
                    $arm = $storage . '/armed.json';
                    if (!$app->get('offline') || !is_file($arm) || is_link($arm) || filesize($arm) > 1024) {
                        throw new \RuntimeException('Maintenance preconditions required');
                    }
                    $permit = json_decode(file_get_contents($arm), true, 8, JSON_THROW_ON_ERROR);
                    if (($permit['operation'] ?? null) !== $id || ($permit['writers_stopped'] ?? null) !== true
                        || !is_int($permit['expires_at'] ?? null) || $permit['expires_at'] < time()
                        || $permit['expires_at'] > time() + 900) {
                        throw new \RuntimeException('Operation not armed');
                    }
                    return (new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\MaintenanceGate(
                        (string)$this->params->get('maintenance_storage',''),JPATH_ROOT))->run($task.':'.$id,
                        function () use ($app,$storage,$task,$id): array {
                    if ($task === 'backup_tree') {
                        BackupEndpoint::privateDirectory($storage . '/trees', JPATH_ROOT);
                        return (new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\ResumableTree($storage . '/trees'))->step(JPATH_ROOT, $id, true, 64);
                    }

                    $this->database->connect();
                    $connection = $this->database->getConnection();
                    if (!$connection instanceof \mysqli) { throw new \RuntimeException('Unsupported database driver'); }
                    if (in_array($task, ['backup_database', 'backup_site'], true)) {
                        // Joomla starts its session before onAfterInitialise: the backup
                        // requests themselves must not mutate the database being captured.
                        if ($app->get('session_handler', 'filesystem') !== 'filesystem'
                            || (bool) $app->get('session_metadata', true)) {
                            throw new \RuntimeException('Database-writing sessions must be disabled locally');
                        }
                        if ($task === 'backup_site') {
                            foreach (['sites','site-trees','site-databases','site-verify'] as $child) {
                                BackupEndpoint::privateDirectory($storage . '/' . $child, JPATH_ROOT);
                            }
                            return (new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\ResumableSite($storage . '/sites'))->step($id,
                                fn ($operation) => (new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\ResumableTree($storage . '/site-trees'))->step(JPATH_ROOT, $operation, true, 64, true),
                                fn ($operation) => (new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\ResumableDatabase($storage . '/site-databases'))->step($connection, $operation, true),
                                fn ($operation, $deferred) => $deferred
                                    ? (new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\ResumableTree($storage . '/site-trees'))->step(JPATH_ROOT, $operation, true, 64)
                                    : (new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\TreeManifest($storage . '/site-verify'))->step(JPATH_ROOT, $operation, true, 64));
                        }
                        BackupEndpoint::privateDirectory($storage . '/databases', JPATH_ROOT);
                        return (new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\ResumableDatabase($storage . '/databases'))->step($connection, $id, true);
                    }
                    BackupEndpoint::privateDirectory($storage . '/snapshots', JPATH_ROOT);
                    return (new SiteSnapshot($storage . '/snapshots'))->capture($connection, JPATH_ROOT, $id, true);
                        });
                });
        } else {
            $endpoint = new Endpoint((string) $this->params->get('site_id', ''), (string) $this->params->get('token_hash', ''));
            [$status, $body] = $endpoint->handle(
                $_SERVER,
                $app->getInput()->get->getString('task', ''),
                fn () => Collector::forSite($this->database, (new Version())->getShortVersion())->collect()
            );
        }
        $this->respond($app,$task,$status,$body);
    }


    private function activity(string $type,int $user=0,string $detail=''):void{
        try{$app=\Joomla\CMS\Factory::getApplication();if(!$app->isClient('administrator'))return;(new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeAdminActivity($this->database,$app->get('secret')))->record($type,$user,$detail,(string)($_SERVER['REMOTE_ADDR']??''));}catch(\Throwable){}
    }
    public function acceptedLogin(\Joomla\CMS\Event\User\AfterLoginEvent $event):void{
        $app=\Joomla\CMS\Factory::getApplication();if(!$app->isClient('administrator'))return;$user=$app->getIdentity();if($user->guest)return;$this->activity('credentials_accepted',(int)$user->id);$app->getSession()->set('nwm.activity.login_pending',(int)$user->id);
    }
    public function failedLogin(\Joomla\CMS\Event\User\LoginFailureEvent $event):void{$this->activity('login_failed');}
    public function completedLogout($event):void{
        $subject=$event->getArgument('subject',[]);$this->activity('logout',(int)($subject['id']??0));
    }
    public function changedUser($event):void{
        $app=\Joomla\CMS\Factory::getApplication();if(!$app->isClient('administrator')||$app->getIdentity()->guest)return;if(method_exists($event,'getSavingResult')&&!$event->getSavingResult())return;$subject=$event->getArgument('subject',[]);try{if((int)($subject['id']??0)>0)(new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeAdminAccess($this->database,$app->get('secret')))->revokeAll((int)$subject['id']);}catch(\Throwable){$app->enqueueMessage('La cuenta se ha guardado, pero no se ha confirmado la retirada de alguna sesión temporal. Revisa Acceso al administrador en el Conector.','warning');}$this->activity('user_changed',(int)$app->getIdentity()->id,'Se ha guardado una cuenta desde el administrador.');
    }
    public function changedExtension($event):void{
        $app=\Joomla\CMS\Factory::getApplication();if(!$app->isClient('administrator')||$app->getIdentity()->guest)return;$this->activity('extension_changed',(int)$app->getIdentity()->id,'Se ha guardado una extensión desde el administrador.');
    }
    public function beforeExtensionSave($event):void{
        $item=$event->getItem();if(($item->type??'')!=='plugin'||($item->element??'')!=='nicodewebmonitor'||!in_array($item->folder??'',['system','authentication'],true)||(int)($item->enabled??1)!==0)return;
        if(($item->folder??'')==='system'){try{(new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeClone($this->database,\Joomla\CMS\Factory::getApplication()->get('secret')))->assertRetirable();}catch(\Throwable){$event->addResult(false);\Joomla\CMS\Factory::getApplication()->enqueueMessage('Revisa y cierra primero los intentos de clonado en Conector → Clonado.','error');return;}}
        if(($item->folder??'')==='system'&&(int)$this->database->setQuery("SELECT COUNT(*) FROM #__nwm_connector_file_operations WHERE state IN ('executing','verifying','uncertain')")->loadResult()){$event->addResult(false);\Joomla\CMS\Factory::getApplication()->enqueueMessage('Revisa primero el cambio de archivos pendiente en Conector → Archivos.','error');return;}
        if(($item->folder??'')==='system'&&(int)$this->database->setQuery("SELECT COUNT(*) FROM #__nwm_connector_user_operations WHERE state IN ('executing','verifying','uncertain')")->loadResult()){$event->addResult(false);\Joomla\CMS\Factory::getApplication()->enqueueMessage('Revisa primero el cambio de usuarios pendiente en Conector → Usuarios.','error');return;}
        try{(new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeAdminAccess($this->database,\Joomla\CMS\Factory::getApplication()->get('secret')))->revokeAll();}catch(\Throwable){$event->addResult(false);\Joomla\CMS\Factory::getApplication()->enqueueMessage('No se puede desactivar el motor hasta confirmar la retirada de sus sesiones temporales.','error');}
    }
    public function administrativeRoute($event):void{
        $app=\Joomla\CMS\Factory::getApplication();if(!$app->isClient('administrator'))return;$this->guardAdministrativeSession($app);$session=$app->getSession();$user=$app->getIdentity();if(!$user->guest&&(int)$session->get('nwm.activity.login_pending',0)===(int)$user->id&&(int)$session->get('com_users.mfa_checked',0)===1){$this->activity('login_completed',(int)$user->id);$session->remove('nwm.activity.login_pending');}
    }
    private function guardAdministrativeSession(object $app):void{
        $session=$app->getSession();$marker=$session->get('com_nicodeconnector.access_session');if(!is_array($marker))return;
        try{(new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeAdminAccess($this->database,$app->get('secret')))->guard($marker,(int)$app->getIdentity()->id,$session->getId(),(int)$session->get('com_users.mfa_checked',0)===1);}
        catch(\Throwable){$session->destroy();$app->loadIdentity(new \Joomla\CMS\User\User());$app->enqueueMessage('El acceso temporal ha terminado o se ha retirado. Inicia sesión con tu cuenta local para continuar.','warning');$app->redirect('index.php',303);}
    }

    /** Close before Joomla rendering/caching, including budget failure responses. */
    private function respond(object $app,string $task,int $status,array $body,int $retryAfter=0): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, private');
        header('Pragma: no-cache');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: no-referrer');
        if($retryAfter>0)header('Retry-After: '.$retryAfter);
        if ($status === 401) { header('WWW-Authenticate: Bearer realm="Nicode Web Monitor"'); }
        if ($status === 405) { header('Allow: ' . (in_array($task, ['backup', 'backup_tree', 'backup_database', 'backup_site', 'update_extension','update_core','control'], true) ? 'GET, POST' : 'GET')); }
        echo json_encode($body, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
        $app->close();
    }
}
