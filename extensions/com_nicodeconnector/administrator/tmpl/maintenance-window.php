<?php
defined('_JEXEC') or die;
use Joomla\CMS\HTML\HTMLHelper;
$local=$localMaintenanceState;
?>
<section class="nwm-panel nwm-section-intro"><h2>Ventanas manuales de mantenimiento</h2>
<p>Joomla core, el editor de archivos y la captura de clonado conservan una ventana de quince minutos. Para extensiones y distribución puedes autorizar quince minutos, una hora o cuatro horas. Cada plan necesita confirmación en Central. Las ventanas recurrentes se autorizan y retiran en su propia sección.</p><p><a href="index.php?option=com_nicodeconnector&amp;screen=automatic">Revisar automatización recurrente →</a></p>
<p><strong>Estado:</strong> <?= $local['window_until']>=time()?'Abierta hasta '.$escape(gmdate('Y-m-d H:i:s',$local['window_until'])).' UTC.':'Cerrada.' ?> · Joomla <?= $local['offline']?'offline':'online' ?>.</p>
<p>Extensiones: <?= ($local['extension_window_until']??0)>=time()?'autorizadas hasta '.$escape(gmdate('Y-m-d H:i:s',$local['extension_window_until'])).' UTC':'cerradas' ?>.</p>
<p>Distribución de paquetes: <?= ($local['deployment_window_until']??0)>=time()?'autorizada hasta '.$escape(gmdate('Y-m-d H:i:s',$local['deployment_window_until'])).' UTC':'cerrada' ?>.</p>
<?php if($user->authorise('core.admin')): ?><p><a href="index.php?option=com_nicodeconnector&amp;screen=extensionqueue">Revisar o cancelar extensiones en cola local →</a></p><?php endif; ?>
<form method="post"><input type="hidden" name="task" value="prepareWindow">
<label>Ventana de extensiones y distribución de paquetes <select class="form-select" name="deployment_minutes"><option value="15">Quince minutos</option><option value="60">Una hora</option><option value="240">Cuatro horas</option></select></label>
<label>Carpeta privada recomendada <input name="private_path" value="<?= $escape($local['storage']?:$local['recommended']) ?>" required></label>
<label><input type="checkbox" name="private_confirmed" value="1" required> Confirmo que esta ubicación está fuera de todas las webs de esta cuenta y solo es accesible para el servicio PHP.</label>
<label><input type="checkbox" name="writers_stopped" value="1" required> He detenido las tareas, administradores y procesos externos que pueden escribir durante todas las ventanas autorizadas.</label>
<label><input type="checkbox" name="recovery_verified" value="1" required> Dispongo de una copia recuperable y he comprobado el procedimiento de recuperación.</label>
<label><input type="checkbox" name="set_offline" value="1"> Activar también el modo offline de Joomla.</label>
<p class="nwm-action-warning">Offline no detiene otros procesos. Mantén las condiciones durante la operación y revisa cualquier resultado sin confirmar antes de volver a activar el sitio.</p>
<?= HTMLHelper::_('form.token') ?><button class="btn btn-primary">Abrir ventanas locales</button></form>
<?php if(max($local['window_until'],$local['deployment_window_until']??0)>=time()): ?><form method="post"><input type="hidden" name="task" value="closeWindow"><?= HTMLHelper::_('form.token') ?><button class="btn btn-outline-primary">Cerrar ventanas manuales</button></form><?php endif; ?>
<p><a href="index.php?option=com_nicodeconnector&amp;screen=advanced">← Volver a permisos de mantenimiento</a></p></section>
<section class="nwm-panel nwm-section-intro"><h2>Ejecutor independiente de mantenimiento</h2><p>El hosting debe ejecutar este comando cada minuto para procesar las actualizaciones de Joomla, las extensiones del propio Central, los paquetes y los cambios de usuarios/archivos y las fases de clonado confirmadas. La siguiente ejecución comprueba el resultado en un proceso nuevo. No se ejecutan comandos recibidos de Central.</p><code><?= $escape('php "'.JPATH_ADMINISTRATOR.'/components/com_nicodeconnector/cli/maintenance.php"') ?></code><p>Usa el PHP CLI de esta web. El comando requiere permisos locales vigentes, un administrador habilitado y una operación preparada y confirmada.</p></section>
