<?php
/** Disposable native scheduler handoff and completion timestamps; no provider/network effects. */
if(($argv[2]??'')!=='--allow-disposable-writes')exit(2);
$_SERVER['HTTP_HOST']='localhost';$_SERVER['REQUEST_URI']='/cli';$_SERVER['HTTPS']='on';define('_JEXEC',1);define('JPATH_BASE',realpath($argv[1]));require JPATH_BASE.'/includes/defines.php';require JPATH_BASE.'/includes/framework.php';
use Joomla\CMS\Factory;use Joomla\CMS\User\User;use Joomla\Database\DatabaseInterface;use Nicode\Component\NicodeWebMonitor\Administrator\Service as S;
$c=Factory::getContainer();$c->alias('session','session.cli')->alias(Joomla\Session\SessionInterface::class,'session.cli');$app=$c->get(Joomla\CMS\Application\ConsoleApplication::class);Factory::$application=$app;$app->createExtensionNamespaceMap();$app->bootComponent('com_nicodewebmonitor');$db=$c->get(DatabaseInterface::class);$fixture=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);$site=(int)$fixture['site'];$admin=new User((int)$db->setQuery('SELECT user_id FROM #__user_usergroup_map WHERE group_id=8')->loadResult());$reader=new User((int)$fixture['users']['reader']['id']);$vault=new S\CredentialVault($app->get('secret'));$service=new S\BackupSchedules($db,$vault,$admin);$checks=[];
function check($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks[]=$label;}
function rejects(Closure $f,$label){try{$f();}catch(Throwable){check(true,$label);return;}throw new RuntimeException($label);}
try{
 rejects(fn()=>$service->create($site,1,3600,false),'recurring backup needs explicit ongoing confirmation');
 rejects(fn()=>(new S\BackupSchedules($db,$vault,$reader))->create($site,1,3600,true),'inventory reader cannot schedule writes');
 $service->create($site,1,3600,true);$plan=(int)$db->insertid();check($service->run()['scheduled']===1,'first due period atomically produces one backup job');
 $job=(int)$db->setQuery('SELECT last_job FROM #__nwm_backup_schedules WHERE id='.$plan)->loadResult();check($job>0&&$db->setQuery('SELECT state FROM #__nwm_jobs WHERE id='.$job)->loadResult()==='pending','period records the exact durable queued job');
 check($service->run()['scheduled']===0,'same period never duplicates a backup');
 $db->setQuery('UPDATE #__nwm_backup_schedules SET next_run='.(time()-1).' WHERE id='.$plan)->execute();check($service->run()['scheduled']===0,'existing pending backup blocks another period on the site');
 $db->setQuery("UPDATE #__nwm_jobs SET state='uncertain' WHERE id=".$job)->execute();check($service->run()['scheduled']===0,'uncertain effects block new recurring backups');
 $db->setQuery("UPDATE #__nwm_jobs SET state='complete' WHERE id=".$job)->execute();check($service->run()['scheduled']===1,'known completed prior job allows the next period');
 $completion=(object)['operation'=>'provider-'.bin2hex(random_bytes(16)),'site'=>$site,'profile'=>1,'completed_at'=>time()-60];$db->insertObject('#__nwm_backup_completions',$completion);
 $service->create($site,2,3600,true);$second=(int)$db->insertid();$service->run();check($db->setQuery("SELECT state FROM #__nwm_incidents WHERE site=".$site." AND code='backup_stale'")->loadResult()==='open','fresh first profile never hides a stale second profile');
 $completion->operation='provider-'.bin2hex(random_bytes(16));$completion->profile=2;$db->insertObject('#__nwm_backup_completions',$completion);$service->run();check($db->setQuery("SELECT state FROM #__nwm_incidents WHERE site=".$site." AND code='backup_stale'")->loadResult()==='recovered','all profiles freshly completed recover the deduplicated incident');
 $service->toggle($second,false);check((int)$db->setQuery('SELECT enabled FROM #__nwm_backup_schedules WHERE id='.$second)->loadResult()===0,'owner can pause recurrence without interrupting an existing job');
 $service->toggle($second,true);$db->setQuery('UPDATE #__nwm_backup_schedules SET actor='.(int)$reader->id.' WHERE id='.$second)->execute();$service->run();check($db->setQuery('SELECT state FROM #__nwm_backup_schedules WHERE id='.$second)->loadResult()==='revoked','recurrence rechecks current actor permissions');
 $op='provider-'.bin2hex(random_bytes(16));$row=(object)['operation'=>$op,'site'=>$site,'profile'=>3,'status'=>'uncertain','updated_at'=>time()];$db->insertObject('#__nwm_provider_backups',$row);
 $provider=new S\ProviderBackups($db,$admin,new S\GuidedMaintenance($db,$vault,$admin));$save=new ReflectionMethod($provider,'save');$old=time()-20000;
 $receipt=['operation'=>$op,'profile'=>3,'status'=>'complete','step'=>1,'progress'=>100,'completed_at'=>$old];rejects(fn()=>$save->invoke($provider,$op,[...$receipt,'profile'=>1]),'receipt for a different profile cannot prove backup readiness');$save->invoke($provider,$op,$receipt);$save->invoke($provider,$op,[...$receipt,'completed_at'=>time()]);
 check((int)$db->setQuery('SELECT completed_at FROM #__nwm_backup_completions WHERE operation='.$db->quote($op))->loadResult()===$old,'rereading an old completed backup cannot move its completion date forward');
 check(!$service->freshness($site,3,7200)['recent'],'old backup remains stale despite a fresh status read');
 $op2='provider-'.bin2hex(random_bytes(16));$row->operation=$op2;$db->insertObject('#__nwm_provider_backups',$row);$save->invoke($provider,$op2,[...$receipt,'operation'=>$op2,'completed_at'=>time()+3600]);
 check(!$db->setQuery('SELECT operation FROM #__nwm_backup_completions WHERE operation='.$db->quote($op2))->loadResult(),'future provider timestamps cannot prove backup freshness');
 echo json_encode(['passed'=>count($checks),'checks'=>$checks]);
}finally{
 foreach(['backup_schedules','backup_completions','provider_backups','jobs','incidents','incident_events','audit'] as $name)$db->setQuery('DELETE FROM #__nwm_'.$name.' WHERE site='.$site)->execute();
}
