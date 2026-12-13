<?php
/** @license GPL-2.0-or-later — catalog → offer → reviewed operation, one task per page. */
defined('_JEXEC') or die;
use Joomla\CMS\HTML\HTMLHelper;
use Nicode\Component\NicodeWebMonitor\Administrator\Service\UpdateCatalog;
$updateSearch = $updateSearch ?? ''; $updatePage = max(1,$updatePage ?? 1);
$updateBase = $maintenanceUrl('extensions');
$updateRoot = $updateBase.'&q='.rawurlencode($updateSearch).'&upage='.$updatePage;
$updateCatalog = UpdateCatalog::read($updateObservation ?? ['ok'=>false]);
$viewOperation = $viewOperation ?? ''; $viewOffer = $viewOffer ?? 0; $viewUpdateStage = $viewUpdateStage ?? '';
$prepared = (($availablePreparations['site_id'] ?? null) === ($selectedSite['site_id'] ?? null)) ? $availablePreparations : [];
if (!$canDispatch) { $prepared = []; }
$preparedItems = $prepared['items'] ?? [];
$preparedItems = array_values(array_filter($preparedItems, static fn($item) => ($item['review']['expires_at'] ?? 0) >= time()));
$operationLabels = array_replace($operationLabels, ['ready'=>'Pendiente de revisión','prepared'=>'Revisión recibida; pendiente de confirmar']);
$updateTypeLabels = ['plugin'=>'Plugin','module'=>'Módulo','component'=>'Componente','template'=>'Plantilla','library'=>'Librería','package'=>'Paquete','file'=>'Joomla'];
$offerLabels = ['detected'=>'Detectada en caché','unknown'=>'Versiones sin confirmar','ambiguous'=>'Ofertas distintas; revisar en el sitio'];
$discoverForm = static function(int $offer = 0) use ($escape, $updateRoot, $selectedSite): void { ?>
<form method="post" action="<?= $escape($updateRoot) ?>">
<input type="hidden" name="task" value="updateDiscover"><input type="hidden" name="id" value="<?= (int)$selectedSite['id'] ?>"><input type="hidden" name="offer" value="<?= $offer ?>">
<?= HTMLHelper::_('form.token') ?><button class="btn btn-outline-primary">Consultar preparaciones del Conector</button>
</form>
<?php };
$candidateList = static function(array $items) use ($escape, $updateRoot, $selectedSite, $updateTypeLabels): void { ?>
<div class="nwm-section-links">
<?php foreach ($items as $item): ?>
<form class="nwm-update-candidate" method="post" action="<?= $escape($updateRoot) ?>">
<input type="hidden" name="task" value="updateSelect"><input type="hidden" name="id" value="<?= (int)$selectedSite['id'] ?>"><input type="hidden" name="operation" value="<?= $escape($item['operation']) ?>">
<h4><?= $escape($item['review']['identity']['element']) ?></h4>
<p><?= $escape($updateTypeLabels[$item['review']['identity']['type']] ?? 'Extensión') ?> · <?= $escape($item['plan']['from']) ?> → <?= $escape($item['plan']['to']) ?></p>
<p class="nwm-muted">Preparación local hasta <?= $escape(gmdate('Y-m-d H:i:s', $item['review']['expires_at'])) ?> UTC. Pendiente de comprobación completa.</p>
<?= HTMLHelper::_('form.token') ?><button class="btn btn-primary">Revisar esta preparación</button>
</form>
<?php endforeach; ?></div>
<?php };
?>
<?php if ($canUpdate): ?>
<section class="nwm-update-workflow" aria-label="Actualizaciones de extensiones">
<?php if ($viewOperation !== ''): ?>
<?php if (count($updateOperations) !== 1): ?><h3>Operación no disponible</h3><p>No se encuentra esta operación para el sitio seleccionado.</p>
<?php else: $op = $updateOperations[0]; require __DIR__.'/update-operation.php'; endif; ?>
<p><a href="<?= $escape($updateRoot) ?>">← Volver a actualizaciones del sitio</a></p>
<?php elseif ($viewUpdateStage === 'access'): ?>
<h3>Autorizar actualizaciones de extensiones</h3>
<p>El acceso es independiente del inventario y se configura en el Conector del sitio.</p>
<p>En el Conector del sitio abre Avanzado → Actualizar extensiones y autoriza el acceso. Después acepta la solicitud en <a href="<?= $escape($siteLink('connection')) ?>">Conexión de este sitio</a>. Cada instalación tendrá su revisión y confirmación.</p>
<p><a href="<?= $escape($updateRoot) ?>">← Volver a actualizaciones del sitio</a></p>
<?php elseif ($viewUpdateStage === 'history'): ?>
<h3>Operaciones de actualización de este sitio</h3><p>Últimas 100 operaciones registradas. Entra en una para ver su revisión, resultado e historial.</p>
<div class="nwm-section-links"><?php foreach (array_slice($updateOperations,($updatePage-1)*25,25) as $op): ?><a href="<?= $escape($updateBase.'&operation='.rawurlencode($op['operation'])) ?>"><strong><?= $escape($op['review']['identity']['element'] ?? 'Actualización de extensión') ?></strong><span><?= $escape($operationLabels[$op['status']] ?? ($op['status'] === 'prepared' ? 'Revisión recibida' : $op['status'])) ?> · <?= $escape(gmdate('Y-m-d H:i:s', (int)$op['updated_at'])) ?> UTC</span></a><?php endforeach; ?></div>
<?php if ($updatePage>1): ?><a href="<?= $escape($updateBase.'&stage=history&upage='.($updatePage-1)) ?>">← Página anterior</a><?php endif; ?>
<?php if (count($updateOperations)>$updatePage*25): ?><a href="<?= $escape($updateBase.'&stage=history&upage='.($updatePage+1)) ?>">Página siguiente →</a><?php endif; ?>
<p><a href="<?= $escape($updateBase) ?>">← Volver a actualizaciones del sitio</a></p>
<?php elseif ($viewUpdateStage !== '' && $viewUpdateStage !== 'prepared'): ?>
<h3>Sección no disponible</h3><a href="<?= $escape($updateRoot) ?>">Volver a actualizaciones</a>
<?php elseif ($viewUpdateStage === 'prepared'): ?>
<h3>Preparaciones disponibles en el Conector</h3>
<p>Selecciona un paquete para comprobar su integridad, versión instalada y permiso local. Consultar o revisar no instala.</p>
<?php if ($canDispatch && $maintenanceCredentialStored): $discoverForm(); else: ?><p>Primero hay que autorizar esta capacidad en el sitio.</p><?php endif; ?>
<?php if ($prepared): ?><p>Consulta: <?= $escape(gmdate('Y-m-d H:i:s', (int)$prepared['read_at'])) ?> UTC. Lista temporal de cinco minutos.</p><?php $candidateList($preparedItems); ?>
<?php if (!$preparedItems): ?><p>No hay preparaciones vigentes disponibles. Un operador debe preparar y verificar el paquete en el sitio antes de revisarlo aquí.</p><?php endif; ?>
<?php if ($prepared['truncated'] ?? false): ?><p class="nwm-action-warning">Lista parcial: se han alcanzado los límites de consulta de preparaciones.</p><?php endif; ?>
<?php else: ?><p>Consulta el Conector para obtener las preparaciones vigentes.</p><?php endif; ?>
<p><a href="<?= $escape($updateRoot) ?>">← Volver a actualizaciones del sitio</a></p>
<?php else: ?>
<?php if ($updateCatalog['state'] === 'denied'): ?><div class="nwm-action-warning" role="status">El sitio no comparte las actualizaciones detectadas. Un administrador puede permitir esta consulta desde Conector → Permisos de consulta.</div>
<?php elseif ($updateCatalog['state'] === 'unavailable'): ?><div class="nwm-action-warning" role="status">No hay datos de actualizaciones disponibles. Consulta el inventario del sitio y revisa sus permisos.</div>
<?php elseif ($updateCatalog['state'] === 'stale'): ?><div class="nwm-action-warning" role="status">La observación o la consulta de proveedores no es reciente. Revisa las actualizaciones en el Joomla del sitio y vuelve a recoger su inventario.</div><?php endif; ?>
<?php if ($updateCatalog['observed_at']): ?><p class="nwm-muted">Inventario: <?= $escape($updateCatalog['observed_at']) ?> · Proveedor más antiguo: <?= $escape($updateCatalog['sources_at'] ?? 'Sin fecha confirmada') ?>. Fechas UTC.</p><?php endif; ?>
<?php if ($updateCatalog['truncated']): ?><p class="nwm-action-warning">El sitio ha compartido una lista parcial; puede haber más actualizaciones.</p><?php endif; ?>
<?php if ($viewOffer > 0):
    $offers = array_values(array_filter($updateCatalog['items'], static fn($item) => $item['id'] === $viewOffer));
    $offer = count($offers) === 1 ? $offers[0] : null;
