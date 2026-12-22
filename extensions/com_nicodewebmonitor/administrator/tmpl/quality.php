<?php
defined('_JEXEC') or die;
use Joomla\CMS\HTML\HTMLHelper;
use Nicode\Component\NicodeWebMonitor\Administrator\Service\QualityContract as QC;
use Nicode\Component\NicodeWebMonitor\Administrator\Service\QualityView as QV;
use Nicode\Component\NicodeWebMonitor\Administrator\Service\SiteAccess;
$qGet=$this->input->get;$qRoot=$qualityUrl();$qStage=$qualityStage;$qSite=(int)$selectedSiteId;
$qTitles=['overview'=>'Calidad web','runner'=>'Ejecutor de calidad','providers'=>'Proveedores','provider'=>'Configurar proveedor','plan'=>'Preparar análisis','review'=>'Revisar selección','queue'=>'Pruebas y resultados','job'=>'Detalle de prueba','pages'=>'Páginas públicas','page'=>'Editar página','history'=>'Historial de calidad','report'=>'Informe','category'=>'Categoría','audit'=>'Comprobación','schedule'=>'Programación y alertas','import'=>'Importar Lighthouse'];
$qParent=match($qStage){'provider'=>'providers','page'=>'pages','review'=>'plan','job'=>'queue','category'=>'report','audit'=>'category',default=>'overview'};
$qParentArgs=in_array($qStage,['category','audit'],true)?['report'=>$qGet->getInt('report')]:[];
if($qStage==='audit')$qParentArgs['category']=$qGet->getCmd('category', '');
$qRootUser=$user->authorise('core.admin');$qCanEdit=$user->authorise('core.admin','com_nicodewebmonitor');
$qForm=static function(string $task,array $hidden=[])use($escape):void{echo '<input type="hidden" name="task" value="'.$escape($task).'">';foreach($hidden as $key=>$v)echo '<input type="hidden" name="'.$escape($key).'" value="'.$escape($v).'">';echo HTMLHelper::_('form.token');};
$qConfirm=static function(string $label='Confirmo esta acción')use($escape):void{echo '<label class="nwm-q-confirm"><input type="checkbox" name="confirmed" value="1" required> '.$escape($label).'</label>';};
$qDate=static fn($s)=>$s?gmdate('d/m/Y H:i',is_numeric($s)?(int)$s:(strtotime($s)?:0)).' UTC':'Sin datos';
$qKinds=['lab'=>'Laboratorio','field'=>'Usuarios reales · p75','field_history'=>'Historial de usuarios reales · p75'];
$qStatuses=['complete'=>'Completo','partial'=>'Parcial','no_data'=>'Sin muestra suficiente'];
?>
<section class="nwm-quality" aria-labelledby="nwm-quality-heading">
<?php if($qStage!=='overview'): ?><nav class="nwm-breadcrumb" aria-label="Ruta de calidad web"><a href="<?= $escape($qRoot) ?>">Calidad web</a><?php if($qParent!=='overview'): ?><span aria-hidden="true">/</span><a href="<?= $escape($qualityUrl($qParent,$qParentArgs)) ?>"><?= $escape($qTitles[$qParent]) ?></a><?php endif; ?><span aria-hidden="true">/</span><span aria-current="page"><?= $escape($qTitles[$qStage]??'Sección no disponible') ?></span></nav><?php endif; ?>
<div class="nwm-q-heading"><div><p class="nwm-section-label"><?= $qSite?'Análisis del sitio':'Cartera de sitios' ?></p><h2 id="nwm-quality-heading"><?= $escape($qTitles[$qStage]??'Sección no disponible') ?></h2></div><?php if($qStage==='overview'&&$qRootUser): ?><a class="nwm-button" href="<?= $escape($qualityUrl('providers')) ?>">Configurar proveedores</a><?php endif; ?></div>
<?php
try {
    if(($qualityError??'')!=='')throw new \RuntimeException($qualityError);
    if(!isset($qTitles[$qStage]))throw new \RuntimeException('quality_section_missing',404);
    if(in_array($qStage,['pages','page','history','report','category','audit','schedule','import'],true)&&!$qSite)throw new \RuntimeException('quality_choose_site');
    if($qStage==='runner'): require __DIR__.'/quality-runner.php';
    elseif(in_array($qStage,['providers','provider'],true)): require __DIR__.'/quality-provider.php';
    elseif(in_array($qStage,['plan','review','schedule'],true)): require __DIR__.'/quality-plan.php';
    elseif(in_array($qStage,['report','category','audit','history'],true)): require __DIR__.'/quality-report.php';
    elseif(in_array($qStage,['queue','job'],true)): require __DIR__.'/quality-queue.php';
    elseif(in_array($qStage,['pages','page','import'],true)): require __DIR__.'/quality-pages.php';
    elseif($qSite):
        $latestQuality=$quality->history($qSite);$qPolicy=$quality->policy($qSite);$qJobs=$quality->jobs($qSite);$qPending=count(array_filter($qJobs,static fn($j)=>!in_array($j['state'],['complete','cancelled','failed'],true)));
        $qInventory=$registry->latest($qSite);$qCaps=$qInventory['inventory']['capabilities']??[];
?>
<?php $runner=\Nicode\Component\NicodeWebMonitor\Administrator\Service\QualityRunner::status($this->db);if(!$runner['recent']): ?><div class="alert alert-info">El ejecutor de calidad no ha comunicado actividad reciente. Las pruebas permanecen en cola hasta que se ejecute.<?php if($qRootUser): ?> <a href="<?= $escape($qualityUrl('runner')) ?>">Preparar o revisar el ejecutor →</a><?php endif; ?></div><?php endif; ?>
<p class="nwm-q-lead">Rendimiento, accesibilidad, buenas prácticas y SEO de tus páginas públicas. Elige un análisis o entra en sus resultados.</p>
<div class="nwm-q-stats"><div><span>Informes guardados</span><strong><?= $latestQuality['total'] ?></strong></div><div><span>Pruebas pendientes</span><strong><?= $qPending ?></strong></div><div><span>Programación</span><strong><?= $qPolicy['enabled']?'Activa':($qPolicy['state']==='paused'?'Pausada':'Manual') ?></strong></div></div>
<?php if(!array_filter(array_intersect_key($qCaps,array_flip(array_values(QC::CONSENTS))))): ?><div class="alert alert-info">Primero permite los tipos de análisis en <strong>Conector → Calidad web</strong> y actualiza el inventario de este sitio.</div><?php endif; ?>
<div class="nwm-section-links"><?php foreach(['plan'=>['Solicitar análisis','Seleccionar páginas, proveedores y dispositivos; revisar antes de enviar.'],'history'=>['Ver informes','Resultados, categorías, recomendaciones y evolución.'],'queue'=>['Pruebas y resultados','Seguimiento, cancelación y solicitudes pendientes de confirmar.'],'pages'=>['Páginas públicas','Portada y hasta veinte rutas públicas sin parámetros ni sesión.'],'schedule'=>['Programación y alertas','Frecuencia, horario local y umbrales de aviso.'],'import'=>['Importar Lighthouse','Incorporar un JSON generado por Lighthouse, Chrome o CI.']] as $stage=>[$label,$detail]): ?><a href="<?= $escape($qualityUrl($stage)) ?>"><strong><?= $escape($label) ?></strong><span><?= $escape($detail) ?></span><?= $icon('arrow') ?></a><?php endforeach; ?></div>
<?php else:
    $qSearch=mb_substr($qGet->getString('q',''),0,120);$qFleet=array_values(array_filter($sites,static fn($s)=>$qSearch===''||mb_stripos($s['label'].' '.$s['base_url'],$qSearch)!==false));$qPage=max(1,min(max(1,(int)ceil(count($qFleet)/25)),$qGet->getInt('qpage',1)));$qFleetPage=array_slice($qFleet,($qPage-1)*25,25);
?>
<p class="nwm-q-lead">Entra en un sitio para analizar sus páginas y consultar sus informes. También puedes preparar una selección de hasta veinte sitios.</p>
<div class="nwm-q-actions"><?php if($qRootUser): ?><a class="nwm-button" href="<?= $escape($qualityUrl('runner')) ?>">Ejecutor de calidad</a><?php endif; ?><a class="nwm-button nwm-button--primary" href="<?= $escape($qualityUrl('plan')) ?>">Preparar análisis de varios sitios</a><a class="nwm-button" href="<?= $escape($qualityUrl('queue')) ?>">Pruebas en curso</a></div>
<form class="nwm-q-filter" method="get"><input type="hidden" name="option" value="com_nicodewebmonitor"><input type="hidden" name="screen" value="quality"><label>Buscar sitio <input type="search" name="q" value="<?= $escape($qSearch) ?>"></label><button class="nwm-button">Buscar</button></form>
<div class="nwm-q-table" tabindex="0" role="region" aria-label="Datos de calidad web"><table><caption><?= count($qFleet) ?> sitios disponibles · última observación, no una evaluación continua</caption><thead><tr><th>Sitio</th><th>Último informe</th><th>Fuente y dispositivo</th><th>Rendimiento</th><th>Acceso</th></tr></thead><tbody><?php foreach($qFleetPage as $qRow): $h=$quality->history((int)$qRow['id']);$r=$h['items'][0]??null;$siteQuality=$siteUrl($qRow['id'],'quality'); ?><tr><td><strong><?= $escape($qRow['label']) ?></strong><small><?= $escape($qRow['base_url']) ?></small></td><td><?= $r?$escape($qDate($r['observed_at'])):'Sin informes' ?></td><td><?= $r?$escape(QC::PROVIDERS[$r['provider']].' · '.($r['device']==='mobile'?'Móvil':'Escritorio')):'—' ?></td><td><?= $r&&$r['scores']['performance']!==null?$escape($r['scores']['performance'].' / 100'):'Sin puntuación de laboratorio' ?></td><td><a class="nwm-button" href="<?= $escape($siteQuality) ?>">Entrar<span class="visually-hidden"> en <?= $escape($qRow['label']) ?></span></a></td></tr><?php endforeach; ?></tbody></table></div>
<?php if(!$qFleet): ?><p class="nwm-q-empty">No hay sitios para esta búsqueda o tus permisos actuales.</p><?php endif; ?>
<nav class="nwm-q-pager" aria-label="Páginas de sitios"><?php if($qPage>1): ?><a href="<?= $escape($qualityUrl('overview',['q'=>$qSearch,'qpage'=>$qPage-1])) ?>">← Anterior</a><?php endif; ?><span>Página <?= $qPage ?> de <?= max(1,(int)ceil(count($qFleet)/25)) ?></span><?php if($qPage*25<count($qFleet)): ?><a href="<?= $escape($qualityUrl('overview',['q'=>$qSearch,'qpage'=>$qPage+1])) ?>">Siguiente →</a><?php endif; ?></nav>
<?php endif;
}catch(\Throwable $e){if((int)$e->getCode()===403)throw $e;?><div class="alert alert-warning"><?= $escape(QV::message($e->getMessage())) ?></div><?php }
?>
<?php if($qStage!=='overview'): ?><p class="nwm-back-row"><a href="<?= $escape($qualityUrl($qParent,$qParentArgs)) ?>">← Volver a <?= $escape(mb_strtolower($qTitles[$qParent])) ?></a></p><?php endif; ?>
</section>
