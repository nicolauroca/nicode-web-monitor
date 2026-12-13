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
                if($task==='cancelLocalExtension'){
                    (new \Nicode\Component\NicodeConnector\Administrator\Service\LocalExtensionQueue(Factory::getContainer()->get(DatabaseInterface::class),$user))->cancel($this->input->post->getString('operation'),$this->input->post->getString('revision'),$this->input->post->getString('confirmed')==='1');
                    $this->app->enqueueMessage('Cola local cancelada antes de iniciar la instalación.');$this->app->redirect('index.php?option=com_nicodeconnector&screen=extensionqueue',303);return;
                }
                if($task==='changeReleaseChannel'){$distribution->save($user,$this->input->post->getCmd('channel'),$this->input->post->getString('confirmed')==='1');$this->app->enqueueMessage('Canal del paquete Conector guardado.');$this->app->redirect('index.php?option=com_nicodeconnector&screen=distribution',303);return;}
                if($task==='setupBackupProvider'){
                    $backupAccount->setup($user,$this->input->post->get('profiles',[],'array'),$this->input->post->getString('confirmed')==='1');
                    $this->app->enqueueMessage('Cuenta API de copias preparada. La credencial permanece cifrada en este Joomla.');
                    $this->app->redirect('index.php?option=com_nicodeconnector&screen=backup',303);return;
                }
                if($task==='saveActionPolicy'){
                    $localMaintenance->policy($user,$this->input->post->get('allowed',[],'array'));
                    $this->app->enqueueMessage('Permisos de acciones guardados. Se aplican a cada petición.');
                    $this->app->redirect('index.php?option=com_nicodeconnector&screen=actions',303);return;
                }
                if($task==='savePublicMonitoring'){
                    $connection->savePublicMonitoring($user,$this->input->post->getString('allowed')==='1',$this->input->post->getString('advisories')==='1',$this->input->post->getString('page_checks')==='1');
                    $this->app->enqueueMessage('Permiso de monitorización pública guardado. Se aplica al renovar el inventario de Central.');
                    $this->app->redirect('index.php?option=com_nicodeconnector&screen=public',303);return;
                }
                if(in_array($task,['prepareWindow','closeWindow'],true)){
                    if($task==='closeWindow')$localMaintenance->close($user);
                    else $localMaintenance->prepare($user,$this->input->post->getString('private_path'),$this->input->post->getString('private_confirmed')==='1',$this->input->post->getString('writers_stopped')==='1',$this->input->post->getString('recovery_verified')==='1',$this->input->post->getString('set_offline')==='1',$this->input->post->getInt('deployment_minutes',15));
                    $this->app->enqueueMessage($task==='closeWindow'?'Ventana cerrada para nuevas preparaciones. Revisa las operaciones pendientes antes de reactivar procesos.':'Ventanas locales preparadas. Revisa sus fechas y conserva las condiciones durante toda la operación.');
                    $this->app->redirect('index.php?option=com_nicodeconnector&screen=window',303);return;
                }
                if($task==='maintenancePermission'){
                    $maintenance->change($user,$this->input->post->getCmd('capability'),$this->input->post->getString('allow')==='1',$this->input->post->getString('confirmed')==='1');
                    $this->app->enqueueMessage($this->input->post->getString('allow')==='1'?'Autorización enviada a Central. Su administrador debe aceptarla antes de utilizarla.':'Acceso retirado en este sitio. Las operaciones iniciadas conservan su estado para revisión.');
                    $this->app->redirect('index.php?option=com_nicodeconnector&screen=advanced',303);return;
                }
                if ($task==='revokeAll') {
                    $connection->revokeAll($user,$this->input->post->getString('confirmed')==='1');
                    $this->app->enqueueMessage('Todos los accesos remotos revocados. Las operaciones ya iniciadas o en cola requieren revisión local; sus diarios y bloqueos se conservan.');
                } elseif ($task==='saveSharing') {
                    $connection->saveSharing($user,$this->input->post->get('sharing',[],'array'));
                    $this->app->enqueueMessage('Permisos de consulta guardados. Se aplican desde la próxima consulta del central.');
                    $this->app->redirect('index.php?option=com_nicodeconnector&screen=sharing',303);return;
                } elseif ($task==='connect') {
                    if (!in_array(strtolower((string)($_SERVER['HTTPS']??'')),['on','1'],true)) throw new \RuntimeException('https_required');
                    $connection->connect($this->input->post->getString('central_url'),$this->input->post->getString('code'),rtrim(Uri::root(),'/'));
                    $this->app->enqueueMessage('Conectado. El panel central ha verificado este sitio y guardado su primer inventario.');
                } elseif ($task==='disconnect' && $this->input->post->getString('confirmed')==='1') {
                    $connection->disconnect(); $this->app->enqueueMessage('Acceso de inventario revocado. Puedes eliminar el registro del panel central.');
                } else { throw new \RuntimeException('Invalid request'); }
            } catch (\Throwable $e) {
                if($task==='cancelLocalExtension'){if((int)$e->getCode()===403)throw $e;$this->app->enqueueMessage('No se ha cancelado la cola. Comprueba el resultado: una instalación reservada no se puede cancelar ni repetir.','warning');$this->app->redirect('index.php?option=com_nicodeconnector&screen=extensionqueue',303);return;}
                if(in_array($task,['prepareWindow','closeWindow'],true)){
                    $this->app->enqueueMessage('No se ha confirmado la preparación. Comprueba los permisos, la carpeta privada y el modo offline. Revisa el estado antes de continuar.','error');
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
        require JPATH_ADMINISTRATOR.'/components/com_nicodeconnector/tmpl/connection.php';
    }
}