?>
<?php if (!$offer): ?><h3>Oferta no disponible</h3><p>La observación del sitio puede haber cambiado. Vuelve al listado para revisar las ofertas actuales.</p>
<?php else: ?>
<h3><?= $escape($offer['name']) ?></h3>
<div class="nwm-update-versions"><span>Instalada <strong><?= $escape($offer['from'] ?? 'Sin confirmar') ?></strong></span><span aria-hidden="true">→</span><span>Ofrecida <strong><?= $escape($offer['to'] ?? 'Sin confirmar') ?></strong></span></div>
<p><?= $escape($offerLabels[$offer['state']]) ?>. Esta información procede de la caché del sitio.</p>
<?php if ($offer['core']): ?><p>Esta oferta corresponde al propio Joomla y utiliza un procedimiento separado.</p><?php if ($canCoreUpdate): ?><a class="btn btn-outline-primary" href="<?= $escape($maintenanceUrl('joomla')) ?>">Abrir mantenimiento de Joomla</a><?php else: ?><p>Tu cuenta necesita permiso de mantenimiento de Joomla para abrir esa herramienta.</p><?php endif; ?>
<?php elseif (!$canDispatch): ?><p>Este Joomla se mantiene desde sus herramientas nativas.</p>
<?php else: ?>
<p>Consulta el proveedor registrado en el sitio. Preparar descarga y verifica el paquete; la instalación se confirma después.</p>
<form method="post"><input type="hidden" name="task" value="updateOffers"><input type="hidden" name="id" value="<?= (int)$selectedSite['id'] ?>"><input type="hidden" name="extension_id" value="<?= (int)$viewOffer ?>"><?= HTMLHelper::_('form.token') ?><button class="btn btn-primary">Consultar proveedor del sitio</button></form>
<?php if(($guidedOfferState['site_id']??null)===$selectedSite['site_id']&&($guidedOfferState['extension_id']??null)===$viewOffer): foreach($guidedOfferState['items'] as $liveOffer): ?>
<article class="nwm-update-candidate"><h4><?= $escape($liveOffer['from']) ?> → <?= $escape($liveOffer['to']) ?></h4><p>Integridad del proveedor: <?= $escape($liveOffer['hash_algorithm']?:'No publicada; preparación automática bloqueada') ?>.</p>
<?php if($liveOffer['hash_algorithm']): ?><form method="post"><input type="hidden" name="task" value="updatePrepare"><input type="hidden" name="id" value="<?= (int)$selectedSite['id'] ?>"><input type="hidden" name="extension_id" value="<?= (int)$viewOffer ?>"><input type="hidden" name="from" value="<?= $escape($liveOffer['from']) ?>"><input type="hidden" name="to" value="<?= $escape($liveOffer['to']) ?>"><label><input type="checkbox" name="confirmed" value="1" required> Preparar esta versión con la ventana local y recuperación verificadas.</label><?= HTMLHelper::_('form.token') ?><button class="btn btn-primary">Preparar y revisar paquete</button></form><?php endif; ?></article>
<?php endforeach; endif; ?>
<?php if ($maintenanceCredentialStored): $discoverForm($viewOffer); endif; ?>
<?php $matches = array_values(array_filter($preparedItems, static fn($item) => UpdateCatalog::matches($offer, $item))); $candidateList($matches); ?>
<?php if ($prepared && !$matches): ?><p>No se ha encontrado una preparación coincidente en la última consulta.</p><?php endif; ?>
<?php endif; ?>
<?php endif; ?>
<p><a href="<?= $escape($updateRoot) ?>">← Volver a actualizaciones detectadas</a></p>
<?php else: ?>
<h3>Actualizaciones detectadas</h3><p>Elige una oferta para revisar sus versiones y el siguiente paso.</p>
<?= $maintenanceHelp('Qué acredita esta lista','Muestra las ofertas compartidas en la última observación. No actualiza proveedores ni comprueba licencias o compatibilidad. Un paquete preparado necesita su propia revisión y una confirmación posterior para instalar.') ?>
<form class="nwm-update-search" method="get" action="index.php"><input type="hidden" name="option" value="com_nicodewebmonitor"><input type="hidden" name="site" value="<?= (int)$selectedSite['id'] ?>"><input type="hidden" name="section" value="maintenance"><input type="hidden" name="tool" value="extensions"><label for="nwm-update-query">Buscar extensión, tipo o versión</label><input id="nwm-update-query" name="q" value="<?= $escape($updateSearch) ?>" maxlength="256"><button class="btn btn-outline-primary">Buscar</button><a href="<?= $escape($updateBase) ?>">Limpiar</a></form>
<?php $filteredOffers=array_values(array_filter($updateCatalog['items'],static fn($item)=>$updateSearch===''||stripos(implode(' ',[$item['name'],$item['type'],$item['element'],$item['from'],$item['to']]),$updateSearch)!==false)); $offerPages=max(1,(int)ceil(count($filteredOffers)/25)); $updatePage=min($updatePage,$offerPages); $offerStart=($updatePage-1)*25; ?>
<?php if ($filteredOffers): ?><p><?= $offerStart+1 ?>–<?= min($offerStart+25,count($filteredOffers)) ?> de <?= count($filteredOffers) ?> ofertas coincidentes.</p><div class="nwm-table-wrap"><table class="nwm-update-table"><caption>Ofertas guardadas; no acreditan compatibilidad ni autorización para instalar.</caption><thead><tr><th scope="col">Extensión</th><th scope="col">Instalada</th><th scope="col">Ofrecida</th><th scope="col">Estado</th><th scope="col">Acceso</th></tr></thead><tbody>
<?php foreach (array_slice($filteredOffers,$offerStart,25) as $offer): ?><tr><td><strong><?= $escape($offer['name']) ?></strong><br><span><?= $escape($updateTypeLabels[$offer['type']] ?? $offer['type']) ?></span></td><td><?= $escape($offer['from'] ?? 'Sin confirmar') ?></td><td><?= $escape($offer['to'] ?? 'Sin confirmar') ?></td><td><?= $escape($offerLabels[$offer['state']]) ?></td><td><a href="<?= $escape($updateBase.'&q='.rawurlencode($updateSearch).'&upage='.$updatePage.'&offer='.$offer['id']) ?>">Revisar oferta</a></td></tr><?php endforeach; ?>
</tbody></table></div><?php elseif ($updateSearch!==''): ?><p>No hay ofertas que coincidan con esta búsqueda.</p><?php elseif (in_array($updateCatalog['state'], ['observed','stale'], true)): ?><p>No se han identificado ofertas pendientes en los datos compartidos. Esto no acredita que el sitio esté al día.</p><?php endif; ?>
<nav aria-label="Páginas de ofertas"><?php if ($updatePage>1): ?><a href="<?= $escape($updateBase.'&q='.rawurlencode($updateSearch).'&upage='.($updatePage-1)) ?>">← Página anterior</a><?php endif; ?> <span>Página <?= $updatePage ?> de <?= $offerPages ?></span> <?php if ($updatePage<$offerPages): ?><a href="<?= $escape($updateBase.'&q='.rawurlencode($updateSearch).'&upage='.($updatePage+1)) ?>">Página siguiente →</a><?php endif; ?></nav>
<?php if ($canDispatch): ?><div class="nwm-update-next"><a class="btn btn-outline-primary" href="<?= $escape($updateRoot.'&stage=prepared') ?>">Ver paquetes preparados en el Conector</a><?php if ($user->authorise('core.admin','com_nicodewebmonitor')): ?><a href="<?= $escape($updateRoot.'&stage=access') ?>">Configurar autorización avanzada</a><?php endif; ?></div><?php endif; ?>
<?php if ($updateOperations): ?><p><a href="<?= $escape($updateBase.'&stage=history') ?>">Ver operaciones de actualización de este sitio →</a></p><?php endif; ?>
<?php endif; endif; ?>
</section>
<?php endif; ?>
