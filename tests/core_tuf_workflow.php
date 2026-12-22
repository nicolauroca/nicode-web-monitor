<?php
declare(strict_types=1);
/** Official TUF -> real package -> installed queue/CLI -> independent verification. Disposable only. */
if(PHP_SAPI!=='cli'||count($argv)!==5||$argv[4]!=='--allow-disposable-writes'
    ||!is_file($argv[1].'/.nwm-disposable-core')||!is_file($argv[3])||file_exists($argv[2]))exit(2);
$_SERVER['HTTP_HOST']='localhost';$_SERVER['SCRIPT_NAME']='/cli/joomla.php';$_SERVER['REQUEST_URI']='/cli/joomla.php';$_SERVER['HTTPS']='on';
define('_JEXEC',1);define('JPATH_BASE',realpath($argv[1]));require JPATH_BASE.'/includes/defines.php';require JPATH_BASE.'/includes/framework.php';
use Joomla\CMS\Factory;use Joomla\Database\DatabaseInterface;use Nicode\Plugin\System\NicodeWebMonitor\Maintenance as M;
$qaContainer=Factory::getContainer();$qaContainer->alias('session','session.cli')->alias(Joomla\Session\SessionInterface::class,'session.cli');$qaApp=$qaContainer->get(Joomla\CMS\Application\ConsoleApplication::class);Factory::$application=$qaApp;$qaApp->createExtensionNamespaceMap();$qaApp->bootComponent('com_nicodeconnector');$qaApp->bootPlugin('nicodewebmonitor','system');$qaDb=$qaContainer->get(DatabaseInterface::class);if((int)$qaDb->setQuery('SELECT @@port')->loadResult()!==3308)exit(2);
$qaOutput=$argv[2];if(!mkdir($qaOutput,0700))throw new RuntimeException('Fresh private output required');Nicode\Plugin\System\NicodeWebMonitor\Transport\BackupEndpoint::privateDirectory($qaOutput,JPATH_ROOT);
foreach(['updates','gate'] as $qaPart)if(!mkdir($qaOutput.'/'.$qaPart,0700))throw new RuntimeException('Private directory unavailable');
$qaWhere="type='plugin' AND folder='system' AND element='nicodewebmonitor'";$qaOriginal=$qaDb->setQuery('SELECT params,enabled FROM #__extensions WHERE '.$qaWhere)->loadAssoc();$qaConfiguration=JPATH_CONFIGURATION.'/configuration.php';$qaConfigBefore=file_get_contents($qaConfiguration);file_put_contents($qaOutput.'/original-config.php',$qaConfigBefore);file_put_contents($qaOutput.'/original-params.json',json_encode($qaOriginal,JSON_THROW_ON_ERROR));
$qaRoot=new Joomla\CMS\User\User((int)$qaDb->setQuery('SELECT user_id FROM #__user_usergroup_map WHERE group_id=8 ORDER BY user_id')->loadResult());if(!$qaRoot->authorise('core.admin')||$qaRoot->block||$qaRoot->requireReset)throw new RuntimeException('Active disposable Root required');$qaApp->loadIdentity($qaRoot);
$qaSettings=['site_id'=>'f1bd23d5-bc46-4e31-b420-7c74d40b5a11','core_token_hash'=>hash('sha256',bin2hex(random_bytes(32))),'maintenance_runner'=>(int)$qaRoot->id,'maintenance_window_until'=>time()+900,'writers_stopped'=>true,'recovery_verified'=>true,'update_storage'=>$qaOutput.'/updates','maintenance_storage'=>$qaOutput.'/gate'];
$qaChecks=[];$qaQueued=false;$qaVerified=false;$qaArmedHash='';
function check(bool $ok,string $label):void{global $qaChecks;if(!$ok)throw new RuntimeException($label);$qaChecks[]=$label;}
function installedWorker():array{global $qaOutput;$process=proc_open([PHP_BINARY,JPATH_ADMINISTRATOR.'/components/com_nicodeconnector/cli/maintenance.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true,'create_no_window'=>true]);if(!is_resource($process))throw new RuntimeException('Installed worker unavailable');fclose($pipes[0]);$result=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($process);if($code!==0){file_put_contents($qaOutput.'/worker-failure.log',$result."\n".$error);throw new RuntimeException('Installed worker failed; private diagnostic saved');}return json_decode($result,true,64,JSON_THROW_ON_ERROR);}
try{
 $qaDb->setQuery('UPDATE #__extensions SET enabled=1,params='.$qaDb->quote(json_encode($qaSettings,JSON_THROW_ON_ERROR)).' WHERE '.$qaWhere)->execute();
 M\SafeConfiguration::apply($qaConfiguration,Factory::getConfig(),hash_file('sha256',$qaConfiguration),['offline'=>true]);$qaArmedHash=hash_file('sha256',$qaConfiguration);
 $qaProvider=new M\CoreProvider($qaDb,$qaSettings,new Nicode\Plugin\System\NicodeWebMonitor\Connection\SafeHttp($argv[3]));$qaOffers=$qaProvider->offers();check(count($qaOffers)>0,'installed service discovers an actual official TUF core offer');$qaOffer=$qaOffers[0];check($qaOffer['hash_algorithm']==='sha512'&&count($qaOffer['download_sources'])>=1,'official signed target supplies checksum, size and download sources');
 $qaPrepared=$qaProvider->prepare($qaOffer['from'],$qaOffer['to'],true);$qaOp=$qaPrepared['operation'];$qaPackage=$qaSettings['update_storage'].'/core/'.$qaOp.'/package.zip';
 check($qaPrepared['status']==='prepared'&&is_file($qaPackage),'installed service downloads and prepares the official signed package');
 check(filesize($qaPackage)===$qaOffer['expected_bytes']&&hash_equals($qaOffer['expected_hash'],hash_file($qaOffer['hash_algorithm'],$qaPackage)),'downloaded bytes match the authenticated target length and digest');
 check(M\InstalledCore::inspect()['runtime_version']===$qaOffer['from'],'metadata and package preparation do not replace Joomla');
 $qaGate=new M\MaintenanceGate($qaSettings['maintenance_storage'],JPATH_ROOT);$qaDispatch=new M\CoreDispatch($qaSettings['update_storage'],$qaGate,JPATH_ROOT);$qaHash=M\CorePlan::hash($qaPrepared['plan']);$qaQueued=true;$qaQueuedReceipt=$qaDispatch->handle($qaOp,true,true,$qaHash);
 check($qaQueuedReceipt['status']==='queued'&&M\InstalledCore::inspect()['runtime_version']===$qaOffer['from'],'exact plan confirmation only creates the durable queue');
 $qaFirst=installedWorker();$qaFirstStatus=array_values(array_filter($qaFirst['operations']??[],static fn($r)=>$r['operation']===$qaOp))[0]['status']??'';check($qaFirstStatus==='uncertain','installed CLI performs native effects once and leaves fresh-process verification');
 $qaReceipt=$qaSettings['update_storage'].'/core/'.$qaOp.'/journal/op-'.$qaOp.'/returned.json';$qaReturned=file_get_contents($qaReceipt);
 check($qaDispatch->handle($qaOp,true,true,$qaHash)['status']==='uncertain'&&file_get_contents($qaReceipt)===$qaReturned,'repeated dispatch cannot repeat installation');
 $qaSecond=installedWorker();$qaSecondStatus=array_values(array_filter($qaSecond['operations']??[],static fn($r)=>$r['operation']===$qaOp))[0]['status']??'';check($qaSecondStatus==='verified','another installed CLI process verifies the updated Joomla');$qaVerified=true;
 $qaFinal=$qaDispatch->handle($qaOp,false,false);check($qaFinal['observed']['runtime_version']===$qaOffer['to']&&$qaFinal['observed']['schema_errors']===0,'fresh runtime, manifest, database and native schema agree');check($qaGate->currentOwner()===null,'verified operation releases only its own maintenance reservation');
 check(hash_equals($qaArmedHash,hash_file('sha256',$qaConfiguration)),'native update preserved the fixture configuration before restoration');
 echo json_encode(['passed'=>count($qaChecks),'checks'=>$qaChecks,'from'=>$qaOffer['from'],'to'=>$qaOffer['to'],'official_tuf'=>true,'native_core_updated'=>true],JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT),"\n";
}finally{
 // Keep recovery authority and journals if an actual native effect is unresolved.
 if(!$qaQueued||$qaVerified){$qaDb->setQuery('UPDATE #__extensions SET params='.$qaDb->quote($qaOriginal['params']).',enabled='.(int)$qaOriginal['enabled'].' WHERE '.$qaWhere)->execute();if($qaArmedHash!==''&&hash_equals($qaArmedHash,hash_file('sha256',$qaConfiguration)))file_put_contents($qaConfiguration,$qaConfigBefore);}
}
