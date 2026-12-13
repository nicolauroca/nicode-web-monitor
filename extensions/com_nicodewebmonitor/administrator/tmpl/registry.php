<?php
/** @license GPL-2.0-or-later — one page and one site context at a time. */
defined('_JEXEC') or die;
use Joomla\CMS\HTML\HTMLHelper;
require __DIR__.'/ui.php';
$releaseCatalog=isset($this)&&isset($this->app)?(new \Nicode\Component\NicodeWebMonitor\Administrator\Service\ReleaseCatalog(\Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class)))->read():\Nicode\Component\NicodeWebMonitor\Administrator\Service\ReleaseCatalog::seed();
foreach($sites as &$row)$row['health']=\Nicode\Component\NicodeWebMonitor\Administrator\Service\SiteHealth::assess($row,$releaseCatalog);unset($row);
$priorityFilters=['all'=>'Todas las prioridades','critical'=>'Prioritarias','review'=>'Para revisar','updates'=>'Extensiones pendientes','php'=>'PHP requiere revisión','joomla'=>'Joomla requiere revisión','security'=>'Señales de configuración','storage'=>'Espacio escaso','unknown'=>'Datos insuficientes'];
$priorityFilter=isset($priorityFilters[$priorityFilter??'all'])?($priorityFilter??'all'):'all';
$canReferences=$user->authorise('nwm.monitor','com_nicodewebmonitor');
$uiVersion='1.1.1-dev.16';
$canCreate=$user->authorise('core.create','com_nicodewebmonitor');
$canAdmin=$user->authorise('core.admin','com_nicodewebmonitor');
$canDelete=$user->authorise('core.delete','com_nicodewebmonitor');
$canBackup=$canBackup??false;$canUpdate=$canUpdate??false;$canCoreUpdate=$canCoreUpdate??false;
$canMaintain=$canBackup||$canUpdate||$canCoreUpdate;
$monitoring=$monitoring??['state'=>'pending','last'=>null,'next'=>null,'tasks'=>0];
$rootUrl='index.php?option=com_nicodewebmonitor';
$pageUrl=static fn($screen)=>$rootUrl.'&screen='.rawurlencode($screen);
$siteUrl=static fn($id,$section='overview',$category='')=>$rootUrl.'&site='.(int)$id.'&section='.rawurlencode($section).($category!==''?'&category='.rawurlencode($category):'');
$selectedSiteId=$selectedSiteId??($inspectedId??0);
$viewPage=$viewPage??'sites';$viewSection=$viewSection??(isset($inspection)?'inventory':'overview');$viewCategory=$viewCategory??'';
$pageLabels=['sites'=>'Sitios','add'=>'Añadir sitio','monitoring'=>'Comprobaciones','maintenance'=>'Mantenimiento'];
$siteLabels=['overview'=>'Resumen','health'=>'Diagnóstico','inventory'=>'Inventario','history'=>'Historial','connection'=>'Conexión'];
if($canMaintain)$siteLabels['maintenance']='Mantenimiento';
$selectedSite=null;
foreach($sites as $row)if((int)$row['id']===(int)$selectedSiteId){$selectedSite=$row;break;}
$hasConnector=false;
$base=(isset($this)&&isset($this->app)?\Joomla\CMS\Uri\Uri::root().'administrator/':'').'components/com_nicodewebmonitor/tmpl/';
if(isset($this)&&isset($this->app)){
    $document=$this->app->getDocument();
    $adminToolbar=['title'=>'Nicode Web Monitor — Central','links'=>[]];
    $activePage=$selectedSiteId?'sites':$viewPage;
    foreach(['sites'=>['Sitios','icon-globe'],'monitoring'=>['Comprobaciones','icon-clock']]+($canMaintain?['maintenance'=>['Mantenimiento','icon-tools']]:[]) as $key=>[$label,$toolbarIcon]){
        $adminToolbar['links'][]=['name'=>'nwm-'.$key,'label'=>$label,'url'=>$pageUrl($key),'icon'=>$toolbarIcon,'active'=>$activePage===$key];
    }
    if($canCreate)$adminToolbar['links'][]=['name'=>'nwm-add','label'=>'Añadir sitio','url'=>$pageUrl('add'),'icon'=>'icon-plus','active'=>$activePage==='add'];
    if($canAdmin)$adminToolbar['links'][]=['name'=>'nwm-options','label'=>'Opciones','url'=>'index.php?option=com_config&view=component&component=com_nicodewebmonitor','icon'=>'icon-cog'];
    require __DIR__.'/brand/admin-toolbar.php';
    $assets=$this->app->getDocument()->getWebAssetManager();
    $assets->registerAndUseStyle('nwm.central.brand',$base.'brand/brand.css',['version'=>$uiVersion]);
    $assets->registerAndUseStyle('nwm.central',$base.'central.css',['version'=>$uiVersion]);
    $assets->registerAndUseStyle('nwm.updates',$base.'updates.css',['version'=>$uiVersion],[],['nwm.central']);
    $assets->registerAndUseStyle('nwm.central.shell',$base.'brand/admin-shell.css',['version'=>$uiVersion],[],['nwm.central']);
    $assets->registerAndUseScript('nwm.central',$base.'central.js',['version'=>$uiVersion],['defer'=>true]);
    $assets->registerAndUseScript('nicode.admin.navigation',$base.'brand/admin-navigation.js',['version'=>$uiVersion],['defer'=>true]);
    if($canBackup)$assets->registerAndUseScript('nwm.backup.runner',$base.'backup-runner.js',['version'=>$uiVersion],['defer'=>true]);
    $hasConnector=\Joomla\CMS\Component\ComponentHelper::isInstalled('com_nicodeconnector')&&$user->authorise('core.manage','com_nicodeconnector');
}
?>
<div class="nicode-admin nwm-central" data-nwm-page="<?= $selectedSiteId?'site':$escape($viewPage) ?>">
<?php
$adminBar=['product'=>'Nicode Web Monitor','section'=>'Central','version'=>$uiVersion,'status'=>'Desarrollo','statusDetail'=>'En desarrollo, no definitiva',
    'productIcon'=>$base.'brand/web-monitor.svg','studioSymbol'=>$base.'brand/isotipo-dark.svg',
    'links'=>[['label'=>'Documentación','url'=>'https://github.com/nicolauroca/nicode-web-monitor/blob/main/docs/README.md','external'=>true]]];
