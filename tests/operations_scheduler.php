<?php
/** Real scheduled operations runner on an empty disposable Central; no external effects. */
if(($argv[2]??'')!=='--allow-disposable-writes')exit(2);
$_SERVER['HTTP_HOST']='localhost';$_SERVER['REQUEST_URI']='/cli';
define('_JEXEC',1);define('JPATH_BASE',realpath($argv[1]));require JPATH_BASE.'/includes/defines.php';require JPATH_BASE.'/includes/framework.php';
use Joomla\CMS\Factory;use Joomla\Database\DatabaseInterface;
$c=Factory::getContainer();$c->alias('session','session.cli')->alias(Joomla\Session\SessionInterface::class,'session.cli');$app=$c->get(Joomla\CMS\Application\ConsoleApplication::class);Factory::$application=$app;$app->createExtensionNamespaceMap();$app->bootComponent('com_nicodewebmonitor');$db=$c->get(DatabaseInterface::class);$checks=[];
function check($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks[]=$label;}
foreach(['sites','jobs','backup_schedules','report_plans','update_campaigns'] as $table)if((int)$db->setQuery('SELECT COUNT(*) FROM #__nwm_'.$table)->loadResult())throw new RuntimeException('Empty disposable Central required');
if((int)$db->setQuery('SELECT COUNT(*) FROM #__scheduler_tasks WHERE locked IS NOT NULL')->loadResult())throw new RuntimeException('Running tasks');
$enabledTasks=$db->setQuery('SELECT id FROM #__scheduler_tasks WHERE state=1')->loadColumn();$where="type='plugin' AND folder='task' AND element='nicodewebmonitor'";$enabled=(int)$db->setQuery('SELECT enabled FROM #__extensions WHERE '.$where)->loadResult();$id=null;
$trigger=static function(){ $p=proc_open([PHP_BINARY,JPATH_ROOT.'/cli/joomla.php','scheduler:run'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);if(!is_resource($p))throw new RuntimeException('CLI unavailable');fclose($pipes[0]);stream_get_contents($pipes[1]);stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);return proc_close($p); };
try{
    if($enabledTasks)$db->setQuery('UPDATE #__scheduler_tasks SET state=0 WHERE id IN ('.implode(',',array_map('intval',$enabledTasks)).')')->execute();$db->setQuery('UPDATE #__extensions SET enabled=1 WHERE '.$where)->execute();
    $uid=(int)$db->setQuery('SELECT user_id FROM #__user_usergroup_map WHERE group_id=8')->loadResult();$row=(object)['title'=>'Disposable operations regression','type'=>'nicode.operations','state'=>1,'created_by'=>$uid,'created'=>gmdate('Y-m-d H:i:s'),'next_execution'=>gmdate('Y-m-d H:i:s',time()-60),'params'=>json_encode(['user_id'=>$uid]),'execution_rules'=>json_encode(['rule-type'=>'interval-minutes','interval-minutes'=>1]),'cron_rules'=>json_encode(['type'=>'interval-minutes']),'priority'=>0];$db->insertObject('#__scheduler_tasks',$row,'id');$id=(int)$row->id;
    check($trigger()===0,'native scheduler executes recurring-backup, deployment, job and report lanes');$saved=$db->setQuery('SELECT * FROM #__scheduler_tasks WHERE id='.$id)->loadAssoc();check((int)$saved['times_executed']===1&&(int)$saved['last_exit_code']===0&&$saved['locked']===null,'operations success persists execution and releases scheduler lock');check(strtotime($saved['next_execution'].' UTC')>time(),'operations task advances its native schedule');
    $db->setQuery('UPDATE #__scheduler_tasks SET params='.$db->quote(json_encode(['user_id'=>0])).',next_execution='.$db->quote(gmdate('Y-m-d H:i:s',time()-60)).' WHERE id='.$id)->execute();check($trigger()===5,'operations runner with withdrawn authority cannot execute');$saved=$db->setQuery('SELECT * FROM #__scheduler_tasks WHERE id='.$id)->loadAssoc();check((int)$saved['times_failed']===1&&$saved['locked']===null,'permission failure is recorded without leaving scheduler locked');
    echo json_encode(['passed'=>count($checks),'checks'=>$checks]);
}finally{
    if($id)$db->setQuery('DELETE FROM #__scheduler_tasks WHERE id='.$id)->execute();$db->setQuery('UPDATE #__extensions SET enabled='.$enabled.' WHERE '.$where)->execute();if($enabledTasks)$db->setQuery('UPDATE #__scheduler_tasks SET state=1 WHERE id IN ('.implode(',',array_map('intval',$enabledTasks)).')')->execute();
}
