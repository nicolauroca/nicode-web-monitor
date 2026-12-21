<?php
/** @license GPL-2.0-or-later */
defined('_JEXEC') or die;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Component\ComponentHelper;

$escape=static fn($value)=>htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$connected=$state['state']==='connected';
$pending=$state['state']==='pending';
$disabled=($connected || $pending) && !$state['enabled'];
$canAdmin=$user->authorise('core.admin','com_nicodeconnector');
$hasCentral=ComponentHelper::isInstalled('com_nicodewebmonitor') && $user->authorise('core.manage','com_nicodewebmonitor');
$local=($state['connection_type']??'https')==='local';
$localUrl=rtrim(Uri::root(),'/');
$centralUrl=(string)$state['central'];
$centralHost=parse_url($centralUrl,PHP_URL_HOST) ?: $centralUrl;
$localHost=parse_url($localUrl,PHP_URL_HOST) ?: $localUrl;
$localLabel=$localHost.(parse_url($localUrl,PHP_URL_PATH)??'');
$centralLink=$local && $hasCentral ? 'index.php?option=com_nicodewebmonitor' : null;
if ($centralLink===null && parse_url($centralUrl,PHP_URL_SCHEME)==='https' && parse_url($centralUrl,PHP_URL_HOST)) {
    $centralLink=rtrim($centralUrl,'/').'/administrator/index.php?option=com_nicodewebmonitor';
}
$pairedAt=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',(string)$state['connected_at'],new \DateTimeZone('UTC'));
if ($pairedAt && $pairedAt->format('Y-m-d H:i:s')!==(string)$state['connected_at']) $pairedAt=false;
$visualState=$disabled ? 'disabled' : ($connected ? 'connected' : ($pending ? 'pending' : 'disconnected'));
$icons=[
    'link'=>'<path d="m10 13 4-4M8 16H6a4 4 0 0 1 0-8h3m6 0h3a4 4 0 0 1 0 8h-3"/>',
    'check'=>'<path d="m7 12 3 3 7-7"/><circle cx="12" cy="12" r="9"/>',
    'clock'=>'<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    'arrow'=>'<path d="M5 12h14m-6-6 6 6-6 6"/>',
    'server'=>'<rect x="3" y="3" width="18" height="7" rx="2"/><rect x="3" y="14" width="18" height="7" rx="2"/><path d="M7 6.5h.01M7 17.5h.01M11 6.5h6M11 17.5h6"/>',
    'shield'=>'<path d="M12 3 4 6v6c0 4 8 9 8 9s8-5 8-9V6l-8-3Z"/><path d="m8 12 3 3 5-6"/>',
    'grid'=>'<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
    'monitor'=>'<rect x="3" y="4" width="18" height="13" rx="2"/><path d="M8 21h8m-4-4v4M7 11h3l2-4 2 7 2-3h2"/>',
    'info'=>'<circle cx="12" cy="12" r="9"/><path d="M12 11v6m0-10v.01"/>',
    'settings'=>'<path d="M4 7h16M4 17h16"/><circle cx="9" cy="7" r="3"/><circle cx="15" cy="17" r="3"/>',
    'off'=>'<path d="m4 4 16 16M9 9l-2 2a4 4 0 0 0 6 6l2-2M15 15l2-2a4 4 0 0 0-6-6l-2 2"/>',
    'chevron'=>'<path d="m9 5 7 7-7 7"/>',
];
$icon=static fn($name)=>'<svg class="nwm-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'.$icons[$name].'</svg>';
$uiVersion='1.2.0-dev.20';
$document=$this->app->getDocument();
$viewPage=$this->input->get->getCmd('screen','connection');
$pageLabels=['cloning'=>'Clonado privado','files'=>'Permisos de archivos','users'=>'Permisos de usuarios','adminaccess'=>'Acceso al administrador','adminactivity'=>'Actividad administrativa','security'=>'Seguridad','quality'=>'Permisos de calidad web','integrity'=>'Integridad del núcleo','connection'=>'Conexión','sharing'=>'Permisos de consulta','access'=>'Gestionar accesos','advanced'=>'Permisos de mantenimiento','lifecycle'=>'Ciclo de extensiones','automatic'=>'Actualizaciones recurrentes','window'=>'Ventanas manuales','extensionqueue'=>'Extensiones en cola local','actions'=>'Acciones permitidas','public'=>'Consultas externas','backup'=>'Proveedor de copias','distribution'=>'Canal de actualizaciones'];
$pageLabels['public']='Monitorización pública';
$canAccess=$canAdmin&&($connected||$pending||($state['maintenance_credentials']??0)>0);
$adminToolbar=['title'=>'Nicode Web Monitor — Conector','links'=>[
    ['name'=>'nwm-connection','label'=>'Conexión','url'=>'index.php?option=com_nicodeconnector','icon'=>'icon-link','active'=>$viewPage==='connection'],
    ['name'=>'nwm-sharing','label'=>'Permisos de consulta','url'=>'index.php?option=com_nicodeconnector&screen=sharing','icon'=>'icon-shield','active'=>$viewPage==='sharing'],
]];
if($canAccess)$adminToolbar['links'][]=['name'=>'nwm-access','label'=>'Accesos','url'=>'index.php?option=com_nicodeconnector&screen=access','icon'=>'icon-key','active'=>$viewPage==='access'];
if($canAdmin)$adminToolbar['links'][]=['name'=>'nwm-advanced','label'=>'Avanzado','url'=>'index.php?option=com_nicodeconnector&screen=advanced','icon'=>'icon-tools','active'=>$viewPage==='advanced'];
if($canAdmin)$adminToolbar['links'][]=['name'=>'nwm-public','label'=>'Monitorización pública','url'=>'index.php?option=com_nicodeconnector&screen=public','icon'=>'icon-globe','active'=>$viewPage==='public'];
if($canAdmin&&$user->authorise('core.admin'))foreach(['cloning'=>['Clonado','icon-copy'],'files'=>['Archivos','icon-file'],'users'=>['Usuarios','icon-users'],'adminaccess'=>['Accesos temporales','icon-key'],'adminactivity'=>['Actividad','icon-list']] as $key=>[$label,$symbol])$adminToolbar['links'][]=['name'=>'nwm-'.$key,'label'=>$label,'url'=>'index.php?option=com_nicodeconnector&screen='.$key,'icon'=>$symbol,'active'=>$viewPage===$key];
if($canAdmin&&$user->authorise('core.admin'))$adminToolbar['links'][]=['name'=>'nwm-security','label'=>'Seguridad','url'=>'index.php?option=com_nicodeconnector&screen=security','icon'=>'icon-shield','active'=>$viewPage==='security'];
if($canAdmin)$adminToolbar['links'][]=['name'=>'nwm-quality','label'=>'Calidad web','url'=>'index.php?option=com_nicodeconnector&screen=quality','icon'=>'icon-chart','active'=>$viewPage==='quality'];
if($canAdmin)$adminToolbar['links'][]=['name'=>'nwm-options','label'=>'Opciones','url'=>'index.php?option=com_config&view=component&component=com_nicodeconnector','icon'=>'icon-cog'];
require __DIR__.'/brand/admin-toolbar.php';
$assets=$this->app->getDocument()->getWebAssetManager();
$assetRoot=Uri::root().'administrator/components/com_nicodeconnector/tmpl/';
$assets->registerAndUseStyle('nwm.connector.brand',$assetRoot.'brand/brand.css',['version'=>$uiVersion]);
$assets->registerAndUseStyle('nwm.connector',$assetRoot.'connector.css',['version'=>$uiVersion]);
$assets->registerAndUseStyle('nwm.connector.shell',$assetRoot.'brand/admin-shell.css',['version'=>$uiVersion],[],['nwm.connector']);
$assets->registerAndUseScript('nwm.connector',$assetRoot.'connector.js',['version'=>$uiVersion],['defer'=>true]);
$assets->registerAndUseScript('nicode.admin.navigation',$assetRoot.'brand/admin-navigation.js',['version'=>$uiVersion],['defer'=>true]);
?>
<div class="nicode-admin nwm-connector" data-connection-state="<?= $escape($visualState) ?>" data-nwm-page="<?= $escape($viewPage) ?>">
    <?php
    $adminBar=['product'=>'Nicode Web Monitor','section'=>'Conector','version'=>$uiVersion,'status'=>'Desarrollo','statusDetail'=>'En desarrollo, no definitiva',
        'productIcon'=>$assetRoot.'brand/web-monitor.svg','studioSymbol'=>$assetRoot.'brand/isotipo-dark.svg',
        'links'=>[['label'=>'Documentación','url'=>'https://github.com/nicolauroca/nicode-web-monitor/blob/main/docs/README.md','external'=>true]]];
    if($hasCentral)$adminBar['links'][]=['label'=>'Central','url'=>'index.php?option=com_nicodewebmonitor'];
    require __DIR__.'/brand/admin-bar.php'; ?>
    <div class="nicode-admin-body">
    <div class="nwm-page-context"><span><?= $icon('server') ?>Este sitio</span><strong><?= $escape($localLabel) ?></strong></div>


    <?php if($viewPage!=='connection'): ?>
    <nav class="nwm-breadcrumb" aria-label="Ruta de navegación"><a href="index.php?option=com_nicodeconnector">Conexión</a><span aria-hidden="true">/</span><span aria-current="page"><?= $escape($pageLabels[$viewPage]??'Sección no disponible') ?></span></nav>
    <?php endif; ?>
    <?php if($viewPage==='connection'): ?>
    <div class="nwm-layout"><div class="nwm-main">
        <?php require __DIR__.'/connection-status.php'; ?>
        <?php if($canAccess): ?><p class="nwm-context-action"><a class="nwm-link" href="index.php?option=com_nicodeconnector&amp;screen=access"><?= $icon('settings') ?><?= $pending?'Cancelar o revisar este intento':'Gestionar los accesos de este sitio' ?><?= $icon('arrow') ?></a></p><?php endif; ?>
    </div>
        <?php require __DIR__.'/connection-guide.php'; ?>
    </div>
    <?php elseif($viewPage==='sharing'): ?>
        <?php require __DIR__.'/sharing.php'; ?>
    <?php elseif($viewPage==='access'&&$canAdmin): ?>
        <section class="nwm-panel nwm-section-intro"><h2>Gestionar accesos</h2><p>Elige qué acceso quieres retirar. Cada acción requiere su propia confirmación.</p></section>
        <div class="nwm-access-sections"><?php require __DIR__.'/access.php'; ?>
        <?php if(!$canAccess): ?><section class="nwm-panel nwm-section-intro"><p>No hay accesos vinculados ni credenciales de mantenimiento guardadas.</p></section><?php endif; ?></div>
    <?php elseif(in_array($viewPage,['adminaccess','adminactivity'],true)&&$canAdmin&&$user->authorise('core.admin')): require __DIR__.'/admin-identity.php'; ?>
    <?php elseif($viewPage==='cloning'&&$canAdmin&&$user->authorise('core.admin')): require __DIR__.'/cloning.php'; ?>
    <?php elseif($viewPage==='files'&&$canAdmin&&$user->authorise('core.admin')): require __DIR__.'/remote-files.php'; ?>
    <?php elseif($viewPage==='users'&&$canAdmin&&$user->authorise('core.admin')): require __DIR__.'/remote-users.php'; ?>
    <?php elseif($viewPage==='security'&&$canAdmin&&$user->authorise('core.admin')): require __DIR__.'/security.php'; ?>
    <?php elseif($viewPage==='quality'&&$canAdmin): require __DIR__.'/quality.php'; ?>
    <?php elseif($viewPage==='public'&&$canAdmin): ?>
    <p><a href="index.php?option=com_nicodeconnector&amp;screen=quality">Permisos de Lighthouse, CrUX y otras auditorías de calidad →</a></p><section class="nwm-panel nwm-section-intro"><h2>Monitorización de la web pública</h2><p>Permite que Central compruebe la respuesta HTTP y el certificado de la portada. No recoge navegación ni identifica visitantes.</p><form method="post"><input type="hidden" name="task" value="savePublicMonitoring"><label><input type="checkbox" name="allowed" value="1" <?= $publicMonitoringAllowed?'checked':'' ?>> Permitir comprobaciones de portada y certificado.</label><p><label><input type="checkbox" name="page_checks" value="1" <?= $pageChecksAllowed?'checked':'' ?>> Permitir lecturas de páginas públicas de este Joomla para comprobar respuesta, tiempo y texto configurado en Central. No permite consultar el administrador ni enviar formularios.</label></p><p><label><input type="checkbox" name="advisories" value="1" <?= $externalAdvisoriesAllowed?'checked':'' ?>> Permitir consultas de avisos de seguridad en OSV, compartiendo únicamente la versión de Joomla y su identidad de paquete.</label></p><?= HTMLHelper::_('form.token') ?><button class="btn btn-primary">Guardar permisos</button></form></section>
    <?php elseif($viewPage==='distribution'&&$canAdmin): require __DIR__.'/release-channel.php'; ?>
    <?php elseif($viewPage==='backup'&&$canAdmin): require __DIR__.'/backup-provider.php'; ?>
    <?php elseif($viewPage==='actions'&&$canAdmin): ?>
    <section class="nwm-panel nwm-section-intro"><h2>Acciones permitidas</h2><p>Además de autorizar la capacidad «Acciones», elige qué puede modificar Central. Los secretos y la configuración de base de datos nunca se comparten.</p><form method="post" data-nicode-dirty><input type="hidden" name="task" value="saveActionPolicy"><?php foreach(['cache_clear'=>'Vaciar cachés de Joomla','config_read'=>'Consultar opciones operativas','config_cache'=>'Cambiar caché, duración y compresión','config_debug'=>'Activar o desactivar depuración','config_offline'=>'Poner la web offline o volver a publicarla'] as $key=>$label): ?><p><label><input type="checkbox" name="allowed[]" value="<?= $key ?>" <?= in_array($key,$localMaintenanceState['control_allowed'],true)?'checked':'' ?>> <?= $label ?></label></p><?php endforeach; ?><?= HTMLHelper::_('form.token') ?><button class="btn btn-primary">Guardar permisos</button></form></section>
    <?php elseif($viewPage==='window'&&$canAdmin): require __DIR__.'/maintenance-window.php'; ?>
    <?php elseif($viewPage==='integrity'&&$canAdmin&&$user->authorise('core.admin')): require __DIR__.'/integrity.php'; ?>
    <?php elseif($viewPage==='lifecycle'&&$canAdmin&&$user->authorise('core.admin')): require __DIR__.'/lifecycle.php'; ?>
    <?php elseif($viewPage==='automatic'&&$canAdmin&&$user->authorise('core.admin')): require __DIR__.'/automatic.php'; ?>
    <?php elseif($viewPage==='extensionqueue'&&$canAdmin&&$user->authorise('core.admin')): require __DIR__.'/extension-queue.php'; ?>
    <?php elseif($viewPage==='advanced'&&$canAdmin): ?>
        <section class="nwm-panel nwm-section-intro"><h2>Copias y actualizaciones</h2>
        <p><a href="index.php?option=com_nicodeconnector&amp;screen=window">Preparar una ventana manual de mantenimiento →</a></p>
        <p><a href="index.php?option=com_nicodeconnector&amp;screen=automatic">Autorizar actualizaciones recurrentes →</a></p>
        <p><a href="index.php?option=com_nicodeconnector&amp;screen=integrity">Preparar integridad del núcleo →</a></p>
        <p><a href="index.php?option=com_nicodeconnector&amp;screen=lifecycle">Elegir acciones sobre extensiones →</a></p>
        <p><a href="index.php?option=com_nicodeconnector&amp;screen=actions">Elegir acciones permitidas →</a></p>
        <p><a href="index.php?option=com_nicodeconnector&amp;screen=backup">Preparar proveedor de copias →</a></p>
        <p><a href="index.php?option=com_nicodeconnector&amp;screen=distribution">Canal de actualizaciones del paquete →</a></p>
        <?php require __DIR__.'/advanced.php'; ?></section>
    <?php else: ?>
        <section class="nwm-panel nwm-section-intro"><h2>Sección no disponible</h2><p>Esta dirección no corresponde a una sección disponible para tu cuenta.</p></section>
    <?php endif; ?>
    <?php if($viewPage!=='connection'): ?><p class="nwm-back-row"><a class="nwm-link" href="index.php?option=com_nicodeconnector">← Volver a la conexión</a></p><?php endif; ?>
    </div>
</div>
