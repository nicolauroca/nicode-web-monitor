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
$uiVersion='1.2.0-dev.21';
$canCreate=$user->authorise('core.create','com_nicodewebmonitor');
$canAdmin=$user->authorise('core.admin','com_nicodewebmonitor');
$canDelete=$user->authorise('core.delete','com_nicodewebmonitor');
$canBackup=$canBackup??false;$canUpdate=$canUpdate??false;$canCoreUpdate=$canCoreUpdate??false;
$canMaintain=$canBackup||$canUpdate||$canCoreUpdate||$user->authorise('nwm.lifecycle','com_nicodewebmonitor');
$monitoring=$monitoring??['state'=>'pending','last'=>null,'next'=>null,'tasks'=>0];
$rootUrl='index.php?option=com_nicodewebmonitor';
$directoryContext=[];
if(isset($this)&&isset($this->input)){
    $rawContext=$selectedSiteId?json_decode(base64_decode($this->input->get->getString('list',''),true)?:'{}',true):$this->input->get->getArray();
    $directoryContext=\Nicode\Component\NicodeWebMonitor\Administrator\Service\Fleet::context(is_array($rawContext)?$rawContext:[]);
}
$directorySuffix=$directoryContext?'&'.http_build_query($directoryContext,'','&',PHP_QUERY_RFC3986):'';
$listContext=$directoryContext?base64_encode(json_encode($directoryContext)):'';
$pageUrl=static fn($screen)=>$rootUrl.'&screen='.rawurlencode($screen).($screen==='sites'?$directorySuffix:'');
$siteUrl=static fn($id,$section='overview',$category='')=>$rootUrl.'&site='.(int)$id.'&section='.rawurlencode($section).($category!==''?'&category='.rawurlencode($category):'').($listContext!==''?'&list='.rawurlencode($listContext):'');
$selectedSiteId=$selectedSiteId??($inspectedId??0);
$viewPage=$viewPage??'sites';$viewSection=$viewSection??(isset($inspection)?'inventory':'overview');$viewCategory=$viewCategory??'';
$pageLabels=['cloning'=>'Clonado privado','files'=>'Archivos por sitio','users'=>'Usuarios por sitio','api'=>'Integraciones API','adminaccess'=>'Acceso al administrador','adminactivity'=>'Actividad administrativa','security'=>'Seguridad','sites'=>'Sitios','add'=>'Añadir sitio','monitoring'=>'Comprobaciones','maintenance'=>'Mantenimiento','extensions'=>'Buscar extensiones','reports'=>'Informes'];
$siteLabels=['overview'=>'Resumen','health'=>'Diagnóstico','inventory'=>'Inventario','history'=>'Historial','connection'=>'Conexión'];
if($canAdmin)$siteLabels['organization']='Organización';
$siteLabels['reports']='Informes';$siteLabels['alerts']='Incidencias';
$siteLabels['advisories']='Avisos de seguridad';
$siteLabels['tools']='Más herramientas';
if(($user->authorise('nwm.clonesource','com_nicodewebmonitor')||$user->authorise('nwm.clonetarget','com_nicodewebmonitor'))&&(!$selectedSiteId||\Nicode\Component\NicodeWebMonitor\Administrator\Service\SiteAccess::allows($user,$selectedSiteId,'nwm.clonesource')||\Nicode\Component\NicodeWebMonitor\Administrator\Service\SiteAccess::allows($user,$selectedSiteId,'nwm.clonetarget')))$siteLabels['cloning']='Clonado privado';
if($user->authorise('nwm.files','com_nicodewebmonitor')&&(!$selectedSiteId||\Nicode\Component\NicodeWebMonitor\Administrator\Service\SiteAccess::allows($user,$selectedSiteId,'nwm.files')))$siteLabels['files']='Archivos';
if($user->authorise('nwm.users','com_nicodewebmonitor')&&(!$selectedSiteId||\Nicode\Component\NicodeWebMonitor\Administrator\Service\SiteAccess::allows($user,$selectedSiteId,'nwm.users')))$siteLabels['users']='Usuarios';
foreach(['adminaccess'=>['Acceso al administrador','nwm.access'],'adminactivity'=>['Actividad administrativa','nwm.adminactivity']] as $key=>[$title,$action])if($user->authorise($action,'com_nicodewebmonitor')&&(!$selectedSiteId||\Nicode\Component\NicodeWebMonitor\Administrator\Service\SiteAccess::allows($user,$selectedSiteId,$action)))$siteLabels[$key]=$title;
if($user->authorise('nwm.security','com_nicodewebmonitor')&&(!$selectedSiteId||\Nicode\Component\NicodeWebMonitor\Administrator\Service\SiteAccess::allows($user,$selectedSiteId,'nwm.security')))$siteLabels['security']='Seguridad';
if($user->authorise('nwm.quality','com_nicodewebmonitor')&&(!$selectedSiteId||\Nicode\Component\NicodeWebMonitor\Administrator\Service\SiteAccess::allows($user,$selectedSiteId,'nwm.quality')))$siteLabels['quality']='Calidad web';
if($user->authorise('nwm.integrity','com_nicodewebmonitor')&&(!$selectedSiteId||\Nicode\Component\NicodeWebMonitor\Administrator\Service\SiteAccess::allows($user,$selectedSiteId,'nwm.integrity')))$siteLabels['integrity']='Integridad del núcleo';
if($user->authorise('nwm.monitor','com_nicodewebmonitor'))$siteLabels['pagechecks']='Páginas clave';
if($user->authorise('nwm.monitor','com_nicodewebmonitor')&&(!$selectedSiteId||\Nicode\Component\NicodeWebMonitor\Administrator\Service\SiteAccess::allows($user,$selectedSiteId,'nwm.monitor')))$siteLabels['changes']='Cambios detectados';
if($user->authorise('nwm.lifecycle','com_nicodewebmonitor')||$canUpdate||$canCoreUpdate||($user->authorise('nwm.deploy','com_nicodewebmonitor')&&(!$selectedSiteId||\Nicode\Component\NicodeWebMonitor\Administrator\Service\SiteAccess::allows($user,$selectedSiteId,'nwm.deploy'))))$siteLabels['protection']='Protecciones de mantenimiento';
if($user->authorise('nwm.actions','com_nicodewebmonitor')&&(!$selectedSiteId||\Nicode\Component\NicodeWebMonitor\Administrator\Service\SiteAccess::allows($user,$selectedSiteId,'nwm.actions')))$siteLabels['actions']='Acciones';
if($user->authorise('nwm.monitor','com_nicodewebmonitor'))$siteLabels['availability']='Disponibilidad';
if($canMaintain)$siteLabels['maintenance']='Mantenimiento';
$selectedSite=null;
foreach($sites as $row)if((int)$row['id']===(int)$selectedSiteId){$selectedSite=$row;break;}
$hasConnector=false;
$base=(isset($this)&&isset($this->app)?\Joomla\CMS\Uri\Uri::root().'administrator/':'').'components/com_nicodewebmonitor/tmpl/';
if(isset($this)&&isset($this->app)){
    $document=$this->app->getDocument();
    $adminToolbar=['title'=>'Nicode Web Monitor — Central','links'=>[]];
    $activePage=$selectedSiteId?(in_array($viewSection,['cloning','files','users','quality','security','adminaccess','adminactivity'],true)?$viewSection:'sites'):($viewPage==='jobs'?'maintenance':($viewPage==='lifecycle'?'extensions':$viewPage));
    foreach(['sites'=>['Sitios','icon-globe'],'monitoring'=>['Comprobaciones','icon-clock']]+($canMaintain?['maintenance'=>['Mantenimiento','icon-tools']]:[]) as $key=>[$label,$toolbarIcon]){
        $adminToolbar['links'][]=['name'=>'nwm-'.$key,'label'=>$label,'url'=>$pageUrl($key),'icon'=>$toolbarIcon,'active'=>$activePage===$key];
    }
    foreach(['extensions'=>['Extensiones','icon-search'],'reports'=>['Informes','icon-file']] as $key=>[$label,$toolbarIcon])$adminToolbar['links'][]=['name'=>'nwm-'.$key,'label'=>$label,'url'=>$pageUrl($key),'icon'=>$toolbarIcon,'active'=>$activePage===$key];
    if($user->authorise('nwm.update','com_nicodewebmonitor'))$adminToolbar['links'][]=['name'=>'nwm-updates','label'=>'Actualizaciones','url'=>$pageUrl('updates'),'icon'=>'icon-refresh','active'=>in_array($viewPage,['updates','automatic'],true)];
    if($user->authorise('nwm.deploy','com_nicodewebmonitor'))$adminToolbar['links'][]=['name'=>'nwm-packages','label'=>'Paquetes','url'=>$pageUrl('packages'),'icon'=>'icon-box','active'=>$viewPage==='packages'];
    if($viewPage==='packages'&&$user->authorise('core.admin'))$adminToolbar['links'][]=['name'=>'nwm-package-add','label'=>'Añadir paquete','url'=>$pageUrl('packages').'&stage=upload','icon'=>'icon-plus','active'=>false];
    if($user->authorise('nwm.clonesource','com_nicodewebmonitor')||$user->authorise('nwm.clonetarget','com_nicodewebmonitor'))$adminToolbar['links'][]=['name'=>'nwm-cloning','label'=>'Clonado','url'=>$pageUrl('cloning'),'icon'=>'icon-copy','active'=>$viewPage==='cloning'];
    if($user->authorise('nwm.files','com_nicodewebmonitor'))$adminToolbar['links'][]=['name'=>'nwm-files','label'=>'Archivos','url'=>$pageUrl('files'),'icon'=>'icon-file','active'=>$viewPage==='files'];
    if($user->authorise('nwm.users','com_nicodewebmonitor'))$adminToolbar['links'][]=['name'=>'nwm-users','label'=>'Usuarios','url'=>$pageUrl('users'),'icon'=>'icon-users','active'=>$viewPage==='users'];
    if($user->authorise('nwm.quality','com_nicodewebmonitor'))$adminToolbar['links'][]=['name'=>'nwm-quality','label'=>'Calidad web','url'=>$pageUrl('quality'),'icon'=>'icon-chart','active'=>$viewPage==='quality'];
    if($user->authorise('nwm.security','com_nicodewebmonitor'))$adminToolbar['links'][]=['name'=>'nwm-security','label'=>'Seguridad','url'=>$pageUrl('security'),'icon'=>'icon-shield','active'=>$viewPage==='security'];
    foreach(['adminaccess'=>['Accesos','nwm.access','icon-key'],'adminactivity'=>['Actividad','nwm.adminactivity','icon-list']] as $key=>[$label,$action,$symbol])if($user->authorise($action,'com_nicodewebmonitor'))$adminToolbar['links'][]=['name'=>'nwm-'.$key,'label'=>$label,'url'=>$pageUrl($key),'icon'=>$symbol,'active'=>$viewPage===$key];
    if($user->authorise('core.admin'))$adminToolbar['links'][]=['name'=>'nwm-api','label'=>'API','url'=>$pageUrl('api'),'icon'=>'icon-code','active'=>$viewPage==='api'];
    if($canCreate)$adminToolbar['links'][]=['name'=>'nwm-add','label'=>'Añadir sitio','url'=>$pageUrl('add'),'icon'=>'icon-plus','active'=>$activePage==='add'];
    if($canAdmin)$adminToolbar['links'][]=['name'=>'nwm-options','label'=>'Opciones','url'=>'index.php?option=com_config&view=component&component=com_nicodewebmonitor','icon'=>'icon-cog'];
    require __DIR__.'/brand/admin-toolbar.php';
    $assets=$this->app->getDocument()->getWebAssetManager();
    $assets->registerAndUseStyle('nwm.central.brand',$base.'brand/brand.css',['version'=>$uiVersion]);
    $assets->registerAndUseStyle('nwm.central',$base.'central.css',['version'=>$uiVersion]);
    $assets->registerAndUseStyle('nwm.quality',$base.'quality.css',['version'=>$uiVersion],[],['nwm.central']);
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
<?php elseif($viewPage==='cloning'): require __DIR__.'/cloning.php'; ?>
<?php elseif($viewPage==='files'): require __DIR__.'/remote-files.php'; ?>
<?php elseif($viewPage==='users'): require __DIR__.'/remote-users.php'; ?>
<?php elseif($viewPage==='api'): require __DIR__.'/api.php'; ?>
<?php elseif(in_array($viewPage,['adminaccess','adminactivity'],true)): require __DIR__.'/admin-identity.php'; ?>
<?php elseif($viewPage==='security'): require __DIR__.'/security.php'; ?>
<?php elseif($viewPage==='quality'): require __DIR__.'/quality.php'; ?>
<?php elseif($viewPage==='jobs'): require __DIR__.'/jobs.php'; ?>
<?php elseif($viewPage==='extensions'): require __DIR__.'/fleet-extensions.php'; ?>
<?php elseif($viewPage==='lifecycle'&&$user->authorise('nwm.lifecycle','com_nicodewebmonitor')): require __DIR__.'/lifecycle.php'; ?>
<?php elseif($viewPage==='automatic'&&$user->authorise('nwm.autoupdate','com_nicodewebmonitor')): require __DIR__.'/automatic.php'; ?>
<?php elseif($viewPage==='updates'&&$user->authorise('nwm.update','com_nicodewebmonitor')): require __DIR__.'/update-campaigns.php'; ?>
<?php elseif($viewPage==='packages'&&$user->authorise('nwm.deploy','com_nicodewebmonitor')): require __DIR__.'/packages.php'; ?>
<?php elseif($viewPage==='reports'): require __DIR__.'/fleet-reports.php'; ?>
<?php elseif($viewPage==='distribution'&&$canAdmin): require __DIR__.'/release-channel.php'; ?>
<?php elseif($viewPage==='add'&&$canCreate): ?><nav class="nwm-breadcrumb" aria-label="Ruta de navegación"><a href="<?= $escape($pageUrl('sites')) ?>">Sitios</a><span aria-hidden="true">/</span><span aria-current="page">Añadir sitio</span></nav><?php require __DIR__.'/onboarding.php'; ?>
<?php elseif($viewPage==='monitoring'): ?><nav class="nwm-breadcrumb" aria-label="Ruta de navegación"><a href="<?= $escape($pageUrl('sites')) ?>">Sitios</a><span aria-hidden="true">/</span><span aria-current="page">Comprobaciones</span></nav><?php require __DIR__.'/monitoring.php'; ?>
<?php elseif($viewPage==='maintenance'&&$canMaintain): ?><nav class="nwm-breadcrumb" aria-label="Ruta de navegación"><a href="<?= $escape($pageUrl('sites')) ?>">Sitios</a><span aria-hidden="true">/</span><span aria-current="page">Mantenimiento</span></nav><section class="nwm-panel nwm-detail-panel"><h2>Mantenimiento por sitio</h2><p><a href="index.php?option=com_nicodewebmonitor&amp;screen=jobs">Trabajos y lotes programados →</a></p><p>Elige el Joomla en el que quieres preparar una copia o revisar una actualización. Las confirmaciones y credenciales son independientes del inventario.</p><div class="nwm-section-links"><?php foreach($sites as $row): ?><a href="<?= $escape($siteUrl($row['id'],'maintenance')) ?>"><strong><?= $escape($row['label']) ?></strong><span><?= $escape($row['base_url']) ?></span><?= $icon('arrow') ?></a><?php endforeach; ?></div><?php if(!$sites): ?><p>Primero necesitas registrar un sitio.</p><?php endif; ?></section>
<?php else: ?><section class="nwm-panel nwm-detail-panel"><h2>Sección no disponible</h2><a href="<?= $escape($pageUrl('sites')) ?>">Volver a sitios</a></section><?php endif; ?>
<footer class="nwm-central-footer"><p>Inventario reciente: observación de las últimas 24 horas. Fechas en UTC. El inventario no acredita disponibilidad pública.</p></footer>
</div>
</div>
