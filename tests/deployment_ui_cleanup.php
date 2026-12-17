<?php
/** Remove only the synthetic browser plugin, never a user extension. */
if(($argv[2]??'')!=='--allow-disposable-writes')exit(2);
$_SERVER['HTTP_HOST']='localhost';$_SERVER['REQUEST_URI']='/cli';$_SERVER['HTTPS']='on';
define('_JEXEC',1);define('JPATH_BASE',realpath($argv[1]));require JPATH_BASE.'/includes/defines.php';require JPATH_BASE.'/includes/framework.php';
$c=Joomla\CMS\Factory::getContainer();$c->alias('session','session.cli')->alias(Joomla\Session\SessionInterface::class,'session.cli');$app=$c->get(Joomla\CMS\Application\ConsoleApplication::class);Joomla\CMS\Factory::$application=$app;$app->createExtensionNamespaceMap();$db=$c->get(Joomla\Database\DatabaseInterface::class);
$app->bootComponent('com_nicodeconnector');$app->bootComponent('com_nicodewebmonitor');$app->bootPlugin('nicodewebmonitor','system');
$local=(new Nicode\Component\NicodeConnector\Administrator\Service\LocalMaintenance($db,$app->get('secret')))->state();
foreach(array_unique([$local['storage'],$local['recommended']]) as $root){
    if(!$root||!is_file($root.'/gate/owner.json'))continue;
    $owner=json_decode(file_get_contents($root.'/gate/owner.json'),true)['owner']??'';
    if(!preg_match('/^extension:(deploy-[a-f0-9]{32})$/D',$owner,$match))continue;
    $dir=$root.'/updates/deployments/'.$match[1];$permit=json_decode(file_get_contents($dir.'/permit.json'),true);
    if(($permit['report']['identity']['element']??'')!=='nwmdeployqaui')continue;
    $dispatch=new Nicode\Plugin\System\NicodeWebMonitor\Maintenance\DeploymentDispatch($db,['update_storage'=>$root.'/updates','maintenance_storage'=>$root.'/gate']);
    if(is_file($dir.'/started.json')){if($dispatch->reconcile($match[1])['status']!=='verified')throw new RuntimeException('Review synthetic uncertain effects before cleanup');}
    else $dispatch->cancel($match[1],Nicode\Plugin\System\NicodeWebMonitor\Maintenance\DeploymentPlan::hash($permit['plan']));
}
$rootUser=new Joomla\CMS\User\User((int)$db->setQuery('SELECT user_id FROM #__user_usergroup_map WHERE group_id=8')->loadResult());$artifacts=new Nicode\Component\NicodeWebMonitor\Administrator\Service\ArtifactStore($db,$app->get('secret'));
foreach($db->setQuery("SELECT id,report FROM #__nwm_artifacts WHERE label='Browser synthetic deployment' AND state IN ('review','approved')")->loadAssocList() as $row){
    if((json_decode($row['report'],true)['identity']['element']??'')!=='nwmdeployqaui')throw new RuntimeException('Unexpected fixture artifact');
    foreach($db->setQuery('SELECT id FROM #__nwm_deployments WHERE artifact='.$db->quote($row['id']))->loadColumn() as $campaign){$db->setQuery("UPDATE #__nwm_deployments SET state='cancelled' WHERE id=".$db->quote($campaign))->execute();$db->setQuery("UPDATE #__nwm_deployment_targets SET state='cancelled',lease_until=0 WHERE deployment=".$db->quote($campaign))->execute();}
    $artifacts->retire($rootUser,$row['id'],true);
}
$id=(int)$db->setQuery("SELECT extension_id FROM #__extensions WHERE type='plugin' AND folder='system' AND element='nwmdeployqaui'")->loadResult();if($id){$installer=new Joomla\CMS\Installer\Installer();$installer->setDatabase($db);if(!$installer->uninstall('plugin',$id))throw new RuntimeException('Cleanup failed');}echo '{"clean":true}';
