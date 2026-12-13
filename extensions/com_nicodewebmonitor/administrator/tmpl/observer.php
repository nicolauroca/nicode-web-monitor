<?php
defined('_JEXEC') or die;
use Joomla\CMS\HTML\HTMLHelper;
if(!$canAdmin)throw new RuntimeException('Access denied',403);
$once=$this->app->getUserState('com_nicodewebmonitor.observer_once','');$this->app->setUserState('com_nicodewebmonitor.observer_once',null);
?>
<section class="nwm-panel nwm-detail-panel"><h2>Observador externo</h2><p>Si el servidor de Central cae, no puede enviar sus propias alertas. Ejecuta el observador en otro servidor o servicio de monitorización.</p>
<?php if($once): ?><label for="observer-key">Credencial de solo lectura · se muestra una vez</label><input id="observer-key" class="form-control" type="password" readonly value="<?= $escape($once) ?>" autocomplete="off"><p>Guárdala en la variable de entorno <code>NWM_OBSERVER_TOKEN</code> del observador. No contiene permisos de inventario ni mantenimiento.</p><?php endif; ?>
<p>El script <a href="https://github.com/nicolauroca/nicode-web-monitor/blob/main/tools/observer.py" target="_blank" rel="noopener noreferrer">observer.py</a> comprueba HTTPS, respuesta de Central y ejecución reciente del programador. Configura en el servidor externo una alerta cuando termine con código distinto de cero.</p>
<form method="post"><input type="hidden" name="task" value="observerRotate"><label><input type="checkbox" name="confirmed" value="1" required> Generar una credencial y revocar la anterior. Actualizaré la configuración del observador externo.</label><?= HTMLHelper::_('form.token') ?><button class="btn btn-primary">Generar credencial del observador</button></form><p><a href="index.php?option=com_nicodewebmonitor&amp;screen=monitoring">← Volver a comprobaciones</a></p></section>
