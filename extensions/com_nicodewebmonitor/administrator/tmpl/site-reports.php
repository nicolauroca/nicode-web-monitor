<?php
defined('_JEXEC') or die;
use Joomla\CMS\HTML\HTMLHelper;
$report=(new \Nicode\Component\NicodeWebMonitor\Administrator\Service\Reports(\Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class),$user))->summary((int)$site['id'],30);
$activityView=$this->input->get->getCmd('rview','');
$log=$activityView==='activity'?$audit->recent((int)$site['id'],$user):[];$auditPages=max(1,(int)ceil(count($log)/25));$auditPage=max(1,min($auditPages,$this->input->get->getInt('page',1)));$log=array_slice($log,($auditPage-1)*25,25);
?>
<?php if($activityView===''): ?>
<section class="nwm-panel nwm-detail-panel"><h2>Informe del sitio</h2><p>Resumen de los últimos treinta días conservados. Las versiones y pendientes corresponden a la última observación; no reconstruyen el pasado. Los periodos sin sonda se muestran como cobertura desconocida.</p><dl class="nwm-info-grid"><div><dt>Consultas de inventario</dt><dd><?= (int)$report['inventory_checks'] ?></dd></div><div><dt>Aperturas de incidencia</dt><dd><?= (int)$report['incident_openings'] ?></dd></div><div><dt>Cobertura de sonda pública</dt><dd><?= $escape($report['coverage_percent']) ?> %</dd></div><div><dt>Disponibilidad durante cobertura</dt><dd><?= $report['availability_percent']===null?'Sin datos':$escape($report['availability_percent']).' %' ?></dd></div></dl>
<?php $designs=(new \Nicode\Component\NicodeWebMonitor\Administrator\Service\ReportTemplates(\Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class),$user))->all(); ?>
<form class="nwm-report-form" method="post"><input type="hidden" name="id" value="<?= (int)$site['id'] ?>"><input type="hidden" name="task" value="reportExport"><?php require __DIR__.'/report-options.php'; ?><?= HTMLHelper::_('form.token') ?><button class="nwm-button nwm-button--primary">Descargar informe</button></form></section>
<p><a href="<?= $escape($siteLink('reports').'&rview=activity') ?>">Ver actividad administrativa →</a></p>
<?php elseif($activityView==='activity'): ?><p><a href="<?= $escape($siteLink('reports')) ?>">← Informe del sitio</a></p>
<section class="nwm-panel nwm-detail-panel"><h2>Actividad administrativa</h2><p>Últimos cien eventos de Central. El administrador de la base de datos puede alterar este registro; no es una auditoría externa.</p><?php if(!$log): ?><p>Aún no hay eventos registrados.</p><?php else: ?><div class="nwm-table-wrap" tabindex="0" role="region" aria-label="Tabla de resultados desplazable"><table class="table"><thead><tr><th>Fecha UTC</th><th>Usuario</th><th>Acción</th><th>Resultado</th></tr></thead><tbody><?php foreach($log as $event): ?><tr><td><?= $escape($date($event['created_at'])) ?></td><td>#<?= (int)$event['actor'] ?></td><td><?= $escape($event['action']) ?></td><td><?= $escape($event['outcome']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>

<nav class="nwm-pagination" aria-label="Páginas de actividad"><?php foreach(['Anterior'=>$auditPage-1,'Siguiente'=>$auditPage+1] as $label=>$target)if($target>0&&$target<=$auditPages): ?><a href="<?= $escape($siteLink('reports').'&rview=activity&page='.$target) ?>"><?= $label ?></a><?php endif; ?></nav>

<?php else: ?><section class="nwm-panel"><h2>Sección no disponible</h2><a href="<?= $escape($siteLink('reports')) ?>">Volver al informe</a></section><?php endif; ?>
