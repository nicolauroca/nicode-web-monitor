<?php
/** @package Nicode.joomla.webmonitor. Explicit disposable fixture; JSON stdin, no secret logs. */
if (($argv[2] ?? '')!=='--allow-disposable-writes') { exit(2); }
define('_JEXEC',1); define('JPATH_BASE',realpath($argv[1]));
require JPATH_BASE.'/includes/defines.php'; require JPATH_BASE.'/includes/framework.php';
use Joomla\CMS\Factory;
use Joomla\CMS\Installer\Installer;
use Joomla\CMS\Installer\InstallerHelper;
use Joomla\Database\DatabaseInterface;
$c=Factory::getContainer();
$c->alias('session','session.cli')->alias(\Joomla\Session\SessionInterface::class,'session.cli');
Factory::$application=$c->get(\Joomla\CMS\Application\ConsoleApplication::class);
Factory::$application->createExtensionNamespaceMap();
$db=$c->get(DatabaseInterface::class);
$d=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
function installPackage($file) {
    global $db;
    $p=InstallerHelper::unpack($file,true);
    if (!$p || !$p['type']) { throw new RuntimeException('Invalid fixture package'); }
    try {$i=new Installer();$i->setDatabase($db);if(!$i->install($p['extractdir']))throw new RuntimeException('Install failed');}
    finally {\Joomla\Filesystem\Folder::delete($p['extractdir']);}
}
$where="type='plugin' AND folder='system' AND element='nicodewebmonitor'";
$kind=$d['kind']??'plugin';
if(!in_array($kind,['plugin','module-site','module-admin','component','template-site','template-admin','library'],true))throw new RuntimeException('Unknown fixture kind');
$type=explode('-',$kind)[0];
$client=in_array($kind,['module-admin','component','template-admin'],true)?1:0;
$element=($type==='module'?'mod_':($type==='component'?'com_':'')).'nwmupdateqa';
$folder=$type==='plugin'?'system':'';
$fixture='type='.$db->quote($type).' AND element='.$db->quote($element).' AND folder='.$db->quote($folder).' AND client_id='.$client;
$fixturePath=JPATH_BASE.($client?'/administrator':'').(['plugin'=>'/plugins/system/','module'=>'/modules/','component'=>'/components/','template'=>'/templates/','library'=>'/libraries/'][$type]).$element;

