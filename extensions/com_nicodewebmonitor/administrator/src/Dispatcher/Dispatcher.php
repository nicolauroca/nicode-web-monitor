<?php
/** @license GPL-2.0-or-later */
namespace Nicode\Component\NicodeWebMonitor\Administrator\Dispatcher;
defined('_JEXEC') or die;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\Database\DatabaseInterface;
use Nicode\Component\NicodeWebMonitor\Administrator\Service\CredentialVault;
use Nicode\Component\NicodeWebMonitor\Administrator\Service\SiteRegistry;
use Nicode\Component\NicodeWebMonitor\Administrator\Service\BackupCoordinator;
final class Dispatcher extends \Joomla\CMS\Dispatcher\ComponentDispatcher
{
    public function dispatch()
    {
        if (!$this->app->isClient('administrator')) {
            throw new \RuntimeException('Access denied', 403);
        }
        $this->checkAccess();
        if($this->input->get->getCmd('screen', '')==='api'||str_starts_with($this->input->getCmd('task','display'),'api')){
            $this->app->setHeader('Cache-Control','no-store, private',true);$this->app->setHeader('Referrer-Policy','no-referrer',true);
            (new \Nicode\Component\NicodeWebMonitor\Administrator\Service\ApiController($this->app,$this->input,Factory::getContainer()->get(DatabaseInterface::class)))->run();return;
        }
        if($this->input->get->getCmd('screen', '')==='cloning'||$this->input->get->getCmd('section', '')==='cloning'||str_starts_with($this->input->getCmd('task','display'),'clone')){
            $this->app->setHeader('Cache-Control','no-store, private',true);$this->app->setHeader('Referrer-Policy','no-referrer',true);(new \Nicode\Component\NicodeWebMonitor\Administrator\Service\CloneController($this->app,$this->input,Factory::getContainer()->get(DatabaseInterface::class)))->run();return;
        }
        if($this->input->get->getCmd('screen', '')==='files'||$this->input->get->getCmd('section', '')==='files'||str_starts_with($this->input->getCmd('task','display'),'files')){
            $this->app->setHeader('Cache-Control','no-store, private',true);$this->app->setHeader('Referrer-Policy','no-referrer',true);(new \Nicode\Component\NicodeWebMonitor\Administrator\Service\FileEditorController($this->app,$this->input,Factory::getContainer()->get(DatabaseInterface::class)))->run();return;
        }
        if($this->input->get->getCmd('screen', '')==='users'||$this->input->get->getCmd('section', '')==='users'||str_starts_with($this->input->getCmd('task','display'),'users')){
            $this->app->setHeader('Cache-Control','no-store, private',true);$this->app->setHeader('Referrer-Policy','no-referrer',true);(new \Nicode\Component\NicodeWebMonitor\Administrator\Service\RemoteUserController($this->app,$this->input,Factory::getContainer()->get(DatabaseInterface::class)))->run();return;
        }
        if(in_array($this->input->get->getCmd('screen', ''),['adminaccess','adminactivity'],true)||in_array($this->input->get->getCmd('section', ''),['adminaccess','adminactivity'],true)||str_starts_with($this->input->getCmd('task','display'),'identity')){
            $this->app->setHeader('Cache-Control','no-store, private',true);$this->app->setHeader('Referrer-Policy','no-referrer',true);
            (new \Nicode\Component\NicodeWebMonitor\Administrator\Service\AdminIdentityController($this->app,$this->input,Factory::getContainer()->get(DatabaseInterface::class),new CredentialVault($this->app->get('secret')),$this->app->getIdentity()))->run();return;
        }
        if($this->input->get->getCmd('screen', '')==='security'||$this->input->get->getCmd('section', '')==='security'||str_starts_with($this->input->getCmd('task','display'),'security')){
            $this->app->setHeader('Cache-Control','no-store, private',true);$this->app->setHeader('Referrer-Policy','no-referrer',true);
            (new \Nicode\Component\NicodeWebMonitor\Administrator\Service\SecurityController($this->app,$this->input,Factory::getContainer()->get(DatabaseInterface::class),new CredentialVault($this->app->get('secret')),$this->app->getIdentity()))->run();return;
        }
        if($this->input->get->getCmd('screen', '')==='quality'||$this->input->get->getCmd('section', '')==='quality'||str_starts_with($this->input->getCmd('task','display'),'quality')){
            $this->app->setHeader('Cache-Control','no-store, private',true);$this->app->setHeader('Referrer-Policy','no-referrer',true);
            (new \Nicode\Component\NicodeWebMonitor\Administrator\Service\QualityController($this->app,$this->input,Factory::getContainer()->get(DatabaseInterface::class),new CredentialVault($this->app->get('secret')),$this->app->getIdentity()))->run();return;
        }
        $this->app->setHeader('Cache-Control','no-store, private',true);
        $this->app->setHeader('Referrer-Policy','no-referrer',true);
        $user = $this->app->getIdentity();
        $selectedSiteId=$this->input->get->getInt('site',0);
        if($selectedSiteId>0)\Nicode\Component\NicodeWebMonitor\Administrator\Service\SiteAccess::permit($user,$selectedSiteId);
        $viewPage=$this->input->get->getCmd('screen','sites');
        $viewSection=$this->input->get->getCmd('section','overview');
        $viewCategory=$this->input->get->getCmd('category','');
        $viewTool=$this->input->get->getCmd('tool','');
        $viewOperation=$this->input->get->getString('operation','');
        $viewOffer=$this->input->get->getInt('offer',0);
        $viewUpdateStage=$this->input->get->getCmd('stage','');
        $updateSearch=substr($this->input->get->getString('q',''),0,256);
        $updatePage=max(1,$this->input->get->getInt('upage',1));
        $priorityFilter=$this->input->get->getCmd('health','all');
        $registry = new SiteRegistry(Factory::getContainer()->get(DatabaseInterface::class), new CredentialVault($this->app->get('secret')), $user);
        $backups = new BackupCoordinator(Factory::getContainer()->get(DatabaseInterface::class), new CredentialVault($this->app->get('secret')), $user);
        $canBackup = !$user->guest && !$user->block && $user->authorise('nwm.backup', 'com_nicodewebmonitor') && (!$selectedSiteId || \Nicode\Component\NicodeWebMonitor\Administrator\Service\SiteAccess::allows($user,$selectedSiteId,'nwm.backup'));
        $updates = new \Nicode\Component\NicodeWebMonitor\Administrator\Service\UpdateCoordinator(Factory::getContainer()->get(DatabaseInterface::class), new CredentialVault($this->app->get('secret')), $user);
        $lifecycle=new \Nicode\Component\NicodeWebMonitor\Administrator\Service\LifecycleCoordinator(Factory::getContainer()->get(DatabaseInterface::class),new CredentialVault($this->app->get('secret')),$user);
        $automaticPolicies=new \Nicode\Component\NicodeWebMonitor\Administrator\Service\AutomaticPolicies(Factory::getContainer()->get(DatabaseInterface::class),new CredentialVault($this->app->get('secret')),$user);
        $updateCampaigns=new \Nicode\Component\NicodeWebMonitor\Administrator\Service\UpdateCampaigns(Factory::getContainer()->get(DatabaseInterface::class),new CredentialVault($this->app->get('secret')),$user);
        $canUpdate = !$user->guest && !$user->block && $user->authorise('nwm.update', 'com_nicodewebmonitor') && (!$selectedSiteId || \Nicode\Component\NicodeWebMonitor\Administrator\Service\SiteAccess::allows($user,$selectedSiteId,'nwm.update'));
        $updateOperations = $selectedSiteId>0 && $viewSection==='maintenance' && $viewTool==='extensions' && $canUpdate ? $updates->recent($selectedSiteId, $viewOperation !== '' ? $viewOperation : null) : [];
        $updateObservation = $selectedSiteId>0 && $viewSection==='maintenance' && $viewTool==='extensions' && $canUpdate ? $registry->latest($selectedSiteId) : ['ok'=>false];
        $availablePreparations = $this->app->getUserState('com_nicodewebmonitor.update_preparations', []);
        if (!is_array($availablePreparations) || ($availablePreparations['read_at'] ?? 0) < time()-300
            || ($availablePreparations['read_at'] ?? 0) > time()+60) { $availablePreparations = []; }
        $coreUpdates = new \Nicode\Component\NicodeWebMonitor\Administrator\Service\CoreUpdateCoordinator(Factory::getContainer()->get(DatabaseInterface::class), new CredentialVault($this->app->get('secret')), $user);
        $canCoreUpdate = !$user->guest && !$user->block && $user->authorise('nwm.coreupdate', 'com_nicodewebmonitor') && (!$selectedSiteId || \Nicode\Component\NicodeWebMonitor\Administrator\Service\SiteAccess::allows($user,$selectedSiteId,'nwm.coreupdate'));
        $coreUpdateOperations = $selectedSiteId>0 && $viewSection==='maintenance' && $viewTool==='joomla' && $canCoreUpdate ? $coreUpdates->recent($selectedSiteId) : [];
        $maintenanceCredentialStored=false;
        $credentialTables=['backups'=>[$canBackup,'#__nwm_backup_credentials'],'extensions'=>[$canUpdate,'#__nwm_update_credentials'],'joomla'=>[$canCoreUpdate,'#__nwm_core_update_credentials']];
        if($selectedSiteId>0&&$viewSection==='maintenance'&&isset($credentialTables[$viewTool])&&$credentialTables[$viewTool][0]){
            $maintenanceCredentialStored=(bool)Factory::getContainer()->get(DatabaseInterface::class)->setQuery('SELECT site FROM '.$credentialTables[$viewTool][1].' WHERE site='.$selectedSiteId)->loadResult();
        }
        $setup = new \Nicode\Component\NicodeWebMonitor\Administrator\Service\MonitoringSetup(Factory::getContainer()->get(DatabaseInterface::class));
        $monitoring = $setup->status();
        $pairingCode = null;
        $task = $this->input->getCmd('task', 'display');
        $distribution=new \Nicode\Component\NicodeWebMonitor\Administrator\Service\ReleaseChannel(Factory::getContainer()->get(DatabaseInterface::class),'nicodemonitor');
        $inspection = null;
        $capabilityGrants=new \Nicode\Component\NicodeWebMonitor\Administrator\Service\CapabilityGrants(Factory::getContainer()->get(DatabaseInterface::class),new CredentialVault($this->app->get('secret')));
        $pendingGrants=$selectedSiteId>0&&$viewSection==='connection'&&$user->authorise('core.admin','com_nicodewebmonitor')?$capabilityGrants->pending($selectedSiteId,$user):[];
        $guidedMaintenance=new \Nicode\Component\NicodeWebMonitor\Administrator\Service\GuidedMaintenance(Factory::getContainer()->get(DatabaseInterface::class),new CredentialVault($this->app->get('secret')),$user);
        $artifactStore=new \Nicode\Component\NicodeWebMonitor\Administrator\Service\ArtifactStore(Factory::getContainer()->get(DatabaseInterface::class),$this->app->get('secret'));
        $deploymentCampaigns=new \Nicode\Component\NicodeWebMonitor\Administrator\Service\DeploymentCampaigns(Factory::getContainer()->get(DatabaseInterface::class),new CredentialVault($this->app->get('secret')),$user,$artifactStore);
        $jobs=new \Nicode\Component\NicodeWebMonitor\Administrator\Service\Jobs(Factory::getContainer()->get(DatabaseInterface::class),new CredentialVault($this->app->get('secret')),$user);
        $providerBackups=new \Nicode\Component\NicodeWebMonitor\Administrator\Service\ProviderBackups(Factory::getContainer()->get(DatabaseInterface::class),$user,$guidedMaintenance);
        $backupSchedules=new \Nicode\Component\NicodeWebMonitor\Administrator\Service\BackupSchedules(Factory::getContainer()->get(DatabaseInterface::class),new CredentialVault($this->app->get('secret')),$user);
        $portfolio=new \Nicode\Component\NicodeWebMonitor\Administrator\Service\Portfolio(Factory::getContainer()->get(DatabaseInterface::class),$user);
        $siteAccess=new \Nicode\Component\NicodeWebMonitor\Administrator\Service\SiteAccess(Factory::getContainer()->get(DatabaseInterface::class));
        $audit=new \Nicode\Component\NicodeWebMonitor\Administrator\Service\Audit(Factory::getContainer()->get(DatabaseInterface::class));
        $incidents=new \Nicode\Component\NicodeWebMonitor\Administrator\Service\Incidents(Factory::getContainer()->get(DatabaseInterface::class),$user);
        $eventDelivery=new \Nicode\Component\NicodeWebMonitor\Administrator\Service\EventDelivery(Factory::getContainer()->get(DatabaseInterface::class),new CredentialVault($this->app->get('secret')),$user);
        $actionPreview=$this->app->getUserState('com_nicodewebmonitor.action_preview',[]);
        if(!is_array($actionPreview)||($actionPreview['at']??0)<time()-300||($actionPreview['site']??0)!==$selectedSiteId)$actionPreview=[];
        $guidedOfferState=$this->app->getUserState('com_nicodewebmonitor.guided_offer',[]);
        $publicMonitor=new \Nicode\Component\NicodeWebMonitor\Administrator\Service\PublicMonitor(Factory::getContainer()->get(DatabaseInterface::class),$user);
        $pageChecks=new \Nicode\Component\NicodeWebMonitor\Administrator\Service\PageChecks(Factory::getContainer()->get(DatabaseInterface::class),$user);
        $inventoryChanges=new \Nicode\Component\NicodeWebMonitor\Administrator\Service\InventoryChanges(Factory::getContainer()->get(DatabaseInterface::class),$user);
        $policyKind=$canUpdate?'update':($canCoreUpdate?'core':($user->authorise('nwm.lifecycle','com_nicodewebmonitor')?'lifecycle':'deployment'));
        $maintenanceProtection=new \Nicode\Component\NicodeWebMonitor\Administrator\Service\MaintenanceProtection(Factory::getContainer()->get(DatabaseInterface::class),new CredentialVault($this->app->get('secret')),$user,kind:$policyKind);
        $campaignProtection=new \Nicode\Component\NicodeWebMonitor\Administrator\Service\MaintenanceProtection(Factory::getContainer()->get(DatabaseInterface::class),new CredentialVault($this->app->get('secret')),$user);
        $probeSettings=$selectedSiteId>0&&$viewSection==='availability'?$publicMonitor->settings($selectedSiteId):[];
        $publicProbes=$selectedSiteId>0&&$viewSection==='availability'?$publicMonitor->recent($selectedSiteId):[];
        if(!is_array($guidedOfferState)||($guidedOfferState['received_at']??0)<time()-300)$guidedOfferState=[];
        $inspectedId = 0;
        if($task==='display'&&$selectedSiteId>0&&$viewSection==='inventory'){
            $inspectedId=$selectedSiteId;$inspection=$registry->latest($inspectedId);
        }
        $siteRows=function()use($registry,&$selectedSiteId):array{
            if($selectedSiteId!==0){$row=$registry->find($selectedSiteId);return $row?[$row]:[];}
            return $registry->all();
        };
        $maintenanceReturn=function(string $kind):string{
            $post=$this->input->post;$id=$post->getInt('id');
            if($post->getString('operation','')!==''){
                $db=Factory::getContainer()->get(DatabaseInterface::class);
                $table=['backup'=>'#__nwm_backup_operations','update'=>'#__nwm_update_operations','core'=>'#__nwm_core_update_operations'][$kind];
                $id=(int)$db->setQuery('SELECT site FROM '.$db->quoteName($table).' WHERE operation='.$db->quote($post->getString('operation', '')))->loadResult();
            }
            $tool=['backup'=>'backups','update'=>'extensions','core'=>'joomla'][$kind];
            $operation=$post->getString('operation','');
            return 'index.php?option=com_nicodewebmonitor'.($id>0?'&site='.$id.'&section=maintenance&tool='.$tool:'&screen=maintenance')
                .($kind==='backup' && $id>0?'&stage=native':'')
                .($kind==='update' && $id>0 && preg_match('/^[a-z0-9-]{8,64}$/D',$operation)?'&operation='.rawurlencode($operation):'')
                .($kind==='update' && $operation==='' && $post->getCmd('task', '')==='updateDiscover'
                    ?($post->getInt('offer')>0?'&offer='.$post->getInt('offer'):'&stage=prepared'):'')
                .($kind==='update'?'&q='.rawurlencode(substr($this->input->get->getString('q',''),0,256)).'&upage='.max(1,$this->input->get->getInt('upage',1)):'');
        };
        if ($task !== 'display') {
            if ($this->input->getMethod() !== 'POST' || !Session::checkToken('post')) {
                throw new \RuntimeException('Invalid request', 403);
            }
            if($task==='integrity'){
                $post=$this->input->post;$id=$post->getInt('id');$service=new \Nicode\Component\NicodeWebMonitor\Administrator\Service\IntegrityCoordinator(Factory::getContainer()->get(DatabaseInterface::class),new CredentialVault($this->app->get('secret')),$user);
                try{if($post->getCmd('action', '')==='start')$service->start($id,$post->getString('confirmed', '')==='1');elseif(in_array($post->getCmd('action', ''),['read','cancel'],true))$service->refresh($id,$post->getString('confirmed', '')==='1',$post->getCmd('action', '')==='cancel');else throw new \RuntimeException('Invalid action');$this->app->enqueueMessage('Consulta de integridad guardada. Revisa su estado y cobertura.');}
                catch(\Throwable $e){if((int)$e->getCode()===403)throw $e;$this->app->enqueueMessage('No se ha confirmado la consulta. Revisa el permiso de integridad aceptado, la preparación local y el cron del Conector. Consulta o cancela una solicitud pendiente antes de iniciar otra.','warning');}
                $this->app->redirect('index.php?option=com_nicodewebmonitor&site='.$id.'&section=integrity',303);return;
            }
            if($task==='lifecycle'){
                $post=$this->input->post;$batch=$post->getString('batch','');$op=$post->getString('operation','');$confirmed=$post->getString('confirmed', '')==='1';$action=$post->getCmd('action', '');$hash=$post->getString('review_hash','');
                try{match($action){
                    'refresh'=>$lifecycle->refresh($post->getInt('target')),
                    'create'=>$batch=$post->getString('all', '')==='1'?$lifecycle->createAll($post->getString('q',''),$post->getCmd('intent', ''),$confirmed):$lifecycle->create($post->get('selection',[],'array'),$post->getCmd('intent', ''),$confirmed),
                    'prepare'=>$confirmed?$lifecycle->prepareNext($batch):throw new \RuntimeException('Confirmation required'),
                    'approve'=>$lifecycle->approve($batch,$hash,$confirmed),
                    'read'=>$confirmed?$lifecycle->dispatch($op):throw new \RuntimeException('Confirmation required'),
                    'cancel'=>$lifecycle->cancel($op,$confirmed),
                    'backup'=>$lifecycle->progress($op,$hash,$confirmed),
                    'pages'=>$lifecycle->progress($op,$hash,$confirmed,true),
                    default=>throw new \RuntimeException('Invalid lifecycle action')};$this->app->enqueueMessage('Paso comprobado. Revisa el estado y el resultado antes de continuar.');
                }catch(\Throwable $e){if((int)$e->getCode()===403)throw $e;$messages=['One lifecycle target per site'=>'Elige un objetivo principal por sitio y lote. Finaliza ese cambio antes de preparar el siguiente en el mismo Joomla.','Refresh lifecycle catalog'=>'Consulta de nuevo las extensiones autorizadas del sitio; la selección ha cambiado o caducado.','Resolve lifecycle operation first'=>'Resuelve la operación pendiente de ese sitio antes de preparar otro cambio.','Backup protection required'=>'Completa la protección de copia previa del plan antes de aprobar el lote.','Prepare all lifecycle targets'=>'Prepara y revisa todos los destinos del lote antes de aprobarlo.','Lifecycle approval changed'=>'El plan, la ventana o sus protecciones han cambiado. Revisa el resultado y prepara una nueva selección cuando corresponda.'];$this->app->enqueueMessage($messages[$e->getMessage()]??\Nicode\Component\NicodeWebMonitor\Administrator\Service\CapabilityPolicy::LIFECYCLE_ERRORS[$e->getMessage()]??'No se ha confirmado el paso. Revisa el permiso local, la ventana, las dependencias y el resultado existente. Una respuesta incierta se consulta o cancela antes de efectos; no se repite.','warning');}
                $this->app->redirect('index.php?option=com_nicodewebmonitor&screen=lifecycle'.($op!==''?'&operation='.rawurlencode($op):($batch!==''?'&batch='.rawurlencode($batch):($action==='refresh'?'&page='.max(1,$post->getInt('return_page',1)):''))),303);return;
            }
            if($task==='automaticPolicy'){
                $post=$this->input->post;$id=$post->getInt('target');$confirmed=$post->getString('confirmed', '')==='1';$revision=$post->getString('revision', '');
                try{match($post->getCmd('action', '')){
                    'sync'=>$automaticPolicies->sync($id,$confirmed),
                    'save'=>$automaticPolicies->save($id,$post->get('extensions',[],'array'),$post->getCmd('level', ''),$revision,$confirmed),
                    'pause'=>$automaticPolicies->pause($id,$revision,$confirmed),
                    'resume'=>$automaticPolicies->resume($id,$revision,$confirmed),
                    'cancel'=>$automaticPolicies->cancelUnsent($id,$post->getString('run', ''),$confirmed),
                    'reconcile'=>$automaticPolicies->reconcile($id,$post->getString('run', ''),$confirmed),
                    default=>throw new \RuntimeException('Invalid automatic action')};$this->app->enqueueMessage('Política guardada. Revisa el estado y el siguiente paso.');
                }catch(\Throwable $e){if((int)$e->getCode()===403)throw $e;$messages=['Automatic backup and page protections required'=>'Configura copia reciente o específica y páginas posteriores antes de autorizar futuras versiones.','Fresh page consent required'=>'Renueva el inventario del sitio para confirmar su permiso actual de páginas.','Local automatic consent required'=>'Falta la autorización local de futuras versiones en el Conector.','Local automatic consent expired'=>'Ha caducado la autorización local. Renuévala en el Conector y vuelve a consultarla.','Automatic policy changed'=>'La política o el formulario han cambiado. Revisa el estado actual antes de aprobar.','Resolve the existing period first'=>'Resuelve o cancela el periodo pendiente antes de reemplazar la autorización.','Reconcile the existing period first'=>'Consulta el resultado pendiente antes de reanudar; no se repite la operación.','Automatic authority changed'=>'Ha cambiado la identidad, el permiso o las protecciones. Revisa el periodo y autoriza el alcance actualizado.','Result not yet verified'=>'El resultado sigue pendiente de comprobación. Revisa su plan y las páginas posteriores.'];$this->app->enqueueMessage($messages[$e->getMessage()]??'No se ha confirmado el paso. Revisa la autorización local vigente, credenciales aceptadas, copia y páginas. Un periodo incierto se consulta; no se repite.','warning');}
                $this->app->redirect('index.php?option=com_nicodewebmonitor&screen=automatic&target='.$id,303);return;
            }
            if($task==='updateCancelLocal'){
                try{$updates->cancelLocal($this->input->post->getString('operation', ''),$this->input->post->getString('confirmed', '')==='1');$this->app->enqueueMessage('Cola cancelada antes de instalar.');}
                catch(\Throwable $error){if((int)$error->getCode()===403)throw $error;$this->app->enqueueMessage('No se ha cancelado la cola. Comprueba el resultado: una instalación reservada no se puede cancelar ni repetir.','warning');}
                $this->app->redirect($maintenanceReturn('update'),303);return;
            }
            if(in_array($task,['updateCampaignCreate','updateCampaignPrepare','updateCampaignApprove','updateCampaignChange','updateCampaignExclude','updateCampaignReset','updateCampaignReconcile','updateCampaignRefresh'],true)){
                $post=$this->input->post;$id=$post->getString('campaign', '');$target=$post->getInt('target');$confirmed=$post->getString('confirmed', '')==='1';
                try{
                    if($task==='updateCampaignCreate')$id=$post->getString('all', '')==='1'?$updateCampaigns->createAll($post->getString('q',''),$confirmed):$updateCampaigns->create($post->get('offers',[],'array'),$confirmed);
                    elseif($task==='updateCampaignPrepare')$updateCampaigns->prepare($id,$target,$confirmed);
                    elseif($task==='updateCampaignApprove')$updateCampaigns->approve($id,$post->getString('revision', ''),$confirmed);
                    elseif($task==='updateCampaignChange')$updateCampaigns->change($id,$post->getString('revision', ''),$post->getCmd('action', ''),$confirmed);
                    elseif($task==='updateCampaignExclude')$updateCampaigns->exclude($id,$target,$post->getString('revision', ''),$confirmed);
                    elseif($task==='updateCampaignReset')$updateCampaigns->reset($id,$target,$post->getString('revision', ''),$confirmed);
                    elseif($task==='updateCampaignRefresh')$updateCampaigns->refresh($id,$target,$post->getString('revision', ''),$confirmed);
                    else $updateCampaigns->reconcile($id,$target,$confirmed);
                    $this->app->enqueueMessage('Lote guardado. Revisa el estado y el siguiente paso de esta página.');
                }catch(\Throwable $error){
                    if((int)$error->getCode()===403)throw $error;
                    $messages=[
                        'Compatible provider offer required'=>'El proveedor no confirma una oferta compatible con integridad. Revisa su licencia, requisitos y fuente en el sitio.',
                        'Provider offer ambiguous'=>'El proveedor devuelve varias ofertas para la misma versión. Revisa las fuentes del sitio; no se ha elegido una a ciegas.',
                        'offer_changed_or_ambiguous'=>'La versión seleccionada ha cambiado o es ambigua. Entra en esa oferta y consulta la versión vigente antes de preparar de nuevo.',
                        'Site already in an active campaign'=>'Uno de los sitios tiene otro lote activo o una instalación pendiente de verificar, incluso si se canceló el resto. Resuelve ese resultado antes de crear otro lote.',
                        'All selected offers require review'=>'Prepara y revisa todas las ofertas incluidas, o excluye las que no quieras ejecutar.',
                        'Overlapping packages require separate campaigns'=>'Un paquete incluye otra extensión seleccionada. Excluye la oferta duplicada y vuelve a revisar el lote.',
                        'Approved plan changed'=>'Ha cambiado un plan o su protección. Vuelve a revisar esa oferta antes de aprobar.',
                        'Review expired or changed'=>'La preparación ha caducado o cambiaron sus condiciones. Revisa la ventana local y solicita una preparación nueva.',
                        'Backup protection required'=>'Completa la copia previa exigida desde el plan de cada oferta antes de aprobar el lote.',
                        'Preparation requires local review'=>'No hay una preparación única que podamos recuperar. Revisa las preparaciones del Conector antes de otro intento.',
                        'Result not yet verified'=>'El resultado todavía no está verificado. Consulta su plan y completa las páginas posteriores si se exigen.',
                        'Resolve the current result first'=>'Resuelve la operación enviada antes de reanudar el resto del lote.',
                        'Choose one to one hundred offers'=>'Elige entre una y cien ofertas. Para seleccionar todas las coincidencias, reduce la búsqueda hasta ese límite.',
                    ];
                    $this->app->enqueueMessage($messages[$error->getMessage()]??'No se ha confirmado el paso. Revisa los permisos, la selección, las protecciones y la ventana del Conector. Una preparación o instalación incierta se consulta antes de otro intento.','warning');
                }
                $this->app->redirect('index.php?option=com_nicodewebmonitor&screen=updates'.(preg_match('/^[a-f0-9]{32}$/D',$id)?'&campaign='.$id:'&stage=select'),303);return;
            }
            if(in_array($task,['protectionBefore','protectionAfter'],true)){
                $post=$this->input->post;$kind=$post->getCmd('kind', '');if(!in_array($kind,['update','core'],true))throw new \RuntimeException('Invalid request',403);
                $protected=new \Nicode\Component\NicodeWebMonitor\Administrator\Service\ProtectedUpdate(Factory::getContainer()->get(DatabaseInterface::class),new CredentialVault($this->app->get('secret')),$user,$kind);
                $operation=$post->getString('operation', '');$id=$protected->site($operation);
                try{
                    $state=$protected->progress($operation,$post->getString('review_hash', ''),$post->getString('confirmed', '')==='1',$task==='protectionAfter');
                    $messages=['ready'=>'Copia previa comprobada. Revisa y confirma la actualización por separado.','passed'=>'Comprobaciones posteriores superadas.','backup_reserved'=>'Copia reservada; continúa para iniciarla una sola vez.','backup_waiting'=>'Copia en curso. Continúa por pasos; no se ha iniciado la actualización.','backup_uncertain'=>'Respuesta de copia sin confirmar. Se consultará la misma operación; no se repite el paso incierto.','backup_required'=>'Falta una copia reciente del perfil elegido. Revisa Copias antes de actualizar.','backup_failed'=>'La copia requiere revisión. La actualización permanece bloqueada.','page_checks_required'=>'Faltan páginas posteriores superadas. Revisa el resultado y el modo offline.'];
                    $this->app->enqueueMessage($messages[$state]??'Protección pendiente. Consulta su estado antes de continuar.',in_array($state,['ready','passed'],true)?'message':'warning');
                }catch(\Throwable){$this->app->enqueueMessage('No se ha completado la protección. Comprueba permisos, política, consentimiento y vigencia de la preparación. Si cambió el plan o la política, prepara una operación nueva. No se ha solicitado instalar desde esta acción.','warning');}
                $this->app->redirect('index.php?option=com_nicodewebmonitor&site='.$id.'&section=maintenance&tool='.($kind==='core'?'joomla':'extensions').($kind==='update'?'&operation='.rawurlencode($operation):''),303);return;
            }
            if($task==='inventoryChangesReview'){
                $post=$this->input->post;$id=$post->getInt('id');
                \Nicode\Component\NicodeWebMonitor\Administrator\Service\SiteAccess::permit($user,$id,'nwm.monitor');
                try{
                    $raw=$post->get('changes',[],'array');$ids=[];
                    foreach($raw as $value){if(!is_string($value)||!preg_match('/^[1-9][0-9]{0,17}$/D',$value))throw new \InvalidArgumentException('Invalid selection');$ids[]=(int)$value;}
                    $count=$inventoryChanges->review($id,$ids,$post->getString('revision', ''),$post->getString('confirmed', '')==='1');
                    $this->app->enqueueMessage($count.' cambios marcados como revisados. No se ha modificado el sitio supervisado.');
                }catch(\Throwable){$this->app->enqueueMessage('No se ha guardado la revisión. Confirma la selección y vuelve a abrir los cambios; pueden haberse retirado al revocar un permiso o por conservación.','warning');}
                $filter=$post->getCmd('filter','pending')==='all'?'all':'pending';
                $return='index.php?option=com_nicodewebmonitor&site='.$id.'&section=changes&filter='.$filter.'&page='.max(1,$post->getInt('page',1));
                if($post->getInt('change')>0)$return.='&change='.$post->getInt('change');
                $context=json_decode(base64_decode(substr($post->getString('list',''),0,4096),true)?:'{}',true);
                $context=\Nicode\Component\NicodeWebMonitor\Administrator\Service\Fleet::context(is_array($context)?$context:[]);
                if($context)$return.='&list='.rawurlencode(base64_encode(json_encode($context)));
                $this->app->redirect($return,303);return;
            }
            if(in_array($task,['pageCheckSave','pageCheckRemove','pageCheckRun','maintenancePolicySave'],true)){
                $post=$this->input->post;$id=$post->getInt('id');$section=$task==='maintenancePolicySave'?'protection':'pagechecks';
                try{
                    $confirmed=$post->getString('confirmed', '')==='1';
                    if($task==='pageCheckSave')$pageChecks->save($id,$post->getInt('check'),['label'=>$post->getString('label', ''),'path'=>$post->getString('path', ''),'marker'=>$post->getString('marker', ''),'maximum_ms'=>$post->getInt('maximum_ms'),'interval_seconds'=>$post->getInt('interval_seconds'),'enabled'=>$post->getString('enabled', '')==='1'],$confirmed);
                    elseif($task==='pageCheckRemove')$pageChecks->remove($id,$post->getInt('check'),$confirmed);
                    elseif($task==='pageCheckRun'){if(!$confirmed)throw new \RuntimeException('Confirmation required');$pageChecks->run($id,$post->getInt('check')?:null,true);}
                    else $maintenanceProtection->save($id,['backup_mode'=>$post->getCmd('backup_mode', ''),'profile'=>$post->getInt('profile'),'maximum_age'=>$post->getInt('maximum_age'),'page_checks'=>$post->getString('page_checks', '')==='1'],$confirmed);
                    $this->app->enqueueMessage('Solicitud procesada. Consulta el estado y la fecha; un dato desconocido no acredita una comprobación superada.');
                }catch(\Throwable){$this->app->enqueueMessage('No se ha confirmado. Revisa permisos, consentimiento de monitorización pública, ruta local y criterios. Para exigir páginas, configura primero al menos una comprobación activa.','error');}
                $this->app->redirect('index.php?option=com_nicodewebmonitor&site='.$id.'&section='.$section.($task==='pageCheckRun'&&$post->getInt('check')>0?'&stage=detail&check='.$post->getInt('check'):''),303);return;
            }
            if(in_array($task,['artifactUpload','artifactApprove','artifactRetire','deploymentCreate','deploymentReview','deploymentApprove','deploymentContinue','deploymentRecheck','deploymentCancel'],true)){
                $post=$this->input->post;$campaign=$post->getString('campaign','');$redirect='index.php?option=com_nicodewebmonitor&screen=packages';
                try{
                    if(!$user->authorise('nwm.deploy','com_nicodewebmonitor'))throw new \RuntimeException('Access denied',403);
                    $confirmed=$post->getString('confirmed', '')==='1';
                    if($task==='artifactUpload'){
                        $file=$_FILES['package']??[];
                        if(($file['error']??1)!==UPLOAD_ERR_OK||!is_string($file['tmp_name']??null)||!is_uploaded_file($file['tmp_name']))throw new \RuntimeException('Upload unavailable');
                        $profile=[];foreach(['joomla_min','joomla_max','php_min','php_max','mysql_min','mariadb_min','mysql_max','mariadb_max','evidence'] as $key)$profile[$key]=$post->getString($key, '');
                        $profile['php_extensions']=array_values(array_filter(array_map('trim',explode(',',strtolower($post->getString('php_extensions', ''))))));
                        foreach(['dependencies','conflicts'] as $key)$profile[$key]=json_decode($post->getString($key,'[]'),true,16,JSON_THROW_ON_ERROR);
                        $artifact=$artifactStore->add($user,$file['tmp_name'],$post->getString('label', ''),$profile,$confirmed);
                        $redirect.='&stage=review&artifact='.$artifact;$this->app->enqueueMessage('Archivo analizado y guardado sin autorizar. Revisa los resultados antes de aprobar su distribución.');
                    }elseif($task==='artifactApprove'){
                        $artifact=$post->getString('artifact', '');$redirect.='&stage=review&artifact='.rawurlencode($artifact);$artifactStore->approve($user,$artifact,$post->getString('review_hash', ''),$confirmed,$post->getString('risks', '')==='1');$this->app->enqueueMessage('Archivo exacto aprobado tras revisión. Ya puedes elegir destinos; cada instalación necesita su propia confirmación.');
                    }elseif($task==='artifactRetire'){$artifactStore->retire($user,$post->getString('artifact', ''),$confirmed);$this->app->enqueueMessage('Archivo privado retirado. Se conservan los resultados del historial.');}
                    elseif($task==='deploymentCreate'){
                        $sites=$post->get('sites',[],'array');
                        if($post->getString('selection', '')==='all'){$sites=[];foreach(Factory::getContainer()->get(DatabaseInterface::class)->setQuery('SELECT id FROM #__nwm_sites ORDER BY id')->loadColumn() as $id)if(\Nicode\Component\NicodeWebMonitor\Administrator\Service\SiteAccess::allows($user,(int)$id,'nwm.deploy'))$sites[]=(int)$id;}
                        $campaign=$deploymentCampaigns->create($post->getString('artifact', ''),$sites,$post->getInt('pilot'),$confirmed);$redirect.='&campaign='.$campaign;
                        $this->app->enqueueMessage('Selección guardada. La revisión de cada destino prepara un plan; no instala ni confirma la ejecución.');
                    }else{
                        $redirect.='&campaign='.rawurlencode($campaign);
                        if($task==='deploymentReview')$deploymentCampaigns->tick($campaign,rtrim(\Joomla\CMS\Uri\Uri::root(),'/'));
                        elseif($task==='deploymentApprove')$deploymentCampaigns->approve($campaign,$post->getString('review_hash', ''),$confirmed);
                        elseif($task==='deploymentContinue')$deploymentCampaigns->continue($campaign,$confirmed);
                        elseif($task==='deploymentRecheck')$deploymentCampaigns->recheck($campaign,$confirmed);
                        else $deploymentCampaigns->cancel($campaign,$confirmed);
                        $this->app->enqueueMessage('Solicitud procesada. Consulta el resultado de cada sitio. Un resultado incierto no se interpreta como una instalación terminada.');
                    }
                }catch(\Throwable){$this->app->enqueueMessage('No se ha confirmado la solicitud. Comprueba los requisitos oficiales, tus permisos, la selección, la caducidad de los planes y las operaciones existentes. No repitas una instalación con resultado incierto.','error');}
                $this->app->redirect($redirect,303);return;
            }
            if(in_array($task,['providerProfiles','protectionProfiles','providerBegin','providerStep','providerStart','providerCancelReservation','backupScheduleCreate','backupScheduleToggle'],true)){
                // Provider operation identity is checked again by its coordinator.
                $id=$this->input->post->getInt('id');\Nicode\Component\NicodeWebMonitor\Administrator\Service\SiteAccess::permit($user,$id,'nwm.backup');
                try{
                    if($task==='backupScheduleCreate')$backupSchedules->create($id,$this->input->post->getInt('profile'),$this->input->post->getInt('frequency'),$this->input->post->getString('confirmed', '')==='1');
                    elseif($task==='backupScheduleToggle')$backupSchedules->toggle($this->input->post->getInt('schedule'),$this->input->post->getString('enabled', '')==='1');
                    elseif(in_array($task,['providerProfiles','protectionProfiles'],true)){
                        $r=$guidedMaintenance->call($id,'backups','backup_profiles');$items=[];
                        foreach(array_slice($r['profiles']??[],0,20) as $p)if(is_int($p['id']??null)&&is_string($p['label']??null))$items[]=['id'=>$p['id'],'label'=>mb_substr($p['label'],0,120)];
                        $this->app->setUserState('com_nicodewebmonitor.backup_profiles',['site'=>$id,'at'=>time(),'items'=>$items]);
                    }elseif($task==='providerBegin'){
                        if($this->input->post->getString('mode', '')==='queue')$jobs->enqueue([$id],'backup',['profile'=>$this->input->post->getInt('profile')],time()+max(0,min(10080,$this->input->post->getInt('delay',0)))*60,$this->input->post->getString('confirmed', '')==='1');
                        else $providerBackups->begin($id,$this->input->post->getInt('profile'),$this->input->post->getString('confirmed', '')==='1');
                    }
                    elseif($task==='providerStart')$providerBackups->start($this->input->post->getString('operation', ''),$this->input->post->getString('confirmed', '')==='1');
                    elseif($task==='providerCancelReservation')$providerBackups->cancelReservation($this->input->post->getString('operation', ''),$this->input->post->getString('confirmed', '')==='1');
                    else $providerBackups->step($this->input->post->getString('operation', ''),$this->input->post->getString('advance', '')==='1',$this->input->post->getString('confirmed', '')==='1',$this->input->post->getInt('expected_step',-1));
                    $this->app->enqueueMessage('Consulta procesada. Revisa el estado de la copia antes de continuar.');
                }catch(\Throwable){$this->app->enqueueMessage('No se ha confirmado la petición al proveedor. Revisa su preparación en Conector y consulta la operación existente; no inicies otra copia a ciegas.','error');}
                $this->app->redirect('index.php?option=com_nicodewebmonitor&site='.$id.($task==='protectionProfiles'?'&section=protection':'&section=maintenance&tool=backups'),303);return;
            }
            if($task==='observerRotate'){
                $token=(new \Nicode\Component\NicodeWebMonitor\Administrator\Service\CentralHealth(Factory::getContainer()->get(DatabaseInterface::class)))->rotate($user,$this->input->post->getString('confirmed', '')==='1');
                $this->app->setUserState('com_nicodewebmonitor.observer_once',$token);$this->app->redirect('index.php?option=com_nicodewebmonitor&screen=monitoring&setup=observer',303);return;
            }
            if($task==='changeReleaseChannel'){$distribution->save($user,$this->input->post->getCmd('channel', ''),$this->input->post->getString('confirmed', '')==='1');$this->app->enqueueMessage('Canal del paquete Central guardado.');$this->app->redirect('index.php?option=com_nicodewebmonitor&screen=distribution',303);return;}
            if(in_array($task,['jobsCreate','jobsChange','jobsSetup','jobsReconcile'],true)){
                try{
                    if($task==='jobsReconcile'){
                        $state=$jobs->reconcileUpdate($this->input->post->getInt('job'),$this->input->post->getString('confirmed', '')==='1');
                        $messages=['complete'=>'Resultado verificado. La reserva del grupo de servidor queda liberada sin reinstalar.','cancelled'=>'Cancelación verificada sin repetir instalación.','postchecking'=>'Resultado consultado. Sigue en cola o pendiente de comprobación; no se ha reinstalado.','uncertain'=>'El resultado sigue sin confirmar. Revisa la operación; no se repite instalación.'];
                        $this->app->enqueueMessage($messages[$state],$state==='uncertain'?'warning':'message');$this->app->redirect('index.php?option=com_nicodewebmonitor&screen=jobs',303);return;
                    }
                    elseif($task==='jobsSetup')$setup->enableOperations($user);
                    elseif($task==='jobsChange')$jobs->change($this->input->post->getInt('job'),$this->input->post->getCmd('state', ''));
                    else $jobs->enqueue($this->input->post->get('sites',[],'array'),$this->input->post->getCmd('kind', ''),[],time()+max(0,min(10080,$this->input->post->getInt('delay',0)))*60,$this->input->post->getString('confirmed', '')==='1');
                    $this->app->enqueueMessage('Cola actualizada. Los trabajos pendientes necesitan la tarea de Joomla activa y el disparador del hosting.');
                }catch(\Throwable $e){if($task==='jobsReconcile'&&(int)$e->getCode()===403)throw $e;$this->app->enqueueMessage('No se ha confirmado el cambio. Revisa los permisos, la selección y el estado del trabajo. Un trabajo incierto no se reejecuta automáticamente.','warning');}
                $this->app->redirect('index.php?option=com_nicodewebmonitor&screen=jobs',303);return;
            }
            if($task==='updateSchedule'){
                $id=$this->input->post->getInt('id');
                try{$jobs->enqueue([$id],'update',['operation'=>$this->input->post->getString('operation', ''),'review_hash'=>$this->input->post->getString('review_hash', '')],time()+60*max(1,min(5,$this->input->post->getInt('delay',1))),$this->input->post->getString('confirmed', '')==='1');$this->app->enqueueMessage('Actualización programada. Conserva la ventana local y revisa el resultado en Trabajos. Un permiso caducado bloquea la instalación.');}
                catch(\Throwable){$this->app->enqueueMessage('No se ha programado la actualización. Revisa el plan, los permisos y su caducidad.','warning');}
                $this->app->redirect('index.php?option=com_nicodewebmonitor&screen=jobs',303);return;
            }
            if($task==='coreCancel'){
                try{$coreUpdates->cancel($this->input->post->getString('operation', ''),$this->input->post->getString('confirmed', '')==='1');$this->app->enqueueMessage('Actualización cancelada antes de iniciar la instalación.');}
                catch(\Throwable){$this->app->enqueueMessage('No se ha confirmado la cancelación. Si la ejecución ya empezó, revisa el resultado; no se deshacen efectos.','warning');}
                $this->app->redirect($maintenanceReturn('core'),303);return;
            }
            if($task==='advisoriesRefresh'){
                $id=$this->input->post->getInt('id');
                try{(new \Nicode\Component\NicodeWebMonitor\Administrator\Service\Advisories(Factory::getContainer()->get(DatabaseInterface::class),$user))->refresh($id);$this->app->enqueueMessage('Consulta de OSV guardada. Su cobertura es limitada.');}
                catch(\Throwable){$this->app->enqueueMessage('No se ha renovado la consulta. Comprueba el consentimiento reciente del Conector, la versión compartida y la disponibilidad del proveedor.','warning');}
                $this->app->redirect('index.php?option=com_nicodewebmonitor&site='.$id.'&section=advisories',303);return;
            }
            if(in_array($task,['reportTemplateSave','reportTemplatePreview','reportTemplateRemove','reportTemplateReload','reportExport'],true)){
                $db=Factory::getContainer()->get(DatabaseInterface::class);$post=$this->input->post;
                $templates=new \Nicode\Component\NicodeWebMonitor\Administrator\Service\ReportTemplates($db,$user);
                $designClass=\Nicode\Component\NicodeWebMonitor\Administrator\Service\ReportDesign::class;
                $template=$post->getInt('template');$redirect='index.php?option=com_nicodewebmonitor&screen=reports';
                try{
                    if($task==='reportExport'){
                        $format=$post->getCmd('format', '');$design=$templates->design($template);$id=$post->getInt('id');
                        $exports=new \Nicode\Component\NicodeWebMonitor\Administrator\Service\ReportExports($db,$user);
                        $bytes=$id>0?$exports->site($id,$post->getInt('days',30),$format,$design):$exports->portfolio($post->getString('client', ''),$post->getInt('days',30),$format,$design);
                        $mime=\Nicode\Component\NicodeWebMonitor\Administrator\Service\ReportExports::FORMATS[$format];
                        $this->app->setHeader('Content-Type',$mime,true);$this->app->setHeader('Content-Disposition','attachment; filename="nicode-web-monitor.'.$format.'"',true);
                        $this->app->setHeader('Cache-Control','private, no-store',true);$this->app->setHeader('X-Content-Type-Options','nosniff',true);
                        $this->app->sendHeaders();echo $bytes;$this->app->close();return;
                    }
                    $redirect.='&view=template&template='.$template;$current=$templates->design($template);
                    if($task==='reportTemplateReload'){
                        $this->app->setUserState('com_nicodewebmonitor.report_draft',null);$this->app->enqueueMessage('Borrador descartado. Se ha cargado la revisión guardada.');
                    }elseif($task==='reportTemplateRemove'){
                        $templates->remove($template,$post->getString('revision', ''),$post->getString('confirmed', '')==='1');
                        $this->app->setUserState('com_nicodewebmonitor.report_draft',null);$redirect='index.php?option=com_nicodewebmonitor&screen=reports&view=templates';
                        $this->app->enqueueMessage('Plantilla eliminada. Las programaciones conservan el diseño aprobado al crearlas.');
                    }else{
                        $design=$current;
                        foreach(['title'=>160,'organization'=>120,'client'=>120,'intro'=>1200,'footer'=>300] as $key=>$maximum)$design[$key]=mb_substr($post->getString($key, ''),0,$maximum);
                        $design['accent']=mb_substr($post->getString('accent', ''),0,8);$design['layout']=substr($post->getCmd('layout', ''),0,16);$design['sections']=[];
                        for($slot=1;$slot<=count(\Nicode\Component\NicodeWebMonitor\Administrator\Service\ReportDesign::SECTIONS);$slot++)if(($section=substr($post->getCmd('section_'.$slot),0,24))!=='')$design['sections'][]=$section;
                        if($post->getString('clear_logo', '')==='1')$design['logo']='';
                        $draft=['id'=>$template,'label'=>mb_substr($post->getString('label', ''),0,120),'revision'=>substr($post->getString('revision', ''),0,64),'design'=>$design];
                        $this->app->setUserState('com_nicodewebmonitor.report_draft',$draft);
                        $upload=$this->input->files->get('logo',null,'array');
                        if(is_array($upload)&&($upload['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){
                            if($post->getString('clear_logo', '')==='1'||($upload['error']??-1)!==UPLOAD_ERR_OK||($upload['size']??0)>262144||!is_uploaded_file($upload['tmp_name']??''))throw new \InvalidArgumentException('Invalid report logo');
                            $design['logo']=$designClass::logo(file_get_contents($upload['tmp_name']));
                        }
                        $design=$designClass::clean($design);$draft['design']=$design;$this->app->setUserState('com_nicodewebmonitor.report_draft',$draft);
                        if($task==='reportTemplatePreview'){
                            $bytes=\Nicode\Component\NicodeWebMonitor\Administrator\Service\ReportDocument::pdf([$designClass::sample()],$design);
                            $this->app->setHeader('Content-Type','application/pdf',true);$this->app->setHeader('Content-Disposition','attachment; filename="vista-previa-informe.pdf"',true);
                            $this->app->setHeader('Cache-Control','private, no-store',true);$this->app->sendHeaders();echo $bytes;$this->app->close();return;
                        }
                        $saved=$templates->save($template,$draft['label'],$design,$draft['revision']);$this->app->setUserState('com_nicodewebmonitor.report_draft',null);
                        $redirect='index.php?option=com_nicodewebmonitor&screen=reports&view=template&template='.$saved;
                        $this->app->enqueueMessage('Plantilla guardada. Puedes descargar un informe o elegirla al programar un envío.');
                    }
                }catch(\Throwable $error){
                    if((int)$error->getCode()===403)throw $error;
                    $messages=[
                        'Template name required'=>'Escribe un nombre para la plantilla.',
                        'Template changed; reload before saving'=>'Otra pestaña cambió esta plantilla. Conservamos tu borrador; copia lo necesario o descártalo y recarga la revisión guardada.',
                        'Invalid report layout'=>'Revisa el título, la organización y los bloques: elige al menos uno, sin repetir.',
                        'Invalid report section'=>'Selecciona solo los bloques disponibles.',
                        'GD is required for report logos'=>'El PHP de esta web necesita GD para validar e incluir logotipos.',
                        'Cannot decode report logo'=>'No se puede leer ese logotipo. Elige un PNG/JPEG válido.',
                        'Normalized logo exceeds the image budget'=>'El logotipo supera el límite al procesarlo. Usa una imagen más pequeña.',
                        'PDF temporary storage must be outside the web root'=>'Configura el directorio temporal de PHP fuera del sitio para generar PDF.',
                        'Private PHP temporary directory required'=>'El directorio temporal privado de PHP debe existir y permitir escritura.',
                        'Choose between one and one hundred authorized sites'=>'Elige una cartera con entre uno y cien sitios autorizados.',
                    ];
                    $this->app->enqueueMessage('No se ha completado el informe. '.($messages[$error->getMessage()]??'Revisa los campos y el formato elegido. Si estabas editando, conservamos el borrador para corregirlo.'),'error');
                }
                $this->app->redirect($redirect,303);return;
            }
            if(in_array($task,['portfolioExport','reportSchedule','reportToggle','reportPlanEdit','reportPlanRemove','reportPlanReview','reportPlanReload'],true)){
                $reportRedirect='index.php?option=com_nicodewebmonitor&screen=reports&view=plans';
                if(in_array($task,['reportSchedule','reportPlanEdit'],true)){
                    $post=$this->input->post;$reportId=$task==='reportPlanEdit'?$post->getInt('schedule'):0;
                    $reportRedirect='index.php?option=com_nicodewebmonitor&screen=reports&view='.($reportId>0?'plan&schedule='.$reportId:'schedule');
                    $this->app->setUserState('com_nicodewebmonitor.report_plan_draft',['id'=>$reportId,'client'=>mb_substr($post->getString('client', ''),0,120),'recipient'=>substr($post->getString('recipient', ''),0,254),'days'=>$post->getInt('days',30),'frequency'=>$post->getInt('frequency'),'format'=>substr($post->getCmd('format', ''),0,8),'template'=>$post->getInt('template'),'revision'=>substr($post->getString('revision', ''),0,64)]);
                }
                try{
                    $db=Factory::getContainer()->get(DatabaseInterface::class);
                    if($task==='portfolioExport'){
                        $csv=(new \Nicode\Component\NicodeWebMonitor\Administrator\Service\Reports($db,$user))->portfolio($this->input->post->getString('client', ''),$this->input->post->getInt('days',30));
                        $this->app->setHeader('Content-Type','text/csv; charset=utf-8',true);$this->app->setHeader('Content-Disposition','attachment; filename="nicode-web-monitor.csv"',true);$this->app->sendHeaders();echo $csv;$this->app->close();return;
                    }
                    $schedules=new \Nicode\Component\NicodeWebMonitor\Administrator\Service\ReportSchedules($db,$user);
                    if($task==='reportPlanReload'){
                        $id=$this->input->post->getInt('schedule');$schedules->get($id);$this->app->setUserState('com_nicodewebmonitor.report_plan_draft',null);
                        $this->app->redirect('index.php?option=com_nicodewebmonitor&screen=reports&view=plan&schedule='.$id,303);return;
                    }
                    if($task==='reportPlanReview')$schedules->acknowledge($this->input->post->getInt('schedule'),$this->input->post->getInt('expected_run'),$this->input->post->getString('confirmed', '')==='1');
                    elseif($task==='reportPlanRemove')$schedules->remove($this->input->post->getInt('schedule'),$this->input->post->getString('revision', ''),$this->input->post->getString('confirmed', '')==='1');
                    elseif($task==='reportPlanEdit'){
                        $post=$this->input->post;$id=$post->getInt('schedule');$saved=$schedules->get($id);
                        $design=$post->getInt('template')===-1?json_decode($saved['definition'],true,16,JSON_THROW_ON_ERROR):(new \Nicode\Component\NicodeWebMonitor\Administrator\Service\ReportTemplates($db,$user))->design($post->getInt('template'));
                        $schedules->replace($id,$post->getString('revision', ''),$post->getString('client', ''),$post->getString('recipient', ''),$post->getInt('days'),$post->getInt('frequency'),$post->getString('confirmed', '')==='1',$post->getCmd('format', ''),$design);
                    }elseif($task==='reportToggle')$schedules->toggle($this->input->post->getInt('schedule'),$this->input->post->getString('enabled', '')==='1');
                    else $schedules->create($this->input->post->getString('client', ''),$this->input->post->getString('recipient', ''),$this->input->post->getInt('days',30),$this->input->post->getInt('frequency'),$this->input->post->getString('confirmed', '')==='1',$this->input->post->getCmd('format','csv'),(new \Nicode\Component\NicodeWebMonitor\Administrator\Service\ReportTemplates($db,$user))->design($this->input->post->getInt('template')));
                    $this->app->enqueueMessage('Programación guardada. Revisa la tarea de trabajos e informes y el SMTP de Joomla.');
                    $this->app->setUserState('com_nicodewebmonitor.report_plan_draft',null);$reportRedirect='index.php?option=com_nicodewebmonitor&screen=reports&view=plans';
                }catch(\Throwable $error){if((int)$error->getCode()===403)throw $error;$this->app->enqueueMessage('No se ha confirmado el informe. Revisa destinatario, permisos, formato y revisión de la programación. Una entrega incierta necesita pausa y revisión manual; no se reenvía automáticamente.','warning');}
                $this->app->redirect($reportRedirect,303);return;
            }
            if(in_array($task,['coreOffers','corePrepare'],true)){
                $id=$this->input->post->getInt('id');\Nicode\Component\NicodeWebMonitor\Administrator\Service\SiteAccess::permit($user,$id,'nwm.coreupdate');
                try{
                    if($task==='coreOffers'){
                        $this->app->setUserState('com_nicodewebmonitor.core_offers',null);
                        $r=$guidedMaintenance->call($id,'core','core_offers');$items=[];
                        foreach(array_slice($r['items']??[],0,20) as $o)if(is_string($o['from']??null)&&is_string($o['to']??null)&&\Nicode\Component\NicodeWebMonitor\Administrator\Service\JoomlaRuntime::sameMajor($o['from'],$o['to']))$items[]=array_intersect_key($o,array_flip(['extension_id','from','to','hash_algorithm']));
                        $this->app->setUserState('com_nicodewebmonitor.core_offers',['site'=>$id,'at'=>time(),'items'=>$items]);
                    }else{
                        if($this->input->post->getString('confirmed', '')!=='1')throw new \RuntimeException('Confirmation required');
                        $r=$guidedMaintenance->call($id,'core','core_prepare',['from'=>$this->input->post->getString('from', ''),'to'=>$this->input->post->getString('to', '')],true,true);
                        if(($r['status']??'')!=='prepared'||!preg_match('/^core-[a-f0-9]{32}$/D',$r['operation']??''))throw new \RuntimeException('Invalid preparation');
                        $coreUpdates->begin($id,$r['operation'],true,\Nicode\Component\NicodeWebMonitor\Administrator\Service\CorePlan::clean($r['plan']??[]),(int)($r['expires_at']??0));
                        $this->app->setUserState('com_nicodewebmonitor.core_offers',null);
                    }
                    $this->app->enqueueMessage('Consulta procesada. Preparar no instala ni pone Joomla en cola. Revisa la versión y confirma la siguiente acción.');
                }catch(\Throwable $error){
                    $this->app->setUserState('com_nicodewebmonitor.core_offers',null);
                    $messages=[
                        'provider_trusted_root_required'=>'No se ha encontrado la confianza inicial del proveedor oficial. Revisa la actualización nativa de Joomla en ese sitio.',
                        'provider_transactional_storage_required'=>'La caché de confianza requiere una tabla transaccional. Revisa la base de datos de Joomla en ese sitio antes de preparar.',
                        'provider_signed_metadata_unconfirmed'=>'No se han podido verificar la firma o la vigencia de las ofertas oficiales. Revisa la actualización nativa de Joomla; no se ha autorizado una instalación.',
                        'provider_metadata_changed'=>'Las referencias oficiales han cambiado durante la consulta. Vuelve a consultar las ofertas antes de preparar.',
                        'provider_budget_exhausted'=>'El proveedor no ha respondido dentro del tiempo previsto. Esta consulta no ejecuta la instalación.',
                        'provider_size_mismatch'=>'El tamaño descargado no coincide con la referencia firmada. El paquete no se ha preparado.',
                        'provider_download_unavailable'=>'No se ha podido descargar el paquete desde sus fuentes verificadas. Comprueba la conectividad saliente del sitio antes de preparar de nuevo.',
                        'provider_checksum_mismatch'=>'El paquete no coincide con la referencia verificada. El paquete no se ha preparado.',
                    ];
                    $this->app->enqueueMessage($messages[$error->getMessage()]??'No se ha confirmado la preparación. Comprueba el proveedor, la ventana offline y la recuperación local. Revisa cualquier preparación existente antes de repetir.','error');
                }
                $this->app->redirect('index.php?option=com_nicodewebmonitor&site='.$id.'&section=maintenance&tool=joomla',303);return;
            }
            if(in_array($task,['portfolioSave','sitePermissions','integrationSave','actionRead','actionApply','cacheClear','reportCsv','reportHtml'],true)){
                $id=$this->input->post->getInt('id');$post=$this->input->post;
                \Nicode\Component\NicodeWebMonitor\Administrator\Service\SiteAccess::permit($user,$id);
                $section=in_array($task,['portfolioSave','sitePermissions'],true)?'organization':($task==='integrationSave'?'alerts':(in_array($task,['reportCsv','reportHtml'],true)?'reports':'actions'));
                try{
                    if($task==='portfolioSave'){$portfolio->save($id,$post->getString('label', ''),$post->getString('client', ''),explode(',',$post->getString('tags', '')),$post->getString('server_group', ''));$audit->record($id,$user,'portfolio_save','complete');}
                    elseif($task==='sitePermissions'){$grants=[];foreach(\Nicode\Component\NicodeWebMonitor\Administrator\Service\SiteAccess::ACTIONS as $key)$grants[$key]=in_array($key,$post->get('permissions',[],'array'),true);$siteAccess->assign($id,$post->getInt('group'),$grants,$user);$audit->record($id,$user,'site_permissions','complete');}
                    elseif($task==='integrationSave'){$eventDelivery->save($id,$post->getString('enabled', '')==='1',$post->getString('recipient', ''),$post->getString('webhook', ''),$post->getString('signing_secret', ''),$post->getString('confirmed', '')==='1');$audit->record($id,$user,'integration_save','complete');}
                    elseif(in_array($task,['reportHtml','reportCsv'],true)){
                        $format=$task==='reportHtml'?'html':'csv';
                        $bytes=(new \Nicode\Component\NicodeWebMonitor\Administrator\Service\ReportExports(Factory::getContainer()->get(DatabaseInterface::class),$user))->site($id,$post->getInt('days',30),$format,\Nicode\Component\NicodeWebMonitor\Administrator\Service\ReportDesign::defaults());
                        $this->app->setHeader('Content-Type',\Nicode\Component\NicodeWebMonitor\Administrator\Service\ReportExports::FORMATS[$format],true);$this->app->setHeader('Content-Disposition','attachment; filename="nicode-web-monitor.'.$format.'"',true);$this->app->sendHeaders();echo $bytes;$this->app->close();return;
                    }elseif($task==='actionRead'){
                        $r=$guidedMaintenance->call($id,'actions','config_preview');
                        if(!preg_match('/^[a-f0-9]{64}$/D',$r['revision']??'')||!is_array($r['values']??null)||array_diff(array_keys($r['values']),['caching','cachetime','gzip','debug','offline']))throw new \RuntimeException('Invalid preview');
                        $this->app->setUserState('com_nicodewebmonitor.action_preview',['site'=>$id,'at'=>time()]+$r);
                    }else{
                        if($post->getString('confirmed', '')!=='1')throw new \RuntimeException('Confirmation required');
                        $fields=['groups'=>['com_content','com_modules','com_plugins','mod_menu','page']];$action='cache_clear';
                        if($task==='actionApply'){
                            $changes=[];foreach(['caching','cachetime','gzip','debug','offline'] as $key)if(in_array($key,$post->get('change',[],'array'),true))$changes[$key]=in_array($key,['caching','cachetime'],true)?$post->getInt($key):$post->getString($key, '')==='1';
                            $fields=['before_hash'=>$post->getString('revision', ''),'changes'=>$changes];$action='config_apply';
                        }
                        $audit->record($id,$user,$action,'requested');
                        try{$guidedMaintenance->call($id,'actions',$action,$fields,true,true);$audit->record($id,$user,$action,'complete');$this->app->setUserState('com_nicodewebmonitor.action_preview',null);}
                        catch(\Throwable $e){$audit->record($id,$user,$action,'uncertain');throw $e;}
                    }
                    $this->app->enqueueMessage('Acción confirmada. Revisa el resultado y los permisos guardados.');
                }catch(\Throwable){$this->app->enqueueMessage('No se ha confirmado la acción. Revisa el permiso del Conector y el estado actual antes de repetir.','error');}
                $this->app->redirect('index.php?option=com_nicodewebmonitor&site='.$id.'&section='.$section,303);return;
            }
            if ($task==='acceptCapability'){
                $capabilityGrants->accept($this->input->post->getInt('id'),$this->input->post->getCmd('capability', ''),$this->input->post->getString('grant_id', ''),$user,$this->input->post->getString('confirmed', '')==='1');
                $this->app->enqueueMessage('Autorización aceptada. Cada operación conserva sus comprobaciones y confirmación.');
                $this->app->redirect('index.php?option=com_nicodewebmonitor&site='.$this->input->post->getInt('id').'&section=connection',303);return;
            }
            if(in_array($task,['probeSave','probeRun'],true)){
                $id=$this->input->post->getInt('id');
                if($task==='probeSave'){
                    $publicMonitor->save($id,['enabled'=>$this->input->post->getString('enabled', '')==='1'?1:0,'interval_seconds'=>$this->input->post->getInt('interval_seconds',300),
                        'timeout_ms'=>$this->input->post->getInt('timeout_ms',5000),'slow_ms'=>$this->input->post->getInt('slow_ms',1500),'tls_days'=>$this->input->post->getInt('tls_days',30),
                        'muted_until'=>$this->input->post->getString('mute', '')==='1'?time()+3600:0]);
                    $this->app->enqueueMessage('Monitorización pública guardada. Solo se ejecuta con permiso reciente del Conector.');
                }else{
                    $result=$publicMonitor->run($id,true);
                    $this->app->enqueueMessage(isset($result['state'])?'Comprobación pública guardada. Revisa el resultado.':'No se ha realizado una comprobación: '.($result['status']??'unavailable'),'message');
                }
                $this->app->redirect('index.php?option=com_nicodewebmonitor&site='.$id.'&section=availability',303);return;
            }
            if(in_array($task,['updateOffers','updatePrepare'],true)){
                $post=$this->input->post;$id=$post->getInt('id');$extension=$post->getInt('extension_id');$operation='';
                try{
                    if($task==='updateOffers'){
                        $this->app->setUserState('com_nicodewebmonitor.guided_offer',[]);
                        $result=$guidedMaintenance->call($id,'updates','offers',['extension_id'=>$extension]);
                        $items=$result['items']??null;if(!is_array($items)||!array_is_list($items)||count($items)>1000)throw new \RuntimeException('Invalid offers');
                        $clean=[];foreach($items as $item){
                            if(($item['extension_id']??null)!==$extension||!is_string($item['from']??null)||!is_string($item['to']??null)||!preg_match('/^[0-9][a-zA-Z0-9.+_-]{0,79}$/D',$item['to'])||!version_compare($item['to'],$item['from'],'>'))throw new \RuntimeException('Invalid offer');
                            $clean[]=array_intersect_key($item,array_flip(['extension_id','from','to','hash_algorithm']));
                        }
                        $this->app->setUserState('com_nicodewebmonitor.guided_offer',['site_id'=>$registry->find($id)['site_id'],'extension_id'=>$extension,'received_at'=>time(),'items'=>$clean]);
                        $this->app->enqueueMessage('Proveedor consultado. Revisa la versión y prepara el paquete antes de instalar.');
                    }else{
                        $result=$guidedMaintenance->call($id,'updates','prepare_update',['extension_id'=>$extension,'from'=>$post->getString('from', ''),'to'=>$post->getString('to', '')],true,$post->getString('confirmed', '')==='1');
                        \Nicode\Component\NicodeWebMonitor\Administrator\Service\UpdateReview::validate($result);
                        $operation=$result['operation']??'';if(!is_string($operation)||!preg_match('/^[a-z0-9-]{8,64}$/D',$operation))throw new \RuntimeException('Invalid operation');
                        $updates->begin($id,$operation,true);$review=$updates->run($operation,false,false,true);
                        if(!($review['ok']??false))throw new \RuntimeException('Review not confirmed');
                        $this->app->enqueueMessage('Paquete descargado y revisado. La instalación requiere tu confirmación en esta ficha.');
                    }
                }catch(\Throwable $e){
                    $messages=['local_maintenance_window_required'=>'Abre una ventana de mantenimiento desde el Conector del sitio y verifica offline, procesos detenidos y recuperación.',
                        'provider_checksum_required'=>'El proveedor no publica un checksum admitido. Esta preparación automática no puede verificar el paquete.',
                        'capability_not_accepted'=>'Permite actualizaciones desde Conector y acepta la autorización en Central → ficha → Conexión.',
                        'compatible_offer_unavailable'=>'No se ha encontrado una oferta estable compatible en los proveedores del sitio.',
                        'offer_changed_or_ambiguous'=>'La oferta ha cambiado o es ambigua. Vuelve a consultar el proveedor.'];
                    $this->app->enqueueMessage($messages[$e->getMessage()]??'No se ha confirmado la preparación. Consulta las preparaciones del Conector antes de repetir; no se ha enviado ninguna instalación.','error');
                }
                $this->app->redirect('index.php?option=com_nicodewebmonitor&site='.$id.'&section=maintenance&tool=extensions'.($operation!==''?'&operation='.rawurlencode($operation):'&offer='.$extension),303);return;
            }
            if (!in_array($task, ['refreshReferences', 'issueCode', 'setupMonitoring', 'notificationRetry', 'remove', 'inspect', 'backupEnroll', 'backupBegin', 'backupAdvance', 'backupContinue', 'backupStatus', 'updateEnroll', 'updateDiscover', 'updateSelect', 'updateReview', 'updateBegin', 'updateExecute', 'updateStatus', 'coreUpdateEnroll', 'coreUpdateBegin', 'coreUpdateExecute', 'coreUpdateStatus'], true)) {
                throw new \RuntimeException('Unknown task', 404);
            }
            if($task==='refreshReferences'){
                $catalogService=new \Nicode\Component\NicodeWebMonitor\Administrator\Service\ReleaseCatalog(Factory::getContainer()->get(DatabaseInterface::class));
                $result=$catalogService->refresh($user,true);
                $this->app->enqueueMessage($result['status']==='updated'?'Referencias oficiales actualizadas.':'No se han podido actualizar todas las referencias. Se conservan las fechas de las últimas consultas.',$result['status']==='updated'?'message':'warning');
                $this->app->redirect('index.php?option=com_nicodewebmonitor'.($selectedSiteId>0?'&site='.$selectedSiteId.'&section=health':''),303);
                return;
            }
            if ($task === 'issueCode' || $task === 'setupMonitoring') {
                $selectedSiteId=0;$viewPage=$task==='issueCode'?'add':'monitoring';
                try {
                    if ($user->authorise('core.admin','com_nicodewebmonitor')) $setup->enable($user);
                    elseif ($task === 'setupMonitoring') throw new \RuntimeException('Access denied');
                    if ($task === 'issueCode') {
                        if (!in_array(strtolower((string)($_SERVER['HTTPS']??'')),['on','1'],true)) throw new \RuntimeException('HTTPS required');
                        $pairingCode = (new \Nicode\Component\NicodeWebMonitor\Administrator\Service\PairingService(Factory::getContainer()->get(DatabaseInterface::class),new CredentialVault($this->app->get('secret'))))->issue($user,$this->input->post->getString('label', ''));
                    }
                    $monitoring = $setup->status();
                } catch (\Throwable) {
                    $this->app->enqueueMessage('No se pudo preparar la conexión. Comprueba el nombre del sitio, HTTPS, tus permisos y el paquete central.','error');
                }
                $sites = $siteRows();
                $backupOperations = $selectedSiteId>0 && $viewSection==='maintenance' && $viewTool==='backups' && $canBackup ? $backups->recent($selectedSiteId) : [];
                $this->app->setHeader('Cache-Control','no-store, private',true);
                $this->app->setHeader('Referrer-Policy','no-referrer',true);
                require JPATH_ADMINISTRATOR . '/components/com_nicodewebmonitor/tmpl/registry.php';
                return;
            }
            if ($task === 'notificationRetry') {
                if ($this->input->post->getString('confirmed', '') !== '1') { throw new \RuntimeException('Confirmation required',403); }
                (new \Nicode\Component\NicodeWebMonitor\Administrator\Service\Notifications(Factory::getContainer()->get(DatabaseInterface::class), $user))->retry($this->input->post->getInt('id'));
                $this->app->enqueueMessage('One notification attempt authorized for the next monitoring task. No email was sent by this action.');
                $this->app->redirect('index.php?option=com_nicodewebmonitor&site='.$this->input->post->getInt('id').'&section=history');
                return;
            }
            if (str_starts_with($task, 'update')) {
                if (!$canUpdate || ($task === 'updateEnroll' && !$user->authorise('core.admin', 'com_nicodewebmonitor'))) {
                    throw new \RuntimeException('Access denied', 403);
                }
                $post = $this->input->post;
                try {
                    if ($task === 'updateDiscover') {
                        $id = $post->getInt('id');
                        // Clear old discovery first: a failed read must not look like a fresh success.
                        $this->app->setUserState('com_nicodewebmonitor.update_preparations', []);
                        $result = $updates->discover($id);
                        if (!($result['ok'] ?? false)) { throw new \RuntimeException('Discovery failed'); }
                        $site = $registry->find($id);
                        $this->app->setUserState('com_nicodewebmonitor.update_preparations',
                            ['site_id'=>$site['site_id'], 'read_at'=>time(), 'items'=>$result['items'], 'truncated'=>$result['truncated']]);
                    } elseif ($task === 'updateSelect') {
                        $id = $post->getInt('id'); $operation = $post->getString('operation', '');
                        if (!$updates->recent($id, $operation)) { $updates->begin($id, $operation, true); }
                        $result = $updates->run($operation, false, false, true);
                        if (!($result['ok'] ?? false)) { throw new \RuntimeException('Review failed'); }
                    } elseif ($task === 'updateReview') {
                        $result = $updates->run($post->getString('operation', ''), false, false, true);
                        if (!($result['ok'] ?? false)) { throw new \RuntimeException('Review failed'); }
                    } elseif ($task === 'updateEnroll') {
                        $updates->enroll($post->getInt('id'), $post->getString('update_credential', ''));
                    } elseif ($task === 'updateBegin') {
                        $updates->begin($post->getInt('id'), $post->getString('operation', ''), $post->getString('confirmed', '') === '1');
                    } else {
                        $result = $updates->run($post->getString('operation', ''), $task === 'updateExecute', $post->getString('confirmed', '') === '1', false, $post->getString('review_hash', ''));
                        if (!($result['ok'] ?? false)) { throw new \RuntimeException('Update request failed'); }
                    }
                    $this->app->enqueueMessage($task==='updateDiscover'?'Preparaciones consultadas. Selecciona una para comprobar el paquete y revisar sus condiciones.':($task==='updateReview'||$task==='updateSelect'?'Revisión recibida. Comprueba las versiones y condiciones antes de confirmar.':'Estado de la actualización guardado. Revisa el resultado de la operación.'));
                } catch (\Throwable) {
                    $this->app->enqueueMessage(in_array($task,['updateDiscover','updateSelect','updateReview'],true)
                        ?'No se ha podido completar la revisión. Comprueba la autorización del Conector, el paquete preparado y su ventana de mantenimiento. Esta consulta no instala extensiones.'
                        :'No se ha confirmado la actualización. Consulta su estado antes de realizar otra acción; no se ha repetido la instalación automáticamente.', 'error');
                }
                $this->app->redirect($maintenanceReturn('update'));
                return;
            }
            if (str_starts_with($task, 'coreUpdate')) {
                if (!$canCoreUpdate || ($task === 'coreUpdateEnroll' && !$user->authorise('core.admin', 'com_nicodewebmonitor'))) {
                    throw new \RuntimeException('Access denied', 403);
                }
                $post = $this->input->post;
                try {
                    if ($task === 'coreUpdateEnroll') {
                        $coreUpdates->enroll($post->getInt('id'), $post->getString('core_update_credential', ''));
                    } elseif ($task === 'coreUpdateBegin') {
                        $plan=['extension_id'=>$post->getInt('core_extension'),'from'=>$post->getString('core_from', ''),'to'=>$post->getString('core_to', ''),'package_sha256'=>$post->getString('core_hash', '')];
                        $coreUpdates->begin($post->getInt('id'), $post->getString('operation', ''), $post->getString('confirmed', '') === '1',$plan,$post->getInt('expires_at'));
                    } else {
                        $result = $coreUpdates->run($post->getString('operation', ''), $task === 'coreUpdateExecute', $post->getString('confirmed', '') === '1',$post->getString('review_hash', ''));
                        if (!($result['ok'] ?? false)) { throw new \RuntimeException('Update request failed'); }
                    }
                    $this->app->enqueueMessage(isset($result)&&($result['receipt']['status']??'')==='verified'&&($result['post_checks']??'')!=='passed'?'Instalación técnica verificada; comprueba las páginas posteriores antes de darla por terminada.':'Registro actualizado. Revisa el estado de la operación; en cola todavía no significa instalado.');
                } catch (\Throwable) {
                    $this->app->enqueueMessage('No se ha confirmado la solicitud. Revisa la preparación y sus protecciones; consulta el estado antes de otra acción. No se repite la instalación automáticamente.', 'error');
                }
                $this->app->redirect($maintenanceReturn('core'));
                return;
            }
            if (str_starts_with($task, 'backup')) {
                if (!$canBackup || ($task === 'backupEnroll' && !$user->authorise('core.admin', 'com_nicodewebmonitor'))) {
                    throw new \RuntimeException('Access denied', 403);
                }
                $post = $this->input->post;
                if ($task === 'backupContinue') {
                    $response = ['ok'=>false];
                    try {
                        $sequence = $post->getString('expected_sequence', '');
                        if (!preg_match('/^(0|[1-9][0-9]{0,9})$/D', $sequence)) {
                            throw new \InvalidArgumentException('Sequence required');
                        }
                        $result = $backups->run($post->getString('operation', ''), true, $post->getString('confirmed', '') === '1', (int)$sequence);
                        if ($result['ok'] ?? false) {
                            $receipt = $result['receipt'];
                            $response = ['ok'=>true, 'operation'=>$post->getString('operation', ''),
                                'status'=>$receipt['status'], 'next_sequence'=>(int)$receipt['next_sequence']];
                        }
                    } catch (\Throwable) { /* No receipt, token or driver detail in browser errors. */ }
                    $this->app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
                    $this->app->setHeader('Cache-Control', 'no-store', true);
                    $this->app->sendHeaders();
                    echo json_encode($response, JSON_THROW_ON_ERROR);
                    $this->app->close();
                    return;
                }
                try {
                    if ($task === 'backupEnroll') {
                        $backups->enroll($post->getInt('id'), $post->getString('backup_credential', ''));
                    } elseif ($task === 'backupBegin') {
                        $backups->begin($post->getInt('id'), $post->getString('confirmed', '') === '1');
                    } else {
                        $result = $backups->run($post->getString('operation', ''), $task === 'backupAdvance', $post->getString('confirmed', '') === '1');
                        if (!($result['ok'] ?? false)) { throw new \RuntimeException('Backup request failed'); }
                    }
                    $this->app->enqueueMessage('Backup journal updated. Capture completion does not verify restoration.');
                } catch (\Throwable) {
                    $this->app->enqueueMessage('Backup action not confirmed. Review the journal and query status before advancing an uncertain operation. No automatic retry was made.', 'error');
                }
                $this->app->redirect($maintenanceReturn('backup'));
                return;
            }
            if ($task === 'inspect') {
                $inspectedId = $this->input->post->getInt('id');
                $selectedSiteId=$inspectedId;$viewSection='inventory';
                $inspection = $registry->inspect($inspectedId);
                if(($inspection['ok']??false)&&($inspection['snapshot_saved']??false)&&($inspection['history_saved']??false)){
                    $this->app->enqueueMessage('Inventario actualizado. Puedes explorar sus categorías.');
                    $this->app->redirect('index.php?option=com_nicodewebmonitor&site='.$inspectedId.'&section=inventory'.($viewCategory!==''?'&category='.rawurlencode($viewCategory):''),303);
                    return;
                }
                $sites = $siteRows();
                $backupOperations = $selectedSiteId>0 && $viewSection==='maintenance' && $viewTool==='backups' && $canBackup ? $backups->recent($selectedSiteId) : [];
                require JPATH_ADMINISTRATOR . '/components/com_nicodewebmonitor/tmpl/registry.php';
                return;
            }
            try {
                $post = $this->input->post;
                $registry->remove($post->getInt('id'));
                $this->app->enqueueMessage('Site registry updated. Remote connector unchanged.');
            } catch (\Throwable $error) {
                // Never expose driver errors, query values or submitted credentials.
                $this->app->enqueueMessage('No se ha podido eliminar el registro. Comprueba tus permisos.', 'error');
            }
            $this->app->redirect('index.php?option=com_nicodewebmonitor');
            return;
        }
        $sites = $siteRows();
        $backupOperations = $selectedSiteId>0 && $viewSection==='maintenance' && $viewTool==='backups' && $canBackup ? $backups->recent($selectedSiteId) : [];
        require JPATH_ADMINISTRATOR . '/components/com_nicodewebmonitor/tmpl/registry.php';
    }
}
