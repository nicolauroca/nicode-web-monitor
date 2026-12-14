<?php
/** Explicit disposable UI setup; synthetic copy evidence, no automatic installer execution. */
defined('_JEXEC') or die;
use Joomla\CMS\User\User;use Nicode\Component\NicodeWebMonitor\Administrator\Service as S;
$admin=new User((int)$db->setQuery('SELECT user_id FROM #__user_usergroup_map WHERE group_id=8')->loadResult());$vault=new S\CredentialVault($app->get('secret'));
$where="type='plugin' AND folder='system' AND element='nicodewebmonitor'";
if($input['action']==='automatic_ui_setup'){
 $private=$input['storage'];if(file_exists($private)||!mkdir($private,0700))throw new RuntimeException('Fresh private output required');
 Nicode\Plugin\System\NicodeWebMonitor\Transport\BackupEndpoint::privateDirectory($private,JPATH_ROOT);foreach(['prepared','journal','gate'] as $name)mkdir($private.'/'.$name,0700);
 $original=$db->setQuery('SELECT params,enabled FROM #__extensions WHERE '.$where)->loadAssoc();$params=json_decode($original['params'],true);
 $site=(int)$db->setQuery("SELECT id FROM #__nwm_sites WHERE connection_type='local' AND site_id=".$db->quote($params['site_id']))->loadResult();if(!$site)throw new RuntimeException('Self monitored fixture required');
 $backup=['plugin'=>$original,'site'=>$site,'rows'=>[]];foreach(['update_credentials','automatic_update_credentials','maintenance_policies'] as $table)$backup['rows'][$table]=$db->setQuery('SELECT * FROM #__nwm_'.$table.' WHERE site='.$site)->loadAssoc();
 $token=bin2hex(random_bytes(32));$auto=bin2hex(random_bytes(32));$params['update_storage']=$private;$params['maintenance_storage']=$private.'/gate';$params['update_token_hash']=hash('sha256',$token);$params['automatic_token_hash']=hash('sha256',$auto);$params['page_checks']=true;unset($params['automatic_policy']);
 $db->setQuery('UPDATE #__extensions SET enabled=1,params='.$db->quote(json_encode($params)).' WHERE '.$where)->execute();(new S\UpdateCoordinator($db,$vault,$admin))->enroll($site,$token);
 $row=(object)['site'=>$site,'credential'=>$vault->seal($params['site_id'].':automatic-update',$auto)];$db->setQuery('DELETE FROM #__nwm_automatic_update_credentials WHERE site='.$site)->execute();$db->insertObject('#__nwm_automatic_update_credentials',$row);
 $extension=(int)$db->setQuery("SELECT extension_id FROM #__extensions WHERE type='package' AND element='pkg_nicodeconnector'")->loadResult();
 (new Nicode\Component\NicodeConnector\Administrator\Service\AutomaticConsent($db,$admin))->save(['extensions'=>[(string)$extension],'days'=>['1','2','3','4','5','6','7'],'timezone'=>'UTC','start'=>gmdate('H:i',time()-120),'minutes'=>60,'valid_days'=>7,'level'=>'minor'],'',true,true,true);
 $inventory=(new Nicode\Plugin\System\NicodeWebMonitor\Inventory\Collector($db,JVERSION,[]))->collect();$inventory['capabilities']['page_checks']=true;(new S\InventoryStore($db))->save($site,$inventory);
 $pages=new S\PageChecks($db,$admin);$page=$pages->save($site,0,['label'=>'Automatic UI fixture page','path'=>'/public','marker'=>'','maximum_ms'=>1000,'interval_seconds'=>900,'enabled'=>true],true);$backup['page']=$page;
 (new S\MaintenanceProtection($db,$vault,$admin,kind:'update'))->save($site,['backup_mode'=>'recent','profile'=>1,'maximum_age'=>3600,'page_checks'=>true],true);
 $op='automatic-ui-'.bin2hex(random_bytes(8));$row=(object)['operation'=>$op,'site'=>$site,'profile'=>1,'completed_at'=>time()];$db->insertObject('#__nwm_backup_completions',$row);$backup['backup']=$op;
 $job=(object)['site'=>$site,'actor'=>(int)$admin->id,'kind'=>'update','payload'=>json_encode(['operation'=>'automatic-ui-unconfirmed','review_hash'=>str_repeat('a',64)]),'state'=>'uncertain','scheduled_at'=>time(),'updated_at'=>time()];$db->insertObject('#__nwm_jobs',$job,'id');$backup['job']=(int)$job->id;
 file_put_contents($private.'/state.json',json_encode($backup,JSON_THROW_ON_ERROR));echo json_encode(['site'=>$site,'extension'=>$extension,'storage'=>$private,'job'=>(int)$job->id]);return;
}
$private=$input['storage'];Nicode\Plugin\System\NicodeWebMonitor\Transport\BackupEndpoint::privateDirectory($private,JPATH_ROOT);$state=json_decode(file_get_contents($private.'/state.json'),true,32,JSON_THROW_ON_ERROR);$site=(int)$state['site'];
if($input['action']==='automatic_ui_recovery'){
 $params=json_decode($db->setQuery('SELECT params FROM #__extensions WHERE '.$where)->loadResult(),true);$window=Nicode\Plugin\System\NicodeWebMonitor\Maintenance\AutomaticUpdatePolicy::window($params['automatic_policy'],time());$hash=hash_file('sha256',JPATH_CONFIGURATION.'/configuration.php');
 file_put_contents($private.'/automatic-window.json',json_encode(['id'=>$window['id'],'until'=>$window['until'],'state'=>'uncertain','operation'=>'','was_offline'=>false,'before'=>$hash,'offline_hash'=>$hash]));echo json_encode(['hash'=>$hash]);return;
}
if($input['action']==='automatic_ui_configuration'){echo json_encode(['hash'=>hash_file('sha256',JPATH_CONFIGURATION.'/configuration.php')]);return;}
if($input['action']==='automatic_ui_job'){echo json_encode(['state'=>$db->setQuery('SELECT state FROM #__nwm_jobs WHERE id='.(int)$state['job'])->loadResult()]);return;}
if($input['action']==='automatic_ui_tick'){$db->setQuery('UPDATE #__nwm_automatic_policies SET next_check=0 WHERE site='.$site)->execute();(new S\AutomaticPolicies($db,$vault,$admin))->tick();echo json_encode(['state'=>$db->setQuery('SELECT state FROM #__nwm_automatic_policies WHERE site='.$site)->loadResult()]);return;}
if($input['action']!=='automatic_ui_cleanup')throw new RuntimeException('Unknown automatic UI fixture');
$db->setQuery('DELETE FROM #__nwm_jobs WHERE id='.(int)$state['job'])->execute();
foreach(['automatic_runs','automatic_policies'] as $table)$db->setQuery('DELETE FROM #__nwm_'.$table.' WHERE site='.$site)->execute();
foreach($state['rows'] as $table=>$row){$db->setQuery('DELETE FROM #__nwm_'.$table.' WHERE site='.$site)->execute();if($row){$restored=(object)$row;$db->insertObject('#__nwm_'.$table,$restored);}}
$db->setQuery('DELETE FROM #__nwm_page_observations WHERE check_id='.(int)$state['page'])->execute();$db->setQuery('DELETE FROM #__nwm_page_checks WHERE id='.(int)$state['page'])->execute();$db->setQuery('DELETE FROM #__nwm_backup_completions WHERE operation='.$db->quote($state['backup']))->execute();
$db->setQuery('UPDATE #__extensions SET enabled='.(int)$state['plugin']['enabled'].',params='.$db->quote($state['plugin']['params']).' WHERE '.$where)->execute();echo '{"cleaned":true}';
