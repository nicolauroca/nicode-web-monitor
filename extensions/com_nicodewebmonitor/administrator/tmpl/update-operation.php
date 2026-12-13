<?php
/** @license GPL-2.0-or-later — full review before a separate, plan-bound confirmation. */
defined('_JEXEC') or die;
use Joomla\CMS\HTML\HTMLHelper;
$review = $op['review'] ?? null;
$updateLabel=$operationLabels[$op['status']]??($op['status']==='prepared'?'Revisión recibida; pendiente de confirmar':$op['status']);
if($op['status']==='queued')$updateLabel='En cola local; pendiente del ejecutor CLI';
if($op['status']==='cancelled')$updateLabel='Cancelada antes de reservar instalación';
if($op['status']==='updated'&&($op['protection']['post_state']??'')!=='passed')$updateLabel='Instalación aplicada; comprobación posterior pendiente';
$canExecuteReview = $canDispatch && ($maintenanceCredentialStored ?? false) && $op['status'] === 'prepared' && $review
    && $review['offline'] && $review['maintenance_available'] && $review['expires_at'] >= time()
    && ($op['protection']['pre_ready']??false) && ($op['protection']['approval_hash']??'')!=='';
?>
<article class="nwm-update" data-nwm-update-status="<?= $escape($op['status']) ?>">
<h3><?= $escape($review['identity']['element'] ?? 'Operación de actualización') ?></h3>
<p><strong><?= $escape($updateLabel) ?></strong> · <?= $escape(gmdate('Y-m-d H:i:s', (int)$op['updated_at'])) ?> UTC</p>
<?php if (!$review && isset($op['plan'])): ?><p>Versión de origen <?= $escape($op['plan']['from'] ?? null) ?> → destino <?= $escape($op['plan']['to'] ?? null) ?>.</p><?php endif; ?>
<?php if ($review): ?>
<div class="nwm-update-versions"><span>Instalada <strong><?= $escape($op['plan']['from']) ?></strong></span><span aria-hidden="true">→</span><span>Paquete preparado <strong><?= $escape($op['plan']['to']) ?></strong></span></div>
<dl class="nwm-update-checks"><div><dt>Paquete e identidad</dt><dd>Comprobados al revisar; se vuelven a comprobar al ejecutar.</dd></div><div><dt>Versión instalada</dt><dd>Coincidía con la preparación al revisar.</dd></div><div><dt>Modo offline observado</dt><dd><?= $review['offline'] ? 'Activado al revisar.' : 'Desactivado. Debe activarse y revisarse de nuevo.' ?></dd></div><div><dt>Ventana de preparación</dt><dd>Hasta <?= $escape(gmdate('Y-m-d H:i:s', $review['expires_at'])) ?> UTC<?= $review['expires_at'] < time() ? ' · Caducada. Renueva la preparación en el sitio y vuelve a revisarla.' : '' ?></dd></div></dl>
<p><strong>Mantenimiento compartido:</strong> <?= $review['maintenance_available'] ? 'Sin reserva pendiente al revisar; se obtiene el bloqueo al ejecutar.' : 'Hay una reserva pendiente. Revisa las otras operaciones antes de continuar.' ?></p>
<?php if ($review['targets']): ?><h4>Extensiones incluidas en el paquete</h4><ul><?php foreach ($review['targets'] as $target): ?><li><?= $escape($target['identity']['element']) ?>: <?= $escape($target['from']) ?> → <?= $escape($target['to']) ?></li><?php endforeach; ?></ul><?php endif; ?>
<p class="nwm-action-warning">La preparación local declara recuperación verificada y procesos detenidos. Esta revisión no prueba una restauración ni detecta todos los procesos externos. El modo offline no detiene cron ni otras escrituras.</p>
<?php endif; ?>
<?php $protectionKind='update';require __DIR__.'/maintenance-protection.php'; ?>
<?php if ($canDispatch && in_array($op['status'], ['ready','prepared'], true)): ?>
<form method="post" action="<?= $escape($updateRoot) ?>"><input type="hidden" name="task" value="updateReview"><input type="hidden" name="operation" value="<?= $escape($op['operation']) ?>"><?= HTMLHelper::_('form.token') ?><button class="btn btn-outline-primary"><?= $review ? 'Volver a comprobar preparación' : 'Comprobar preparación' ?></button></form>
<?php endif; ?>
<?php if ($canExecuteReview): ?>
<div class="nwm-update-confirm"><h4>Confirmar actualización en <?= $escape($selectedSite['label']) ?></h4>
<p class="nwm-muted"><?= $escape($selectedSite['base_url'] ?? '') ?></p>
<p class="nwm-action-warning">Se ejecutarán scripts de instalación. Un fallo puede dejar cambios parciales y requerir recuperación local.</p>
<form method="post" action="<?= $escape($updateRoot) ?>">
<input type="hidden" name="task" value="updateExecute"><input type="hidden" name="operation" value="<?= $escape($op['operation']) ?>"><input type="hidden" name="review_hash" value="<?= $escape($op['protection']['approval_hash']) ?>">
<label><input type="checkbox" name="confirmed" value="1" required> Confirmo <?= $escape($op['plan']['from']) ?> → <?= $escape($op['plan']['to']) ?> en este sitio; la recuperación y los procesos detenidos siguen verificados.</label>
<?= HTMLHelper::_('form.token') ?><button class="btn btn-primary">Confirmar y ejecutar actualización</button>
<a href="<?= $escape($updateRoot) ?>">Cancelar</a>
</form></div>
<?php endif; ?>
<?php if (!in_array($op['status'], ['ready','prepared'], true)): ?>
<?php if($op['status']==='queued'): ?><p class="nwm-action-warning">Pendiente del cron del Conector. El ejecutor independiente vuelve a comprobar permiso, ventana, modo offline y paquete. Esta petición no ha instalado la extensión.</p><form method="post"><input type="hidden" name="task" value="updateCancelLocal"><input type="hidden" name="operation" value="<?= $escape($op['operation']) ?>"><p><label><input type="checkbox" name="confirmed" value="1" required> Cancelar esta cola si todavía no se ha reservado la instalación.</label></p><?= HTMLHelper::_('form.token') ?><button class="btn btn-warning">Cancelar cola de extensión</button></form><?php endif; ?>
<?php if ($op['status'] === 'uncertain'): ?><p class="nwm-action-warning" role="status">Resultado sin confirmar. Consulta el estado y revisa los efectos. Esta operación no ofrece repetir la instalación.</p><?php endif; ?>
<form method="post" action="<?= $escape($updateRoot) ?>"><input type="hidden" name="task" value="updateStatus"><input type="hidden" name="operation" value="<?= $escape($op['operation']) ?>"><?= HTMLHelper::_('form.token') ?><button class="btn btn-outline-primary">Consultar estado de la actualización</button></form>
<?php endif; ?>
<?php if($canExecuteReview): ?><details class="nwm-inline-help"><summary>Programar este mismo plan</summary><p>La cola vuelve a comprobar el plan y sus permisos. Debe ejecutarse antes de que caduque la preparación; conserva el modo offline y los demás escritores detenidos.</p><form method="post"><input type="hidden" name="task" value="updateSchedule"><input type="hidden" name="id" value="<?= (int)$selectedSite['id'] ?>"><input type="hidden" name="operation" value="<?= $escape($op['operation']) ?>"><input type="hidden" name="review_hash" value="<?= $escape($op['protection']['approval_hash']) ?>"><label for="update-delay">Inicio previsto</label><select class="form-select" id="update-delay" name="delay"><option value="1">Dentro de un minuto</option><option value="3">Dentro de tres minutos</option></select><p><label><input type="checkbox" name="confirmed" value="1" required> Confirmo programar esta instalación y conservar la ventana de mantenimiento hasta verificar el resultado.</label></p><?= HTMLHelper::_('form.token') ?><button class="btn btn-warning">Programar instalación revisada</button></form></details><?php endif; ?>
<details><summary>Detalles técnicos e historial</summary><p>Referencia: <?= $escape($op['operation']) ?>. Fechas UTC; últimas 50 observaciones.</p>
<?php if (isset($op['compound'])): ?><h4>Observaciones del paquete y sus extensiones</h4>
<?php foreach (['before'=>'Antes de actualizar','observed'=>'Última observación guardada'] as $phase=>$label): ?><h5><?= $label ?></h5>
<?php if ($op['compound'][$phase] === null): ?><p>Sin observación disponible. Consulta el estado y revisa los efectos.</p>
<?php else: ?><ul><?php foreach (array_merge($op['compound'][$phase]['parents'],$op['compound'][$phase]['children']) as $row): ?><li><?= $escape($row['identity']['type'].' '.$row['identity']['element']) ?>; ID <?= (int)$row['id'] ?>; ID del paquete <?= (int)$row['package_id'] ?>; versión <?= $escape($row['version'] ?? 'No disponible') ?></li><?php endforeach; ?></ul><?php endif; endforeach; endif; ?>
<ol><?php foreach ($op['history'] ?? [] as $event): ?><li><?= $escape(gmdate('Y-m-d H:i:s', (int)$event['recorded_at'])) ?> — <?= $escape($event['status']) ?>; usuario #<?= (int)$event['actor_id'] ?></li><?php endforeach; ?></ol></details>
</article>
