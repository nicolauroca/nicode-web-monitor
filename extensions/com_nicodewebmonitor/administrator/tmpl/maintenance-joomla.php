<?php
/** @license GPL-2.0-or-later */
defined('_JEXEC') or die;
use Joomla\CMS\HTML\HTMLHelper;
?>
<?php if ($canCoreUpdate): ?>
<section aria-label="Actualizaciones de Joomla"><h2>Actualizaciones preparadas de Joomla</h2>
<p class="nwm-tool-summary">Consulta las ofertas verificadas, prepara una versión y revisa el plan antes de confirmar la cola. La instalación y verificación necesitan el ejecutor del sitio.</p>
<?= $maintenanceHelp('Cómo funciona la cola de Joomla','Las ofertas oficiales se verifican con la confianza instalada de Joomla y sus requisitos. Preparar descarga y comprueba el paquete, sin instalarlo. Tras revisar el plan, una confirmación separada lo pone en cola para el CLI. Otro proceso verifica las versiones y el esquema. Una operación incierta solo admite consulta de estado, sin reintentos automáticos.') ?>
<?php
$coreOffers=$this->app->getUserState('com_nicodewebmonitor.core_offers',[]);
if(!is_array($coreOffers)||($coreOffers['site']??0)!==(int)$selectedSite['id']||($coreOffers['at']??0)<time()-300)$coreOffers=[];
?>
<form method="post"><input type="hidden" name="task" value="coreOffers"><input type="hidden" name="id" value="<?= (int)$selectedSite['id'] ?>"><?= HTMLHelper::_('form.token') ?><button class="btn btn-primary">Consultar proveedor de Joomla</button></form>
<?php if(isset($coreOffers['items'])&&$coreOffers['items']===[]): ?><p role="status">No hay ofertas nuevas compatibles confirmadas para este sitio. Consulta su versión y sus requisitos antes de solicitar otra actualización.</p><?php endif; ?>
<?php foreach($coreOffers['items']??[] as $offer): ?><article class="nwm-panel"><h3>Joomla <?= $escape($offer['from']) ?> → <?= $escape($offer['to']) ?></h3><p>Se descargará el paquete del proveedor registrado y se verificará su integridad. Requiere ventana local offline y recuperación comprobada.</p><form method="post"><input type="hidden" name="task" value="corePrepare"><input type="hidden" name="id" value="<?= (int)$selectedSite['id'] ?>"><input type="hidden" name="from" value="<?= $escape($offer['from']) ?>"><input type="hidden" name="to" value="<?= $escape($offer['to']) ?>"><label><input type="checkbox" name="confirmed" value="1" required> Confirmo preparar esta versión. Todavía no se instalará.</label><?= HTMLHelper::_('form.token') ?><button class="btn btn-primary">Preparar paquete y revisión</button></form></article><?php endforeach; ?>
<p><a href="<?= $escape($siteLink('connection')) ?>">Revisar autorización enviada por Conector →</a></p>
<?php foreach ($coreUpdateOperations as $operationIndex=>$op): $coreLabel=$op['status']==='verified'&&($op['protection']['post_state']??'')!=='passed'?'Instalación verificada; páginas pendientes':($operationLabels[$op['status']]??$op['status']); ?>
<article class="nwm-update" data-nwm-core-status="<?= $escape($op['status']) ?>">
<details class="nwm-maint-operation" <?= $operationIndex===0?'open':'' ?>><summary><span>Actualización de Joomla · <?= $escape($coreLabel) ?></span><time><?= $escape(gmdate('Y-m-d H:i:s', (int)$op['updated_at'])) ?> UTC</time></summary><div class="nwm-maint-operation-body">
<h3>Joomla <?= $escape(($op['plan']['from']??'—').' → '.($op['plan']['to']??'—')) ?></h3><p>Sitio #<?= (int)$op['site'] ?>; estado: <?= $escape($op['status']) ?> (<?= $escape($operationLabels[$op['status']]??'Consultar estado') ?>)</p>
<form method="post" action="<?= $escape($maintenanceUrl($viewTool)) ?>"><input type="hidden" name="task" value="coreUpdateStatus"><input type="hidden" name="operation" value="<?= $escape($op['operation']) ?>">
<?= HTMLHelper::_('form.token') ?><button class="btn btn-outline-primary">Consultar estado de la actualización</button></form>
<?php if ($op['status']==='uncertain'): ?><p class="nwm-action-warning" role="status">Resultado sin confirmar. Consulta el estado; revisa los efectos antes de solicitar otra ejecución.</p><?php endif; ?>
<?php if(in_array($op['status'],['queued','uncertain'],true)&&isset($op['plan'])): ?><form method="post"><input type="hidden" name="task" value="coreCancel"><input type="hidden" name="operation" value="<?= $escape($op['operation']) ?>"><label><input type="checkbox" name="confirmed" value="1" required> Cancelar únicamente si el ejecutor todavía no ha reservado la instalación. No deshace cambios ya iniciados.</label><?= HTMLHelper::_('form.token') ?><button class="btn btn-outline-danger">Cancelar instalación pendiente</button></form><?php endif; ?>
<?php $protectionKind='core';require __DIR__.'/maintenance-protection.php'; ?>
<?php if ($canDispatch && $maintenanceCredentialStored && $op['status']==='ready'&&($op['protection']['pre_ready']??false)&&($op['protection']['approval_hash']??'')!==''): ?>
<p class="nwm-action-warning">Enviar a cola no instala Joomla. El ejecutor local debe realizar la actualización y verificarla en otro proceso. Verifica recuperación y procesos detenidos.</p>
<form method="post" action="<?= $escape($maintenanceUrl($viewTool)) ?>"><input type="hidden" name="task" value="coreUpdateExecute"><input type="hidden" name="operation" value="<?= $escape($op['operation']) ?>"><input type="hidden" name="review_hash" value="<?= $escape($op['protection']['approval_hash']) ?>">
<label><input type="checkbox" name="confirmed" value="1" required> Quiero poner esta actualización de Joomla en cola. El ejecutor CLI remoto debe ejecutarla y verificarla.</label>
<?= HTMLHelper::_('form.token') ?><button class="btn btn-primary">Poner actualización de Joomla en cola</button></form>
<?php endif; ?>
<details><summary>Historial de mantenimiento (últimas 50 observaciones)</summary>
<p>Observaciones guardadas para esta operación. Las fechas se muestran en UTC.</p>
<ol><?php foreach ($op['history'] ?? [] as $event): ?>
<li><?= $escape(gmdate('Y-m-d H:i:s', (int)$event['recorded_at'])) ?> — <?= $escape($event['status']) ?>; usuario #<?= (int)$event['actor_id'] ?><?php if ($event['next_sequence'] !== null): ?>; siguiente paso <?= (int)$event['next_sequence'] ?><?php endif; ?></li>
<?php endforeach; ?></ol></details>
</div></details></article>
<?php endforeach; ?></section>
<?php endif; ?>
