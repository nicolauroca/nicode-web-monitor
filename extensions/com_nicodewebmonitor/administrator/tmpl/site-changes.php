<?php
defined('_JEXEC') or die;
use Joomla\CMS\HTML\HTMLHelper;
use Nicode\Component\NicodeWebMonitor\Administrator\Service\InventoryChanges;
use Nicode\Component\NicodeWebMonitor\Administrator\Service\InventoryDiff;
use Nicode\Component\NicodeWebMonitor\Administrator\Service\InventorySchema;
$filter=$this->input->get->getCmd('filter','pending')==='all'?'all':'pending';
$listing=$inventoryChanges->listing((int)$site['id'],$filter,$this->input->get->getInt('page',1));
$changeId=$this->input->get->getInt('change');$detail=$changeId?$inventoryChanges->detail((int)$site['id'],$changeId):null;
$listUrl=$siteLink('changes').'&filter='.$filter.'&page='.$listing['page'];
$kindLabels=['added'=>'Extensión añadida','removed'=>'Extensión retirada','changed'=>'Valor cambiado'];
$fieldLabel=static fn($r)=>$r['field_name']!==''?(($r['category']==='extensions'?InventorySchema::rowFields()['extensions']:InventorySchema::fields()[$r['category']])[$r['field_name']][0]??'Valor'):'Inventario de extensiones';
$subjectLabel=static function($r){$subject=json_decode($r['subject'],true);return $r['category']==='extensions'?($subject['name']??$subject['element']??'Extensión'):(InventorySchema::categories()[$r['category']][0]??'Dato compartido');};
$displayValue=static function($value)use(&$displayValue):string{if($value===null)return 'Sin dato';if(is_bool($value))return $value?'Sí':'No';if(is_array($value))return 'Versión: '.$displayValue($value['version']??null).' · Activada: '.$displayValue($value['enabled']??null);return (string)$value;};
$reviewRows=$changeId?($detail?[$detail]:[]):$listing['rows'];
?>
<?php if($changeId): ?>
<section class="nwm-panel nwm-detail-panel" data-nwm-change-detail>
<?php if(!$detail): ?><h2>Cambio no disponible</h2><p>Puede haberse retirado por conservación o por un permiso de consulta revocado.</p>
<?php else: ?>
<p class="nwm-section-label"><?= $escape($kindLabels[$detail['kind']]??'Cambio detectado') ?></p><h2><?= $escape($subjectLabel($detail)) ?></h2>
<p><?= $escape($fieldLabel($detail)) ?> · Detectado <?= $escape($date($detail['observed_at'])) ?> UTC.</p>
<?php if($detail['category']==='extensions'): $subject=json_decode($detail['subject'],true); ?><p class="nwm-field-help"><?= $escape($subject['type'].' · '.$subject['element'].($subject['folder']!==''?' · '.$subject['folder']:'')) ?> · <?= (int)$subject['client_id']===1?'Administración':'Sitio' ?></p><?php endif; ?>
<dl class="nwm-software-grid"><div><dt>Antes</dt><dd><?= $escape($detail['kind']==='added'?'No aparece instalada':$displayValue(json_decode($detail['before_value'],true))) ?></dd></div><div><dt>Después</dt><dd><?= $escape($detail['kind']==='removed'?'No aparece instalada':$displayValue(json_decode($detail['after_value'],true))) ?></dd></div></dl>
<p>Entre inventarios de <?= $escape(gmdate('d/m/Y · H:i:s',strtotime($detail['previous_collected_at']))) ?> y <?= $escape(gmdate('d/m/Y · H:i:s',strtotime($detail['collected_at']))) ?> UTC. La hora exacta del cambio y su autor no se conocen.</p>
<p><?= (int)$detail['reviewed_at']?'Revisado el '.$escape($date($detail['reviewed_at'])).' UTC.':'Pendiente de revisión.' ?> Revisar registra una lectura; no acredita que el cambio esté autorizado ni modifica el sitio.</p>
<?php endif; ?></section>
<?php else:
    $current=$registry->latest((int)$site['id']);$coverage=($current['ok']??false)?InventoryDiff::coverage($current['inventory']):[];
    $coverageLabels=['available'=>'Disponible','incomplete'=>'Incompleta','denied'=>'No compartida','unavailable'=>'Sin datos','error'=>'Error de consulta'];
