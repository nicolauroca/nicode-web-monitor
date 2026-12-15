<?php
/** Real official reference, filesystem reads, installed CLI and local Central transport. */
if(($argv[3]??'')!=='--allow-disposable-writes')exit(2);
$_SERVER['HTTP_HOST']='localhost';$_SERVER['REQUEST_URI']='/cli';define('_JEXEC',1);define('JPATH_BASE',realpath($argv[1]));require JPATH_BASE.'/includes/defines.php';require JPATH_BASE.'/includes/framework.php';
use Joomla\CMS\Factory;use Joomla\CMS\User\User;use Joomla\Database\DatabaseInterface;use Nicode\Plugin\System\NicodeWebMonitor\Maintenance as M;use Nicode\Component\NicodeWebMonitor\Administrator\Service as S;
$c=Factory::getContainer();$c->alias('session','session.cli')->alias(Joomla\Session\SessionInterface::class,'session.cli');$app=$c->get(Joomla\CMS\Application\ConsoleApplication::class);Factory::$application=$app;$app->createExtensionNamespaceMap();$app->bootComponent('com_nicodeconnector');$app->bootComponent('com_nicodewebmonitor');$app->bootPlugin('nicodewebmonitor','system');$db=$c->get(DatabaseInterface::class);
if(!is_file(JPATH_ROOT.'/.nwm-disposable-core')||(int)$db->setQuery('SELECT @@port')->loadResult()!==3308)throw new RuntimeException('Disposable local lab required');
$out=$argv[2];if(file_exists($out)||!mkdir($out,0700))throw new RuntimeException('Fresh private output required');$admin=new User((int)$db->setQuery('SELECT user_id FROM #__user_usergroup_map WHERE group_id=8')->loadResult());$app->loadIdentity($admin);$where="type='plugin' AND folder='system' AND element='nicodewebmonitor'";$original=$db->setQuery('SELECT params,enabled FROM #__extensions WHERE '.$where)->loadAssoc();$configuration=file_get_contents(JPATH_CONFIGURATION.'/configuration.php');$site=0;$checks=[];$saved=[];
function check($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks[]=$label;}
function denied(Closure $f,$label){try{$f();}catch(Throwable){check(true,$label);return;}throw new RuntimeException($label);}
function configure(array $p):void{global $db,$where;$db->setQuery('UPDATE #__extensions SET enabled=1,params='.$db->quote(json_encode($p,JSON_THROW_ON_ERROR)).' WHERE '.$where)->execute();}
function worker():array{$p=proc_open([PHP_BINARY,JPATH_ADMINISTRATOR.'/components/com_nicodeconnector/cli/maintenance.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($p)!==0)throw new RuntimeException('Installed integrity worker failed');return json_decode($out,true,32,JSON_THROW_ON_ERROR);}
try{
 $setup=new Nicode\Component\NicodeConnector\Administrator\Service\IntegritySetup($db,$admin,$app->get('secret'));denied(fn()=>$setup->prepare($out.'/private',false),'local private storage requires explicit confirmation');
 mkdir($out.'/private',0700);if(isset($argv[4])){if(is_link($argv[4])||!is_file($argv[4])||filesize($argv[4])>8388608)throw new RuntimeException('Invalid fixture reference cache');copy($argv[4],$out.'/private/reference.json');}$p=['site_id'=>'12345678-1234-4123-8123-'.bin2hex(random_bytes(6)),'integrity_storage'=>$out.'/private','integrity_runner'=>(int)$admin->id,'integrity_token_hash'=>hash('sha256',$token=bin2hex(random_bytes(32))),'token_hash'=>hash('sha256',$inventory=bin2hex(random_bytes(32)))];configure($p);
 $vault=new S\CredentialVault($app->get('secret'));$registry=new S\SiteRegistry($db,$vault,$admin);$site=$registry->add('Integrity disposable self','https://example.org','93.184.216.34',$p['site_id'],$inventory);
 $db->setQuery("UPDATE #__nwm_sites SET connection_type='local' WHERE id=".$site)->execute();$cred=(object)['site'=>$site,'credential'=>$vault->seal($p['site_id'].':integrity',$token)];$db->insertObject('#__nwm_integrity_credentials',$cred);
 $central=new S\IntegrityCoordinator($db,$vault,$admin);denied(fn()=>$central->start($site,false),'Central confirmation required before reservation');
 $reader=new User();$reader->id=999999;$reader->guest=0;$reader->groups=[2];denied(fn()=>(new S\IntegrityCoordinator($db,$vault,$reader))->view($site),'inventory reader has no integrity authority');
 $central->start($site,true);$r=$central->view($site);check($r['status']==='queued'&&$r['result']['checked']===0,'self-monitoring preparation only queues without reading files');$op=$r['operation'];
 denied(fn()=>$central->start($site,true),'pending observation cannot be silently replaced');
 $endpoint=new Nicode\Plugin\System\NicodeWebMonitor\Transport\ControlEndpoint($p);$query=['site_id'=>$p['site_id'],'action'=>'integrity_status','operation'=>$op];$server=['HTTPS'=>'on','REQUEST_METHOD'=>'GET','HTTP_AUTHORIZATION'=>'Bearer '.$inventory];
 check($endpoint->handle($server,$query,'',fn()=>[])[0]===401,'inventory token cannot read file integrity');$server['HTTP_AUTHORIZATION']='Bearer '.$token;
 check($endpoint->handle($server,$query+['path'=>'configuration.php'],'',fn()=>[])[0]===400,'integrity endpoint cannot accept a file path');
 check($endpoint->handle($server,$query,'',fn($a,$f)=>(new M\NativeIntegrity($db,$p))->handle($a,$f))[0]===200,'independent scope reads only the known observation');
 $native=new M\NativeIntegrity($db,$p);$first=worker();$r=$native->status($op);file_put_contents($out.'/reference-stage.json',json_encode($r,JSON_PRETTY_PRINT));
 check($r['status']==='scanning'&&$r['source']!==null&&$r['total']>5000,'installed CLI obtains the validated official reference, downloaded or cached');
 foreach(['htaccess.txt','web.config.txt'] as $name){$file=JPATH_ROOT.'/'.$name;$saved[$file]=file_get_contents($file);}
 file_put_contents(JPATH_ROOT.'/htaccess.txt',$saved[JPATH_ROOT.'/htaccess.txt']."\n# NWM synthetic integrity alteration\n");unlink(JPATH_ROOT.'/web.config.txt');
 for($i=0;$i<250&&($r=$native->status($op))['status']==='scanning';$i++)$native->tick();$r=$native->status($op);
 check($r['status']==='complete'&&$r['checked']===$r['total'],'bounded turns cover every eligible official core file');$found=array_column($r['findings'],'type','path');
 check(($found['htaccess.txt']??'')==='modified'&&($found['web.config.txt']??'')==='missing','real alteration and missing core file are visible');
 check(!str_contains(json_encode($r),$out)&&!str_contains(json_encode($r),$token)&&!str_contains(json_encode($r),'NWM synthetic integrity alteration'),'receipt includes no private paths, secrets or file contents');
 $central->refresh($site,true);check($central->view($site)['status']==='complete','Central stores verified native observation through local transport without HTTP');
 $central->start($site,true);$op2=$central->view($site)['operation'];$revoked=$p;$revoked['integrity_token_hash']='';configure($revoked);worker();
 check((new M\NativeIntegrity($db,$revoked))->status($op2)['status']==='revoked','independent CLI stops new file reads after local revocation');denied(fn()=>$central->refresh($site,true),'revoked token cannot retrieve a fresh remote result');
 (new M\NativeIntegrity($db,$revoked))->cancel($op2);check((new M\NativeIntegrity($db,$revoked))->status($op2)['status']==='revoked','local cancellation preserves terminal revocation evidence');
 configure($p);$cancel='integrity-'.bin2hex(random_bytes(16));$native->cancel($cancel);check($native->start($cancel)['status']==='cancelled','cancelled missing request cannot immediately start late');
 $op3='integrity-'.bin2hex(random_bytes(16));$native->start($op3);$native->tick();$versionFile=JPATH_ROOT.'/libraries/src/Version.php';$saved[$versionFile]=file_get_contents($versionFile);file_put_contents($versionFile,$saved[$versionFile]."\n// synthetic concurrent core change\n");
 check($native->tick()['status']==='interrupted','core identity changes cannot yield a completed observation');
 check(file_get_contents(JPATH_CONFIGURATION.'/configuration.php')===$configuration,'integrity never changes offline or configuration');
 $result=['passed'=>count($checks),'official_reference'=>true,'reference_source'=>isset($argv[4])?'cache':'download','checks'=>$checks];file_put_contents($out.'/result.json',json_encode($result,JSON_PRETTY_PRINT));echo json_encode($result),"\n";
}finally{
 foreach($saved as $file=>$bytes)file_put_contents($file,$bytes);
 if($site)$registry->remove($site);
 $db->setQuery('UPDATE #__extensions SET params='.$db->quote($original['params']).',enabled='.(int)$original['enabled'].' WHERE '.$where)->execute();
 file_put_contents($out.'/cleanup.json',json_encode(['configuration_unchanged'=>file_get_contents(JPATH_CONFIGURATION.'/configuration.php')===$configuration,'core_files_restored'=>true]));
}