switch($d['action']) {
case 'install':
    foreach($d['packages'] as $file) {installPackage($file);} echo json_encode(['installed'=>true]);break;
case 'setup':
    if($db->setQuery('SELECT extension_id FROM #__extensions WHERE '.$fixture)->loadResult())throw new RuntimeException('Fixture already exists');
    $old=$db->setQuery('SELECT enabled,params FROM #__extensions WHERE '.$where)->loadAssoc();
    if(!$old)throw new RuntimeException('Connector absent');
    installPackage($d['package']);
    $id=(int)$db->setQuery('SELECT extension_id FROM #__extensions WHERE '.$fixture)->loadResult();
    $db->setQuery('UPDATE #__extensions SET enabled=0 WHERE extension_id='.$id)->execute();
    $db->setQuery('UPDATE #__extensions SET enabled=1,params='.$db->quote(json_encode($d['params'])).' WHERE '.$where)->execute();
    echo json_encode(['id'=>$id,'old'=>$old]);break;
case 'configure':
    if(!empty($d['authorise_worker']))$d['params']['maintenance_runner']=(int)$db->setQuery('SELECT user_id FROM #__user_usergroup_map WHERE group_id=8')->loadResult();
    $db->setQuery('UPDATE #__extensions SET enabled=1,params='.$db->quote(json_encode($d['params'])).' WHERE '.$where)->execute();
    echo json_encode(['configured'=>true]);break;
case 'environment':
    echo json_encode(Nicode\Plugin\System\NicodeWebMonitor\Maintenance\ExtensionEnvironment::read($db));break;
case 'integrity_setup':
    $p=json_decode($db->setQuery('SELECT params FROM #__extensions WHERE '.$where)->loadResult(),true);$p['integrity_runner']=(int)$db->setQuery('SELECT user_id FROM #__user_usergroup_map WHERE group_id=8')->loadResult();$p['integrity_storage']=$p['update_storage'].'/integrity';if(!is_dir($p['integrity_storage']))mkdir($p['integrity_storage'],0700);$files=[];
    foreach(['index.php','administrator/index.php','libraries/src/Version.php','administrator/manifests/files/joomla.xml'] as $name)$files[$name]=['sha256'=>hash_file('sha256',JPATH_ROOT.'/'.$name),'bytes'=>filesize(JPATH_ROOT.'/'.$name)];ksort($files);
    file_put_contents($p['integrity_storage'].'/reference.json',json_encode(['source'=>['version'=>JVERSION,'url'=>'https://github.com/joomla/joomla-cms/releases/download/'.JVERSION.'/Joomla_'.JVERSION.'-Stable-Full_Package.zip','sha256'=>str_repeat('a',64),'bytes'=>1],'files'=>$files]));$db->setQuery('UPDATE #__extensions SET params='.$db->quote(json_encode($p)).' WHERE '.$where)->execute();echo '{"configured":true}';break;
case 'automatic_setup':
    $params=json_decode($db->setQuery('SELECT params FROM #__extensions WHERE '.$where)->loadResult(),true);
    $admin=new Joomla\CMS\User\User((int)$db->setQuery('SELECT user_id FROM #__user_usergroup_map WHERE group_id=8')->loadResult());
    $extension=(int)$db->setQuery('SELECT extension_id FROM #__extensions WHERE '.$fixture)->loadResult();
    $consent=new Nicode\Component\NicodeConnector\Administrator\Service\AutomaticConsent($db,$admin);
    $consent->save(['extensions'=>[(string)$extension],'days'=>['1','2','3','4','5','6','7'],'timezone'=>'UTC','start'=>gmdate('H:i',time()-120),'minutes'=>60,'valid_days'=>7,'level'=>'minor'],$params['automatic_policy']['revision']??'',true,true,true);
    if(isset($d['feed'])){$source=(object)['name'=>'Disposable automatic TLS vendor','type'=>'extension','location'=>$d['feed'],'enabled'=>1,'last_check_timestamp'=>0,'extra_query'=>''];$db->insertObject('#__update_sites',$source,'update_site_id');$link=(object)['update_site_id'=>$source->update_site_id,'extension_id'=>$extension];$db->insertObject('#__update_sites_extensions',$link);}
    echo json_encode(['configured'=>true]);break;
case 'lifecycle_setup':
    $p=json_decode($db->setQuery('SELECT params FROM #__extensions WHERE '.$where)->loadResult(),true);$p['maintenance_runner']=(int)$db->setQuery('SELECT user_id FROM #__user_usergroup_map WHERE group_id=8')->loadResult();$p['extension_window_until']=time()+3600;$p['writers_stopped']=true;$p['recovery_verified']=true;$db->setQuery('UPDATE #__extensions SET params='.$db->quote(json_encode($p)).' WHERE '.$where)->execute();$admin=new Joomla\CMS\User\User($p['maintenance_runner']);$id=(int)$db->setQuery('SELECT extension_id FROM #__extensions WHERE '.$fixture)->loadResult();(new Nicode\Component\NicodeConnector\Administrator\Service\LifecycleConsent($db,$admin))->save([(string)$id],['enable','disable','uninstall'],$p['lifecycle_policy']['revision']??'',true,true);echo json_encode(['id'=>$id]);break;
case 'lifecycle_revoke':
    $p=json_decode($db->setQuery('SELECT params FROM #__extensions WHERE '.$where)->loadResult(),true);$p['lifecycle_token_hash']='';$db->setQuery('UPDATE #__extensions SET params='.$db->quote(json_encode($p)).' WHERE '.$where)->execute();echo '{"revoked":true}';break;
case 'lifecycle_cancel':
    $admin=new Joomla\CMS\User\User((int)$db->setQuery('SELECT user_id FROM #__user_usergroup_map WHERE group_id=8')->loadResult());(new Nicode\Component\NicodeConnector\Administrator\Service\LifecycleConsent($db,$admin))->cancel($d['operation'],$d['review_hash'],true);echo '{"cancelled":true}';break;
case 'automatic_abort':
    $admin=new Joomla\CMS\User\User((int)$db->setQuery('SELECT user_id FROM #__user_usergroup_map WHERE group_id=8')->loadResult());
    (new Nicode\Component\NicodeConnector\Administrator\Service\AutomaticConsent($db,$admin))->abort($d['period'],true);echo '{"cancelled":true}';break;
case 'automatic_revoke':
    $admin=new Joomla\CMS\User\User((int)$db->setQuery('SELECT user_id FROM #__user_usergroup_map WHERE group_id=8')->loadResult());
    (new Nicode\Component\NicodeConnector\Administrator\Service\MaintenancePermissions($db,new Nicode\Component\NicodeConnector\Administrator\Service\CredentialVault(Joomla\CMS\Factory::getApplication()->get('secret'))))->change($admin,'autoupdates',false,true);echo '{"revoked":true}';break;
case 'queue_prepared':
case 'cancel_prepared':
    $params=json_decode($db->setQuery('SELECT params FROM #__extensions WHERE '.$where)->loadResult(),true);
    $review=(new Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeExtensionUpdate($db,$params['update_storage'],JPATH_ROOT,true,$params['maintenance_storage']))->handle($d['operation'],false,true);
    $dispatch=new Nicode\Plugin\System\NicodeWebMonitor\Maintenance\ExtensionDispatch($db,$params);$dispatch->enqueue($d['operation'],$review['review']['hash']);if($d['action']==='cancel_prepared')$dispatch->cancel($d['operation'],Nicode\Plugin\System\NicodeWebMonitor\Maintenance\DeploymentPlan::hash($review['plan']));echo json_encode(['status'=>$d['action']==='cancel_prepared'?'cancelled':'queued']);break;
case 'inspect':
    $row=$db->setQuery('SELECT extension_id,manifest_cache,enabled FROM #__extensions WHERE '.$fixture)->loadAssoc();
    echo json_encode($row?['id'=>(int)$row['extension_id'],'version'=>json_decode($row['manifest_cache'],true)['version'],
        'enabled'=>(int)$row['enabled'],'file'=>trim(file_get_contents($fixturePath.'/version.txt'))]:['absent'=>true]);break;
case 'cleanup':
    $id=$db->setQuery('SELECT extension_id FROM #__extensions WHERE '.$fixture)->loadResult();
    if($id){$sources=$db->setQuery("SELECT s.update_site_id FROM #__update_sites s JOIN #__update_sites_extensions x ON x.update_site_id=s.update_site_id WHERE x.extension_id=".(int)$id." AND s.name='Disposable automatic TLS vendor'")->loadColumn();foreach($sources as $source){$db->setQuery('DELETE FROM #__update_sites_extensions WHERE extension_id='.(int)$id.' AND update_site_id='.(int)$source)->execute();if(!(int)$db->setQuery('SELECT COUNT(*) FROM #__update_sites_extensions WHERE update_site_id='.(int)$source)->loadResult())$db->setQuery('DELETE FROM #__update_sites WHERE update_site_id='.(int)$source)->execute();}$i=new Installer();$i->setDatabase($db);if(!$i->uninstall($type,(int)$id))throw new RuntimeException('Cleanup failed');}
    $db->setQuery('UPDATE #__extensions SET enabled='.(int)$d['old']['enabled'].',params='.$db->quote($d['old']['params']).' WHERE '.$where)->execute();
    if(is_dir($fixturePath))throw new RuntimeException('Fixture remains');
    echo json_encode(['removed'=>true]);break;
default:throw new RuntimeException('Unknown action');
}