?>
<section class="nwm-panel nwm-detail-panel"><h2>Cambios detectados</h2><p>Compara versiones, extensiones y ajustes compartidos entre dos inventarios consecutivos. La primera lectura establece la referencia.</p>
<details><summary>Qué cubre este historial</summary><p>Hasta 1.000 cambios por sitio y 90 días. No es un registro completo de actividad ni un escáner de archivos o malware. Una lectura incompleta no demuestra una retirada; un permiso revocado elimina los detalles guardados de esa categoría. No genera avisos automáticos de cambios.</p><p>La comparación requiere fechas ordenadas y distintas. Las lecturas de la misma fecha, atrasadas o futuras no acreditan un cambio.</p>
<?php if($coverage): ?><ul><?php foreach($coverage as $category=>$status): ?><li><?= $escape(InventorySchema::categories()[$category][0]) ?>: <?= $escape($coverageLabels[$status]??'Sin datos') ?>.</li><?php endforeach; ?></ul><?php else: ?><p>Todavía no hay inventario guardado.</p><?php endif; ?></details>
<p><a href="<?= $escape($siteLink('changes').'&filter=pending') ?>" <?= $filter==='pending'?'aria-current="page"':'' ?>>Pendientes</a> · <a href="<?= $escape($siteLink('changes').'&filter=all') ?>" <?= $filter==='all'?'aria-current="page"':'' ?>>Todos los conservados</a></p>
<p><?= (int)$listing['total'] ?> cambios <?= $filter==='pending'?'pendientes conservados':'conservados' ?> · Página <?= (int)$listing['page'] ?> de <?= (int)$listing['pages'] ?>.</p></section>
<?php if(!$listing['rows']): ?><section class="nwm-panel nwm-detail-panel"><h3>No hay cambios en esta vista</h3><p>La ausencia de registros no acredita que el sitio no haya cambiado. Revisa la cobertura y las fechas del inventario.</p></section><?php else: ?>
<div class="nwm-table-wrap nwm-check-results" tabindex="0" role="region" aria-label="Cambios del inventario"><table class="table"><thead><tr><th>Elemento</th><th>Cambio</th><th>Detectado · UTC</th><th>Revisión</th><th>Acceso</th></tr></thead><tbody>
<?php foreach($listing['rows'] as $row): ?><tr data-nwm-change="<?= (int)$row['id'] ?>"><td><strong><?= $escape($subjectLabel($row)) ?></strong></td><td><?= $escape($kindLabels[$row['kind']]??'Cambio') ?><br><span class="nwm-field-help"><?= $escape($fieldLabel($row)) ?></span></td><td><?= $escape($date($row['observed_at'])) ?></td><td><?= (int)$row['reviewed_at']?'Revisado':'Pendiente' ?></td><td><a href="<?= $escape($listUrl.'&change='.(int)$row['id']) ?>">Entrar</a></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
<nav class="nwm-back-row" aria-label="Páginas de cambios"><?php if($listing['page']>1): ?><a href="<?= $escape($siteLink('changes').'&filter='.$filter.'&page='.($listing['page']-1)) ?>">← Anterior</a><?php endif; ?> <?php if($listing['page']<$listing['pages']): ?><a href="<?= $escape($siteLink('changes').'&filter='.$filter.'&page='.($listing['page']+1)) ?>">Siguiente →</a><?php endif; ?></nav>
<?php endif;
$pending=array_filter($reviewRows,static fn($r)=>(int)$r['reviewed_at']===0);
if($pending): ?>
<section class="nwm-panel nwm-detail-panel"><h3>Registrar revisión</h3><form method="post" action="<?= $escape($listUrl.($changeId?'&change='.$changeId:'')) ?>" data-nwm-changes-review>
<input type="hidden" name="task" value="inventoryChangesReview"><input type="hidden" name="id" value="<?= (int)$site['id'] ?>"><input type="hidden" name="filter" value="<?= $filter ?>"><input type="hidden" name="page" value="<?= (int)$listing['page'] ?>"><input type="hidden" name="change" value="<?= $changeId ?>"><input type="hidden" name="revision" value="<?= $escape(InventoryChanges::revision($reviewRows)) ?>">
<input type="hidden" name="list" value="<?= $escape($listContext) ?>">
<?php foreach($reviewRows as $row): ?><input type="hidden" name="changes[]" value="<?= (int)$row['id'] ?>"><?php endforeach; ?>
<p><label><input type="checkbox" name="confirmed" value="1" required> He revisado <?= count($pending) ?> cambios pendientes <?= $changeId?'de este detalle':'mostrados en esta página' ?>.</label></p>
<?= HTMLHelper::_('form.token') ?><button class="btn btn-primary"><?= $changeId?'Marcar revisado':'Marcar esta página revisada' ?></button></form></section>
<?php endif; ?>
<p><a href="<?= $escape($changeId?$listUrl:$siteLink('tools')) ?>">← Volver a <?= $changeId?'cambios detectados':'herramientas del sitio' ?></a></p>
