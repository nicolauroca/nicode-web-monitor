<?php
/** Native DB/ACL and artifact leases; effects simulated, no outbound requests. */
if(($argv[2]??'')!=='--allow-disposable-writes')exit(2);
$_SERVER['HTTP_HOST']='localhost';$_SERVER['REQUEST_URI']='/cli';$_SERVER['HTTPS']='on';
define('_JEXEC',1);define('JPATH_BASE',realpath($argv[1]));require JPATH_BASE.'/includes/defines.php';require JPATH_BASE.'/includes/framework.php';
use Joomla\CMS\Factory;use Joomla\CMS\User\User;use Joomla\Database\DatabaseInterface;use Nicode\Component\NicodeWebMonitor\Administrator\Service as S;
$c=Factory::getContainer();$c->alias('session','session.cli')->alias(Joomla\Session\SessionInterface::class,'session.cli');$app=$c->get(Joomla\CMS\Application\ConsoleApplication::class);Factory::$application=$app;$app->createExtensionNamespaceMap();$app->bootComponent('com_nicodewebmonitor');$db=$c->get(DatabaseInterface::class);
$fixture=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);$admin=new User((int)$db->setQuery('SELECT user_id FROM #__user_usergroup_map WHERE group_id=8')->loadResult());$reader=new User((int)$fixture['users']['reader']['id']);$site=(int)$fixture['site'];$vault=new S\CredentialVault($app->get('secret'));$registry=new S\SiteRegistry($db,$vault,$admin);
$root=sys_get_temp_dir().'/nwm-campaign-'.bin2hex(random_bytes(6));mkdir($root,0700);$store=new S\ArtifactStore($db,$app->get('secret'),$root.'/artifacts');$package=$root.'/package.zip';$z=new ZipArchive();$z->open($package,ZipArchive::CREATE);$z->addFromString('nwmdeployqa.xml','<extension type="plugin" group="system"><name>Deployment QA</name><version>1.0.0</version><files><filename plugin="nwmdeployqa">nwmdeployqa.php</filename></files></extension>');$z->addFromString('nwmdeployqa.php','<?php defined("_JEXEC") or die;');$z->close();
$profile=['joomla_min'=>'6.0.0','joomla_max'=>'6.3.0','php_min'=>'8.3.0','php_max'=>'8.6.0','mysql_min'=>'8.0.13','mariadb_min'=>'10.4.0','php_extensions'=>[],'dependencies'=>[],'conflicts'=>[],'evidence'=>'https://vendor.example.invalid/compatibility'];$checks=[];$sites=[];$campaignIds=[];$artifact=null;
function check($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks[]=$label;}
function rejects(Closure $f,$label){try{$f();}catch(Throwable){check(true,$label);return;}throw new RuntimeException($label);}
try{
 rejects(fn()=>$store->add($reader,$package,'QA',$profile,true),'ordinary operator cannot approve executable code');
 rejects(fn()=>$store->add($admin,$package,'QA',$profile,false),'root approval requires explicit confirmation');
 $artifact=$store->add($admin,$package,'QA package',$profile,true);check(!str_contains($store->path($artifact),JPATH_ROOT),'approved bytes remain outside the web root');
 $record=$store->get($artifact);$report=json_decode($record['report'],true);$env=['joomla'=>'6.2.0','php'=>'8.5.8','database_vendor'=>'mariadb','database'=>'10.4.28','php_extensions'=>[],'schema_errors'=>0,'free_bytes'=>1073741824];
 $other=$registry->add('Other deployment target','https://other.example.invalid','93.184.216.34','12345678-1234-4123-8123-'.bin2hex(random_bytes(6)),bin2hex(random_bytes(32)));$sites[]=$other;
 $remote=[];$queueCalls=0;$download=null;$lost=false;$blockedOther=true;$cancelLost=false;$unreachable=false;
 $transport=function($id,$action,$fields,$write,$archive)use(&$remote,&$queueCalls,&$download,&$lost,&$blockedOther,&$cancelLost,&$unreachable,$site,$other,$report,$profile,$env,$db,$store,$record){
   $op=$fields['operation'];
   if($action==='deploy_prepare'){
     if($unreachable&&$id===$site)throw new RuntimeException('Target unavailable');
     parse_str(parse_url($fields['url'],PHP_URL_QUERY),$query);$opened=$store->download(['HTTPS'=>'on','REQUEST_METHOD'=>'GET','HTTP_AUTHORIZATION'=>'Bearer '.$fields['download_token']],$query);try{check(hash('sha256',stream_get_contents($opened['file']))===$record['sha256'],'active per-target lease serves exact approved archive during preparation');}finally{fclose($opened['file']);}
     $observed=$id===$other&&$blockedOther?[...$env,'php'=>'8.2.30']:$env;$plan=S\DeploymentPlan::build($report,$profile,$observed,[]);$result=['operation'=>$op,'status'=>$plan['blocked']?'blocked':'prepared','plan'=>$plan,'review_hash'=>S\DeploymentPlan::hash($plan),'expires_at'=>time()+900];$remote[$op]=$result;$download=$fields;return $result;
   }
   if($action==='deploy_queue'){
     check($db->setQuery('SELECT state FROM #__nwm_deployment_targets WHERE operation='.$db->quote($op))->loadResult()==='queueing','queue uncertainty is durable before possible remote effects');
     $queueCalls++;$remote[$op]['status']='queued';if($lost){$lost=false;throw new RuntimeException('Lost queue acknowledgement');}return $remote[$op];
   }
   if($action==='deploy_cancel'){if($cancelLost)throw new RuntimeException('Lost cancellation acknowledgement');$remote[$op]['status']='cancelled';}return $remote[$op]??['operation'=>$op,'status'=>'unknown'];
 };
 $service=new S\DeploymentCampaigns($db,$vault,$admin,$store,$transport);
 rejects(fn()=>$service->create($artifact,[$site],$site,false,'https://central.example.invalid'),'site selection needs confirmation');
 rejects(fn()=>$service->create($artifact,[$site],$other,true,'https://central.example.invalid'),'pilot must belong to selected sites');
 rejects(fn()=>(new S\DeploymentCampaigns($db,$vault,$reader,$store,$transport))->create($artifact,[$site],$site,true,'https://central.example.invalid'),'site view never implies deployment permission');
 $id=$service->create($artifact,[$site,$other],$site,true,'https://central.example.invalid');$campaignIds[]=$id;
 $later=$registry->add('Later enrollment','https://later.example.invalid','93.184.216.34','12345678-1234-4123-8123-'.bin2hex(random_bytes(6)),bin2hex(random_bytes(32)));$sites[]=$later;
 check(count($service->get($id)['targets'])===2,'newly enrolled sites never enter an existing all-sites snapshot');
 $service->tick($id);$first=$service->get($id);$oldHash=$service->fingerprint($first);$service->tick($id);$review=$service->get($id);
 check(array_count_values(array_column($review['targets'],'state'))===['ready'=>1,'blocked'=>1],'compatible and incompatible destinations get independent reviews');
 check($queueCalls===0,'preparing every site has no installation or queue effect');
 rejects(fn()=>$service->approve($id,$oldHash,true),'changed destination review invalidates stale form');
 rejects(fn()=>$service->approve($id,$service->fingerprint($review),false),'review approval needs new confirmation');
 parse_str(parse_url($download['url'],PHP_URL_QUERY),$query);$server=['HTTPS'=>'on','REQUEST_METHOD'=>'GET','HTTP_AUTHORIZATION'=>'Bearer '.$download['download_token']];
 rejects(fn()=>$store->download([...$server,'HTTP_AUTHORIZATION'=>'Bearer '.str_repeat('0',64)],$query),'artifact lease rejects wrong credentials');
 rejects(fn()=>$store->download([...$server,'REQUEST_METHOD'=>'POST'],$query),'artifact lease has no write method');
 rejects(fn()=>$store->download($server,$query),'successful preparation closes the download lease immediately');
 check(!str_contains($db->setQuery('SELECT lease_hash FROM #__nwm_deployment_targets WHERE lease='.$db->quote($query['lease']))->loadResult(),$download['download_token']),'download bearer is stored only as a hash');
 $lost=true;$service->approve($id,$service->fingerprint($review),true);$service->tick($id);check($queueCalls===1&&$service->get($id)['targets'][0]['state']==='uncertain','lost queue response remains uncertain');
 $op=$review['targets'][0]['operation'];$remote[$op]['operation']='deploy-'.bin2hex(random_bytes(16));$service->tick($id);check($service->get($id)['targets'][0]['state']==='uncertain'&&$queueCalls===1,'receipt for another operation cannot confirm or replay this deployment');$remote[$op]['operation']=$op;
 $service->tick($id);check($queueCalls===1&&$service->get($id)['targets'][0]['state']==='queued','read reconciles queue without a second dispatch');
 $remote[$review['targets'][0]['operation']]['status']='verified';$service->tick($id);$service->tick($id);check($service->get($id)['state']==='pilot_review','verified metadata still waits for functional pilot confirmation');
 rejects(fn()=>$service->continue($id,false),'functional pilot review cannot be skipped');
 $service->continue($id,true);$service->tick($id);check($service->get($id)['state']==='complete'&&$queueCalls===1,'blocked site remains excluded from rollout');
 $blockedOther=false;$id2=$service->create($artifact,[$site,$other],$site,true,'https://central.example.invalid');$campaignIds[]=$id2;$service->tick($id2);$service->tick($id2);$r=$service->get($id2);$service->approve($id2,$service->fingerprint($r),true);$service->tick($id2);$remote[$r['targets'][0]['operation']]['status']='verified';$service->tick($id2);$service->tick($id2);check($queueCalls===2,'second ready site remains untouched before pilot functional review');
 $service->continue($id2,true);$service->tick($id2);check($queueCalls===3,'explicit pilot review releases the remaining approved plan');
 $cancelLost=true;$service->cancel($id2,true);check($service->get($id2)['state']==='cancelled'&&$service->get($id2)['targets'][1]['state']==='uncertain','lost cancellation preserves uncertain effects without undoing completed pilot');
 $remote[$r['targets'][1]['operation']]['status']='verified';$service->tick();check($service->get($id2)['targets'][1]['state']==='verified'&&$queueCalls===3,'cancelled campaign still reconciles possible completed effects by read only');
 $unreachable=true;$id3=$service->create($artifact,[$site,$other],$site,true,'https://central.example.invalid');$campaignIds[]=$id3;$service->tick($id3);$service->tick($id3);$states=array_column($service->get($id3)['targets'],'state');check($states===['uncertain','ready'],'unreachable pilot cannot starve independent compatibility reviews');$service->cancel($id3,true);
 $unreachable=false;$cancelLost=false;$id4=$service->create($artifact,[$site],$site,true,'https://central.example.invalid');$campaignIds[]=$id4;$service->tick($id4);$r4=$service->get($id4);$service->approve($id4,$service->fingerprint($r4),true);$service->tick($id4);$op4=$r4['targets'][0]['operation'];$remote[$op4]['status']='blocked';$service->tick($id4);$service->cancel($id4,true);check($remote[$op4]['status']==='cancelled'&&$service->get($id4)['targets'][0]['state']==='cancelled','cancelling a worker-blocked queue reaches Conector to release its shared gate');
 $db->setQuery('UPDATE #__nwm_deployment_targets SET lease_until='.(time()+60).' WHERE operation='.$db->quote($review['targets'][0]['operation']))->execute();
 rejects(fn()=>$store->retire($admin,$artifact,true),'live download leases prevent premature archive cleanup');
 $db->setQuery('UPDATE #__nwm_deployment_targets SET lease_until=0 WHERE deployment IN ('.implode(',',array_map($db->quote(...),$campaignIds)).')')->execute();
 check(S\CapabilityPolicy::get('deployments')['hash']==='deployment_token_hash','deployment has an independent credential and site ACL');
 $actions=array_column((new S\Audit($db))->recent($site,$admin),'action');check(in_array('deployment_selected',$actions,true)&&in_array('deployment_approved',$actions,true)&&in_array('deployment_verified',$actions,true),'site activity retains selection, approval and verified outcome without payloads');
 echo json_encode(['passed'=>count($checks),'checks'=>$checks]);
}finally{
 foreach($campaignIds as $id){$db->setQuery('DELETE FROM #__nwm_deployment_targets WHERE deployment='.$db->quote($id))->execute();$db->setQuery('DELETE FROM #__nwm_deployments WHERE id='.$db->quote($id))->execute();}
 foreach($sites as $id)$registry->remove($id);
 if($artifact){$path=$store->path($artifact);if(is_file($path))unlink($path);$db->setQuery('DELETE FROM #__nwm_artifacts WHERE id='.$db->quote($artifact))->execute();}
 if(is_file($root.'/artifacts/catalog.lock'))unlink($root.'/artifacts/catalog.lock');if(is_dir($root.'/artifacts'))rmdir($root.'/artifacts');unlink($package);rmdir($root);
}
