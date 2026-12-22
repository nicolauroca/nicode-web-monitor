<?php
/** @license GPL-2.0-or-later */
namespace Nicode\Component\NicodeConnector\Administrator\Dispatcher;
defined('_JEXEC') or die;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Nicode\Component\NicodeConnector\Administrator\Service\Connection;
use Nicode\Component\NicodeConnector\Administrator\Service\CredentialVault;

final class Dispatcher extends \Joomla\CMS\Dispatcher\ComponentDispatcher
{
    public function dispatch()
    {
        if (!$this->app->isClient('administrator')) throw new \RuntimeException('Access denied',403);
        $this->checkAccess(); $user=$this->app->getIdentity();
        $connection=new Connection(Factory::getContainer()->get(DatabaseInterface::class),new CredentialVault($this->app->get('secret')));
        $maintenance=new \Nicode\Component\NicodeConnector\Administrator\Service\MaintenancePermissions(Factory::getContainer()->get(DatabaseInterface::class),new CredentialVault($this->app->get('secret')));
        $localMaintenance=new \Nicode\Component\NicodeConnector\Administrator\Service\LocalMaintenance(Factory::getContainer()->get(DatabaseInterface::class),$this->app->get('secret'));
        $backupAccount=new \Nicode\Component\NicodeConnector\Administrator\Service\BackupAccount(Factory::getContainer()->get(DatabaseInterface::class),new CredentialVault($this->app->get('secret')));
        $distribution=new \Nicode\Component\NicodeConnector\Administrator\Service\ReleaseChannel(Factory::getContainer()->get(DatabaseInterface::class),'nicodeconnector');
        $task=$this->input->getCmd('task','display');
        if ($task!=='display') {
            if ($this->input->getMethod()!=='POST' || !Session::checkToken('post') || !$user->authorise('core.admin','com_nicodeconnector') || $user->guest || $user->block) throw new \RuntimeException('Access denied',403);
            try {
                if(str_starts_with($task,'clone')){
                    $setup=new \Nicode\Component\NicodeConnector\Administrator\Service\CloneSetup(Factory::getContainer()->get(DatabaseInterface::class),$user,$this->app->get('secret'));$controller=new \Nicode\Component\NicodeConnector\Administrator\Service\CloneSetupController($setup,$user,$this->app);$page=$controller->post($task,$this->input->post);$this->app->enqueueMessage($task==='cloneProfileDraft'?'Ubicación guardada en un borrador privado de diez minutos.':'Paso de clonado registrado. Revisa su resultado.');$this->app->redirect('index.php?option=com_nicodeconnector&screen=cloning&clone='.$page,303);return;
                }
                if(in_array($task,['saveFileConsent','cancelFileLocal','resolveFileLocal'],true)){
                    $setup=new \Nicode\Component\NicodeConnector\Administrator\Service\FileConsent(Factory::getContainer()->get(DatabaseInterface::class),$user,$this->app->get('secret'));$post=$this->input->post;
                    if($task==='saveFileConsent')$setup->save($post->get('roots',[],'array'),$post->getString('write', '')==='1',$post->getString('php', '')==='1',$post->getString('revision', ''),$post->getString('confirmed', '')==='1');elseif($task==='resolveFileLocal')$setup->resolve($post->getString('operation', ''),$post->getString('review_hash', ''),$post->getString('confirmed', '')==='1');else $setup->cancel($post->getString('operation', ''),$post->getString('confirmed', '')==='1');
                    $this->app->enqueueMessage('Permisos o intento de archivos registrados.');$this->app->redirect('index.php?option=com_nicodeconnector&screen=files',303);return;
                }
                if(in_array($task,['saveUserConsent','cancelUserLocal','resolveUserLocal'],true)){
                    $setup=new \Nicode\Component\NicodeConnector\Administrator\Service\UserConsent(Factory::getContainer()->get(DatabaseInterface::class),$user,$this->app->get('secret'));$post=$this->input->post;
                    if($task==='saveUserConsent')$setup->save($post->getString('share', '')==='1',$post->getString('names', '')==='1',$post->getString('emails', '')==='1',$post->get('groups',[],'array'),$post->get('actions',[],'array'),$post->getString('revision', ''),$post->getString('confirmed', '')==='1');elseif($task==='resolveUserLocal')$setup->resolve($post->getString('operation', ''),$post->getString('review_hash', ''),$post->getString('confirmed', '')==='1');else $setup->cancel($post->getString('operation', ''),$post->getString('confirmed', '')==='1');
                    $this->app->enqueueMessage('Permisos o intento de usuarios registrados.');$this->app->redirect('index.php?option=com_nicodeconnector&screen=users',303);return;
                }
                if(in_array($task,['saveAdminAccess','revokeAdminAccess','saveAdminActivity','clearAdminActivity'],true)){
                    $setup=new \Nicode\Component\NicodeConnector\Administrator\Service\AdminIdentitySetup(Factory::getContainer()->get(DatabaseInterface::class),$user,$this->app->get('secret'));$post=$this->input->post;$yes=$post->getString('confirmed', '')==='1';
                    if($task==='saveAdminAccess')$setup->access($post->getString('enabled', '')==='1',$post->getInt('account'),$post->getInt('seconds'),rtrim(Uri::root(),'/'),$post->getString('revision', ''),$yes);
                    elseif($task==='revokeAdminAccess')$setup->revokeSessions($yes);elseif($task==='clearAdminActivity')$setup->clearActivity($post->getString('revision', ''),$yes);
                    else $setup->activity($post->getString('record', '')==='1',$post->getString('share', '')==='1',$post->getString('identities', '')==='1',$post->getString('sources', '')==='1',$post->get('events',[],'array'),$post->getString('revision', ''),$yes);
                    $this->app->enqueueMessage('Permisos y estado registrados. Revisa su resultado.');$this->app->redirect('index.php?option=com_nicodeconnector&screen='.(in_array($task,['saveAdminActivity','clearAdminActivity'],true)?'adminactivity':'adminaccess'),303);return;
                }
                if(in_array($task,['saveSecurity','startSecurityLocal','cancelSecurityLocal','reviewSecurityLocal'],true)){
                    $setup=new \Nicode\Component\NicodeConnector\Administrator\Service\SecuritySetup(Factory::getContainer()->get(DatabaseInterface::class),$user,$this->app->get('secret'));$post=$this->input->post;$yes=$post->getString('confirmed', '')==='1';
                    if($task==='saveSecurity')$setup->save($post->getString('storage', ''),$post->get('scopes',[],'array'),$post->getString('clamav', ''),$post->getString('database', ''),$post->getString('revision', ''),$yes,$post->getString('advisories', '')==='1');
                    elseif($task==='startSecurityLocal')$setup->start($yes);elseif($task==='cancelSecurityLocal')$setup->cancel($post->getString('operation', ''),$yes);
                    else $setup->review($post->getString('operation', ''),$post->getString('review_id', ''),$post->getString('review_hash', ''),$post->get('groups',[],'array'),$post->getString('reason', ''),$yes);
                    $this->app->enqueueMessage('Paso de seguridad registrado. Consulta su resultado y cobertura.');$this->app->redirect('index.php?option=com_nicodeconnector&screen=security',303);return;
                }
                if(in_array($task,['prepareIntegrity','cancelIntegrityLocal'],true)){
                    $setup=new \Nicode\Component\NicodeConnector\Administrator\Service\IntegritySetup(Factory::getContainer()->get(DatabaseInterface::class),$user,$this->app->get('secret'));$post=$this->input->post;
                    if($task==='prepareIntegrity')$setup->prepare($post->getString('storage',''),$post->getString('confirmed', '')==='1');else $setup->cancel($post->getString('operation', ''),$post->getString('confirmed', '')==='1');
                    $this->app->enqueueMessage('Configuración de integridad confirmada.');$this->app->redirect('index.php?option=com_nicodeconnector&screen=integrity',303);return;
                }
                if(in_array($task,['saveLifecycleConsent','cancelLifecycleLocal'],true)){
                    $provider=new \Nicode\Component\NicodeConnector\Administrator\Service\LifecycleConsent(Factory::getContainer()->get(DatabaseInterface::class),$user);$post=$this->input->post;
                    if($task==='saveLifecycleConsent')$provider->save($post->get('extensions',[],'array'),$post->get('actions',[],'array'),$post->getString('revision', ''),$post->getString('confirmed', '')==='1',$post->getString('dependencies_reviewed', '')==='1');
                    else $provider->cancel($post->getString('operation', ''),$post->getString('review_hash', ''),$post->getString('confirmed', '')==='1');
                    $this->app->enqueueMessage($task==='saveLifecycleConsent'?'Permisos locales de extensiones guardados.':'Operación no iniciada cancelada.');$this->app->redirect('index.php?option=com_nicodeconnector&screen=lifecycle',303);return;
                }
                if(in_array($task,['saveAutomaticConsent','revokeAutomaticConsent','abortAutomaticWindow','resolveAutomaticWindow'],true)){
                    $automatic=new \Nicode\Component\NicodeConnector\Administrator\Service\AutomaticConsent(Factory::getContainer()->get(DatabaseInterface::class),$user);$post=$this->input->post;
                    if($task==='resolveAutomaticWindow')$automatic->resolve($post->getString('period', ''),$post->getString('configuration_hash', ''),$post->getString('confirmed', '')==='1');
                    elseif($task==='abortAutomaticWindow')$automatic->abort($post->getString('period', ''),$post->getString('confirmed', '')==='1');
                    elseif($task==='revokeAutomaticConsent')$automatic->revoke($post->getString('revision', ''),$post->getString('confirmed', '')==='1');
                    else $automatic->save(['extensions'=>$post->get('extensions',[],'array'),'days'=>$post->get('days',[],'array'),'timezone'=>$post->getString('timezone', ''),'start'=>$post->getString('start', ''),'minutes'=>$post->getInt('minutes'),'valid_days'=>$post->getInt('valid_days'),'level'=>$post->getCmd('level', '')],$post->getString('revision', ''),$post->getString('confirmed', '')==='1',$post->getString('quiescence', '')==='1',$post->getString('recovery', '')==='1');
                    $outcomes=['resolveAutomaticWindow'=>'Periodo revisado y cerrado. Se conserva la configuración y no se reactiva la política de Central.','abortAutomaticWindow'=>'Ventana no ejecutada cancelada. Revisa el estado local antes de publicar el sitio.','revokeAutomaticConsent'=>'Autorización recurrente retirada. Las operaciones iniciadas conservan su resultado para revisión.','saveAutomaticConsent'=>'Autorización recurrente guardada. Revisa su alcance y vigencia.'];
                    $this->app->enqueueMessage($outcomes[$task]);$this->app->redirect('index.php?option=com_nicodeconnector&screen=automatic',303);return;
                }
                if($task==='cancelLocalExtension'){
                    (new \Nicode\Component\NicodeConnector\Administrator\Service\LocalExtensionQueue(Factory::getContainer()->get(DatabaseInterface::class),$user))->cancel($this->input->post->getString('operation', ''),$this->input->post->getString('revision', ''),$this->input->post->getString('confirmed', '')==='1');
                    $this->app->enqueueMessage('Cola local cancelada antes de iniciar la instalación.');$this->app->redirect('index.php?option=com_nicodeconnector&screen=extensionqueue',303);return;
                }
                if($task==='changeReleaseChannel'){$distribution->save($user,$this->input->post->getCmd('channel', ''),$this->input->post->getString('confirmed', '')==='1');$this->app->enqueueMessage('Canal del paquete Conector guardado.');$this->app->redirect('index.php?option=com_nicodeconnector&screen=distribution',303);return;}
                if($task==='setupBackupProvider'){
                    $backupAccount->setup($user,$this->input->post->get('profiles',[],'array'),$this->input->post->getString('confirmed', '')==='1');
                    $this->app->enqueueMessage('Cuenta API de copias preparada. La credencial permanece cifrada en este Joomla.');
                    $this->app->redirect('index.php?option=com_nicodeconnector&screen=backup',303);return;
                }
                if($task==='saveActionPolicy'){
                    $localMaintenance->policy($user,$this->input->post->get('allowed',[],'array'));
                    $this->app->enqueueMessage('Permisos de acciones guardados. Se aplican a cada petición.');
                    $this->app->redirect('index.php?option=com_nicodeconnector&screen=actions',303);return;
                }
                if($task==='saveQualitySharing'){
                    $connection->saveQualitySharing($user,$this->input->post->get('quality_allowed',[],'array'),$this->input->post->getString('confirmed', '')==='1');$this->app->enqueueMessage('Permisos de calidad web guardados. Las pruebas externas ya enviadas pueden continuar en el proveedor.');$this->app->redirect('index.php?option=com_nicodeconnector&screen=quality',303);return;
                }
                if($task==='savePublicMonitoring'){
                    $connection->savePublicMonitoring($user,$this->input->post->getString('allowed', '')==='1',$this->input->post->getString('advisories', '')==='1',$this->input->post->getString('page_checks', '')==='1');
                    $this->app->enqueueMessage('Permiso de monitorización pública guardado. Se aplica al renovar el inventario de Central.');
                    $this->app->redirect('index.php?option=com_nicodeconnector&screen=public',303);return;
                }
                if(in_array($task,['prepareWindow','closeWindow'],true)){
                    if($task==='closeWindow')$localMaintenance->close($user);
                    else $localMaintenance->prepare($user,$this->input->post->getString('private_path', ''),$this->input->post->getString('private_confirmed', '')==='1',$this->input->post->getString('writers_stopped', '')==='1',$this->input->post->getString('recovery_verified', '')==='1',$this->input->post->getString('set_offline', '')==='1',$this->input->post->getInt('deployment_minutes',15));
                    $this->app->enqueueMessage($task==='closeWindow'?'Ventanas manuales cerradas. Las autorizaciones recurrentes se retiran en su propia sección. Revisa operaciones pendientes antes de reactivar procesos.':'Ventanas locales preparadas. Revisa sus fechas y conserva las condiciones durante toda la operación.');
                    $this->app->redirect('index.php?option=com_nicodeconnector&screen=window',303);return;
                }
                if($task==='maintenancePermission'){
                    $maintenance->change($user,$this->input->post->getCmd('capability', ''),$this->input->post->getString('allow', '')==='1',$this->input->post->getString('confirmed', '')==='1');
                    $this->app->enqueueMessage($this->input->post->getString('allow', '')==='1'?'Autorización enviada a Central. Su administrador debe aceptarla antes de utilizarla.':'Acceso retirado en este sitio. Las operaciones iniciadas conservan su estado para revisión.');
                    $this->app->redirect('index.php?option=com_nicodeconnector&screen=advanced',303);return;
                }
                if ($task==='revokeAll') {
                    $connection->revokeAll($user,$this->input->post->getString('confirmed', '')==='1');
                    $this->app->enqueueMessage('Todos los accesos remotos revocados. Las operaciones ya iniciadas o en cola requieren revisión local; sus diarios y bloqueos se conservan.');
                } elseif ($task==='saveSharing') {
                    $connection->saveSharing($user,$this->input->post->get('sharing',[],'array'));
                    $this->app->enqueueMessage('Permisos de consulta guardados. Se aplican desde la próxima consulta del central.');
                    $this->app->redirect('index.php?option=com_nicodeconnector&screen=sharing',303);return;
                } elseif ($task==='connect') {
                    if (!in_array(strtolower((string)($_SERVER['HTTPS']??'')),['on','1'],true)) throw new \RuntimeException('https_required');
                    $connection->connect($this->input->post->getString('central_url', ''),$this->input->post->getString('code', ''),rtrim(Uri::root(),'/'));
                    $this->app->enqueueMessage('Conectado. El panel central ha verificado este sitio y guardado su primer inventario.');
                } elseif ($task==='disconnect' && $this->input->post->getString('confirmed', '')==='1') {
                    $connection->disconnect(); $this->app->enqueueMessage('Acceso de inventario revocado. Puedes eliminar el registro del panel central.');
                } else { throw new \RuntimeException('Invalid request'); }
            } catch (\Throwable $e) {
                if(in_array($task,['saveUserConsent','cancelUserLocal','resolveUserLocal'],true)){if((int)$e->getCode()===403)throw $e;$this->app->enqueueMessage(\Nicode\Component\NicodeConnector\Administrator\Service\RemoteUsers::ERRORS[$e->getMessage()]??'No se ha confirmado el cambio de permisos de usuarios.','warning');$this->app->redirect('index.php?option=com_nicodeconnector&screen=users',303);return;}
                if(in_array($task,['saveAdminAccess','revokeAdminAccess','saveAdminActivity','clearAdminActivity'],true)){if((int)$e->getCode()===403)throw $e;$this->app->enqueueMessage(\Nicode\Component\NicodeConnector\Administrator\Service\AdminAccess::ERRORS[$e->getMessage()]??'No se ha confirmado el cambio. Revisa la autorización local y las sesiones pendientes.','warning');$this->app->redirect('index.php?option=com_nicodeconnector&screen='.(in_array($task,['saveAdminActivity','clearAdminActivity'],true)?'adminactivity':'adminaccess'),303);return;}

                if(in_array($task,['saveSecurity','startSecurityLocal','cancelSecurityLocal','reviewSecurityLocal'],true)){if((int)$e->getCode()===403)throw $e;$this->app->enqueueMessage(\Nicode\Component\NicodeConnector\Administrator\Service\SecurityContract::ERRORS[$e->getMessage()]??'No se ha confirmado el paso de seguridad. Revisa permisos y el resultado vigente.','warning');$this->app->redirect('index.php?option=com_nicodeconnector&screen=security',303);return;}

                if(in_array($task,['saveLifecycleConsent','cancelLifecycleLocal'],true)){if((int)$e->getCode()===403)throw $e;$this->app->enqueueMessage('No se ha confirmado el cambio. Revisa permisos, selección y operación vigente. Una ejecución iniciada se consulta; no se cancela ni se repite.','warning');$this->app->redirect('index.php?option=com_nicodeconnector&screen=lifecycle',303);return;}
                if(in_array($task,['saveAutomaticConsent','revokeAutomaticConsent','abortAutomaticWindow','resolveAutomaticWindow'],true)){if((int)$e->getCode()===403)throw $e;$messages=['Resolve the uncertain installation first'=>'El instalador sigue incierto. Conserva su diario y bloqueo y completa la recuperación; revisar configuración no permite liberar ese intento.','Read the existing installation first'=>'Ya existe un intento de instalación. Revisa su resultado; no puede cancelarse como no ejecutado.','Review the current local configuration'=>'Ha cambiado la configuración o el periodo. Recarga y revisa el estado actual antes de cerrar.','Cancel the unstarted preparation first'=>'Primero cancela la preparación no ejecutada de esta ventana.','Configuration changed'=>'La configuración ha cambiado. Revisa de nuevo el estado actual.','Policy changed'=>'La autorización ha cambiado. Recarga el formulario antes de guardarlo.'];$this->app->enqueueMessage($messages[$e->getMessage()]??'No se ha confirmado el paso. Revisa permisos, selección, revisión vigente y ventana pendiente. No se repiten operaciones inciertas.','warning');$this->app->redirect('index.php?option=com_nicodeconnector&screen=automatic',303);return;}
                if($task==='cancelLocalExtension'){if((int)$e->getCode()===403)throw $e;$this->app->enqueueMessage('No se ha cancelado la cola. Comprueba el resultado: una instalación reservada no se puede cancelar ni repetir.','warning');$this->app->redirect('index.php?option=com_nicodeconnector&screen=extensionqueue',303);return;}
                if(in_array($task,['prepareWindow','closeWindow'],true)){
                    $this->app->enqueueMessage($e->getMessage()==='local_maintenance_reserved'?'Hay una operación de mantenimiento reservada. Revisa su resultado o cancélala antes de iniciar otra ventana. Cambiar de carpeta no descarta su bloqueo.':'No se ha confirmado la preparación. Comprueba los permisos, la carpeta privada y el modo offline. Revisa el estado antes de continuar.','error');
                    $this->app->redirect('index.php?option=com_nicodeconnector&screen=window',303);return;
                }
                if($task==='maintenancePermission'){
                    $this->app->enqueueMessage($e->getMessage()==='reconnect_required'?'Vuelve a vincular ambos paquetes actuales para habilitar el intercambio seguro de permisos.':'No se ha confirmado el cambio. Revisa el permiso local; puedes reenviar la autorización pendiente sin generar otra credencial.','error');
                    $this->app->redirect('index.php?option=com_nicodeconnector&screen=advanced',303);return;
                }
                if($task==='saveSharing'){
                    $this->app->enqueueMessage('No se ha podido confirmar el guardado. Revisa los permisos que aparecen en esta página antes de volver a guardar.','error');
                    $this->app->redirect('index.php?option=com_nicodeconnector&screen=sharing',303);return;
                }
                if($task==='disconnect'||$task==='revokeAll'){
                    $this->app->enqueueMessage('No se ha confirmado la revocación. Revisa el estado de los accesos antes de repetir la acción.','error');
                    $this->app->redirect('index.php?option=com_nicodeconnector&screen=access',303);return;
                }
                if(in_array($task,['saveFileConsent','cancelFileLocal','resolveFileLocal','saveUserConsent','cancelUserLocal','resolveUserLocal'],true)){
                    if((int)$e->getCode()===403)throw $e;$files=in_array($task,['saveFileConsent','cancelFileLocal','resolveFileLocal'],true);$messages=$files?\Nicode\Component\NicodeConnector\Administrator\Service\RemoteFiles::ERRORS:\Nicode\Component\NicodeConnector\Administrator\Service\RemoteUsers::ERRORS;
                    $this->app->enqueueMessage($messages[$e->getMessage()]??'No se ha confirmado el paso. Revisa los permisos y pendientes locales antes de repetir.','warning');$this->app->redirect('index.php?option=com_nicodeconnector&screen='.($files?'files':'users'),303);return;
                }
                if(str_starts_with($task,'clone')){if((int)$e->getCode()===403)throw $e;$messages=\Nicode\Component\NicodeConnector\Administrator\Service\PrivateClone::ERRORS;$this->app->enqueueMessage($messages[$e->getMessage()]??'No se ha confirmado este paso de clonado. Consulta el estado local antes de repetir.','warning');$this->app->redirect('index.php?option=com_nicodeconnector&screen=cloning&clone='.($task==='cloneProfileSave'?'database':'overview'),303);return;}
                $messages=['code_unavailable'=>'El código no es válido, ha caducado o ya se ha utilizado. Cancela el intento y genera otro en el central.',
                    'central_rate_limited'=>'El central ha alcanzado su límite de peticiones. Espera un minuto y repite el mismo intento, mientras el código siga vigente.',
                    'verification_failed'=>'El central no ha podido comprobar este sitio. Comprueba HTTPS, el acceso público y que el servidor permita la cabecera Authorization.',
                    'public_address_required'=>'La conexión necesita una dirección pública. No se admiten direcciones de red privada.',
                    'dns_failed'=>'No se ha podido resolver el dominio del central.',
                    'invalid_url'=>'Introduce la dirección HTTPS del Joomla central, sin /administrator ni parámetros.',
                    'tls_verification_failed'=>'El certificado HTTPS del central no se ha podido validar.',
                    'redirect_rejected'=>'El central redirige a otra dirección. Utiliza su dirección HTTPS definitiva.',
                    'central_auth_required'=>'La ruta de vinculación del central pide autenticación de inventario. Actualiza el paquete Central y, si está instalado allí, el paquete Conector de esta misma versión de desarrollo.',
                    'central_access_denied'=>'El central ha rechazado la vinculación (HTTP 403). Comprueba las restricciones de acceso o firewall del alojamiento.',
                    'central_component_missing'=>'No se encuentra la ruta de vinculación (HTTP 404). Comprueba la URL e instala el paquete Nicode Web Monitor — Central completo.',
                    'central_server_error'=>'El Joomla central ha devuelto un error de servidor. Revisa su registro de errores y que ambos paquetes estén actualizados.',
                    'connection_failed'=>'No se ha podido contactar con el central por HTTPS. Comprueba la URL, DNS y las conexiones salientes del hosting.',
                    'invalid_response'=>'El central no ha devuelto la respuesta JSON esperada. Comprueba si hay una pantalla de acceso, protección del hosting o versiones distintas de los paquetes.',
                    'connection_uncertain'=>'El central no ha confirmado la petición a tiempo. Repite el mismo intento antes de que caduque el código, o cancélalo para revocar el acceso.',
                    'connection_busy'=>'Ya hay otra conexión o desconexión en curso. Espera a que termine antes de repetir.',
                    'https_required'=>'Abre la administración de este Joomla mediante HTTPS.',
                    'pending_connection'=>'Hay una conexión pendiente. Repite el mismo código o cancela el intento antes de usar otro.',
                    'already_connected'=>'Este Joomla ya está conectado. Desconéctalo antes de cambiar de central.',
                    'package_incomplete'=>'Las piezas instaladas no son de la misma versión. Instala los ZIP completos Nicode Web Monitor — Central y Nicode Web Monitor — Conector de esta prerelease; no los ZIP internos individuales.'];
                $known=isset($messages[$e->getMessage()]);
                $this->app->enqueueMessage(($messages[$e->getMessage()]??'No se ha podido completar la vinculación por un error interno. Comprueba las versiones instaladas y el registro de errores de Joomla.') . ' [NWM: '.($known?$e->getMessage():'internal_error').']','error');
            }
            $this->app->redirect('index.php?option=com_nicodeconnector'); return;
        }
        $state=$connection->state();
        $maintenancePermissions=$maintenance->state();
        $publicMonitoringAllowed=$connection->publicMonitoring();
        $pageChecksAllowed=$connection->pageChecks();
        $externalAdvisoriesAllowed=$connection->externalAdvisories();
        $localMaintenanceState=$localMaintenance->state();
        $backupProviderState=$backupAccount->state();
        $sharing=$connection->sharing();
        $sharingCategories=\Nicode\Component\NicodeConnector\Administrator\Service\InventorySchema::categories();
        $this->app->setHeader('Cache-Control','no-store, private',true);
        $this->app->setHeader('Referrer-Policy','no-referrer',true);
        require JPATH_ADMINISTRATOR.'/components/com_nicodeconnector/tmpl/connection.php';
    }
}
