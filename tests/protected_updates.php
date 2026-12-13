<?php
/** Native Joomla DB/ACL, simulated providers. No installer or public network requests. */
if(($argv[2]??'')!=='--allow-disposable-writes')exit(2);
$_SERVER['HTTP_HOST']='localhost';$_SERVER['REQUEST_URI']='/cli';define('_JEXEC',1);define('JPATH_BASE',realpath($argv[1]));require JPATH_BASE.'/includes/defines.php';require JPATH_BASE.'/includes/framework.php';
use Joomla\CMS\Factory;use Joomla\CMS\User\User;use Joomla\Database\DatabaseInterface;use Nicode\Component\NicodeWebMonitor\Administrator\Service as S;
$c=Factory::getContainer();$c->alias('session','session.cli')->alias(Joomla\Session\SessionInterface::class,'session.cli');$app=$c->get(Joomla\CMS\Application\ConsoleApplication::class);Factory::$application=$app;$app->createExtensionNamespaceMap();$app->bootComponent('com_nicodewebmonitor');$app->bootPlugin('nicodewebmonitor','system');$db=$c->get(DatabaseInterface::class);
$f=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);$site=(int)$f['site'];$admin=new User((int)$db->setQuery('SELECT user_id FROM #__user_usergroup_map WHERE group_id=8')->loadResult());$reader=new User((int)$f['users']['reader']['id']);$vault=new S\CredentialVault($app->get('secret'));$checks=[];
function check($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks[]=$label;}
function rejects(Closure $f,$label){try{$f();}catch(Throwable){check(true,$label);return;}throw new RuntimeException($label);}
$identity=$db->setQuery('SELECT site_id FROM #__nwm_sites WHERE id='.$site)->loadResult();$pages=new S\PageChecks($db,$admin);$store=new S\InventoryStore($db);
$inventory=(new Nicode\Plugin\System\NicodeWebMonitor\Inventory\Collector($db,JVERSION,[]))->collect();$inventory['capabilities']['page_checks']=true;$store->save($site,$inventory);
$page=$pages->save($site,0,['label'=>'Protected update fixture','path'=>'/public','marker'=>'','maximum_ms'=>1000,'interval_seconds'=>900,'enabled'=>true],true);
$definition=$pages->definitions($site)[0];$policy=['backup_mode'=>'before_each','profile'=>1,'maximum_age'=>3600,'page_checks'=>true];$operation='shared-protected-operation';
try{
 foreach(['update','core'] as $kind){
  $effects=0;$starts=0;$reads=0;$steps=0;$technical=false;$lost=true;
  $backup=function($target,$action,$fields)use(&$starts,&$reads,&$steps,$db,$kind){
   $id=$fields['operation'];
   if($action==='backup_start'){
    $starts++;check($db->setQuery('SELECT kind FROM #__nwm_operation_protection WHERE backup_operation='.$db->quote($id))->loadResult()===$kind&&(int)$db->setQuery('SELECT @@in_transaction')->loadResult()===0,$kind.': exact backup binding committed before POST');
    throw new RuntimeException('Lost response');
   }
   if($action==='backup_status'){$reads++;return ['operation'=>$id,'profile'=>1,'status'=>'running','step'=>1,'progress'=>20];}
   $steps++;return ['operation'=>$id,'profile'=>1,'status'=>'complete','step'=>2,'progress'=>100,'completed_at'=>time()];
  };
  $guard=new S\MaintenanceProtection($db,$vault,$admin,$backup,kind:$kind);$guard->save($site,$policy,true);
  $plan=['extension_id'=>10,'from'=>$kind==='core'?'6.2.0':'1.0','to'=>$kind==='core'?'6.2.1':'1.1','package_sha256'=>str_repeat('a',64)];
  $raw=['status'=>'prepared','plan'=>$plan,'review'=>['hash'=>str_repeat('b',64),'expires_at'=>time()+600,'offline'=>true,'maintenance_available'=>true,'identity'=>['type'=>'plugin','element'=>'example','folder'=>'system','client_id'=>0],'targets'=>[]]];
  $transport=function(...$args)use(&$effects,&$technical,&$lost,$raw,$kind,$plan,$db,$operation){
   if($args[7]??false)return ['ok'=>true,'receipt'=>$raw];
   if($args[5]){
    $effects++;$table=$kind==='core'?'#__nwm_core_update_operations':'#__nwm_update_operations';check($db->setQuery('SELECT status FROM '.$table.' WHERE operation='.$db->quote($operation))->loadResult()==='uncertain',$kind.': update uncertainty persisted before dispatch');
    check($args[8]===($kind==='core'?S\CorePlan::hash($plan):$raw['review']['hash']),$kind.': provider receives original provider hash, not local approval');
    if($lost){$lost=false;throw new RuntimeException('Lost acknowledgement');}
   }
   return ['ok'=>true,'receipt'=>['status'=>$kind==='core'?($technical?'verified':'queued'):'updated','plan'=>$plan]];
  };
  $class=$kind==='core'?S\CoreUpdateCoordinator::class:S\UpdateCoordinator::class;$updater=new $class($db,$vault,$admin,$transport,$guard);$updater->enroll($site,bin2hex(random_bytes(32)));
  if($kind==='core')$updater->begin($site,$operation,true,$plan,time()+600);else{$updater->begin($site,$operation,true);$updater->run($operation,false,false,true);}
  $protected=new S\ProtectedUpdate($db,$vault,$admin,$kind,$guard);$approval=$updater->approvalHash($operation);
  $execute=fn($hash)=>$kind==='core'?$updater->run($operation,true,true,$hash):$updater->run($operation,true,true,false,$hash);
  check(!$execute($approval)['ok']&&$effects===0,$kind.': required backup blocks direct execution');
  rejects(fn()=>$protected->progress($operation,$approval,false),$kind.': backup progression requires separate confirmation');
  rejects(fn()=>$protected->progress($operation,str_repeat('0',64),true),$kind.': forged approval cannot even start a backup');
  $guard->save($site,[...$policy,'backup_mode'=>'manual','profile'=>0],true);check(!$execute($approval)['ok']&&$effects===0,$kind.': changed policy cannot reuse old confirmation');$guard->save($site,$policy,true);
  if($kind==='core'){
   $until=(int)$guard->state($operation)['expires_at'];$db->setQuery("UPDATE #__nwm_operation_protection SET expires_at=".(time()-1)." WHERE kind='core' AND operation=".$db->quote($operation))->execute();
   rejects(fn()=>$protected->progress($operation,$approval,true),'core: expired preparation blocks backup before effects');check($starts===0,'core: no backup started for expired plan');$db->setQuery("UPDATE #__nwm_operation_protection SET expires_at=".$until." WHERE kind='core' AND operation=".$db->quote($operation))->execute();
  }
  check($protected->progress($operation,$approval,true)==='backup_reserved'&&$starts===0,$kind.': first action only reserves the exact copy');
  check($protected->progress($operation,$approval,true)==='backup_uncertain'&&$starts===1,$kind.': lost start cannot release update');
  $protected->progress($operation,$approval,true);check($starts===1&&$reads===1,$kind.': uncertainty reads same backup without repeating start');
  $protected->progress($operation,$approval,true);check($steps===1&&$guard->readiness($operation)==='ready',$kind.': exact completed copy permits separate install confirmation');
  check(!$execute(str_repeat('f',64))['ok']&&$effects===0,$kind.': backup success cannot substitute for exact installation approval');
  check(!$execute($approval)['ok']&&$effects===1,$kind.': lost install acknowledgement stays uncertain');$execute($approval);check($effects===1,$kind.': uncertain install is never replayed');
  if($kind==='core'){$updater->run($operation);$technical=true;}
  $result=$updater->run($operation);check(($result['post_checks']??'')!=='passed',$kind.': technical success does not prove public pages');
  $stamp=(int)$guard->state($operation)['verified_at'];check($stamp>0,$kind.': technical verification clock is durable');
  $observation=(object)['site'=>$site,'check_id'=>$page,'config_hash'=>S\DeploymentPlan::hash($definition),'site_identity'=>$identity,'observed_at'=>$stamp,'state'=>'passed','detail'=>'http_ok','http_status'=>200,'duration_ms'=>1];$db->insertObject('#__nwm_page_observations',$observation);
  check(($updater->run($operation)['post_checks']??'')!=='passed',$kind.': even same-second old observation cannot prove post-install health');
  $observation->observed_at=$stamp+1;$db->insertObject('#__nwm_page_observations',$observation);check(($updater->run($operation)['post_checks']??'')==='passed',$kind.': later exact public observation completes the protection');
  $updater->run($operation);check((int)$guard->state($operation)['verified_at']===$stamp,$kind.': repeated status reads do not rejuvenate verification time');
  rejects(fn()=>(new S\ProtectedUpdate($db,$vault,$reader,$kind))->view($operation),$kind.': inventory-only user cannot inspect protected maintenance');
 }
 check((int)$db->setQuery('SELECT COUNT(*) FROM #__nwm_operation_protection WHERE operation='.$db->quote($operation))->loadResult()===2,'same operation text remains independent between core and extensions');
 echo json_encode(['passed'=>count($checks),'checks'=>$checks,'provider_runtime_tested'=>false],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE),"\n";
}finally{
 foreach(['operation_protection','maintenance_policies','page_checks','page_observations','provider_backups','backup_completions','inventory','audit','update_operations','core_update_operations','maintenance_events'] as $table)$db->setQuery('DELETE FROM #__nwm_'.$table.' WHERE site='.$site)->execute();
}