if($hasConnector)$adminBar['links'][]=['label'=>'Conector','url'=>'index.php?option=com_nicodeconnector'];
require __DIR__.'/brand/admin-bar.php'; ?>
<div class="nicode-admin-body">
<?php if($selectedSiteId): ?>
    <?php if(!$selectedSite||!isset($siteLabels[$viewSection])): ?><section class="nwm-panel nwm-detail-panel"><h2>Sitio o sección no disponible</h2><p>El registro puede haberse eliminado o la dirección no corresponde a una sección disponible.</p><a class="nwm-button nwm-button--primary" href="<?= $escape($pageUrl('sites')) ?>">Volver a sitios</a></section>
    <?php else: require __DIR__.'/site.php'; endif; ?>
<?php elseif($viewPage==='sites'): require __DIR__.'/sites.php'; ?>
<?php elseif($viewPage==='add'&&$canCreate): ?><nav class="nwm-breadcrumb" aria-label="Ruta de navegación"><a href="<?= $escape($pageUrl('sites')) ?>">Sitios</a><span aria-hidden="true">/</span><span aria-current="page">Añadir sitio</span></nav><?php require __DIR__.'/onboarding.php'; ?>
<?php elseif($viewPage==='monitoring'): ?><nav class="nwm-breadcrumb" aria-label="Ruta de navegación"><a href="<?= $escape($pageUrl('sites')) ?>">Sitios</a><span aria-hidden="true">/</span><span aria-current="page">Comprobaciones</span></nav><?php require __DIR__.'/monitoring.php'; ?>
<?php elseif($viewPage==='maintenance'&&$canMaintain): ?><nav class="nwm-breadcrumb" aria-label="Ruta de navegación"><a href="<?= $escape($pageUrl('sites')) ?>">Sitios</a><span aria-hidden="true">/</span><span aria-current="page">Mantenimiento</span></nav><section class="nwm-panel nwm-detail-panel"><h2>Mantenimiento por sitio</h2><p>Elige el Joomla en el que quieres preparar una copia o revisar una actualización. Las confirmaciones y credenciales son independientes del inventario.</p><div class="nwm-section-links"><?php foreach($sites as $row): ?><a href="<?= $escape($siteUrl($row['id'],'maintenance')) ?>"><strong><?= $escape($row['label']) ?></strong><span><?= $escape($row['base_url']) ?></span><?= $icon('arrow') ?></a><?php endforeach; ?></div><?php if(!$sites): ?><p>Primero necesitas registrar un sitio.</p><?php endif; ?></section>
<?php else: ?><section class="nwm-panel nwm-detail-panel"><h2>Sección no disponible</h2><a href="<?= $escape($pageUrl('sites')) ?>">Volver a sitios</a></section><?php endif; ?>
<footer class="nwm-central-footer"><p>Inventario reciente: observación de las últimas 24 horas. Fechas en UTC. El inventario no acredita disponibilidad pública.</p></footer>
</div>
</div>
