<?php
/** Disposable database only. Never run against a hosting or customer Joomla. */
if(($argv[2]??'')!=='--allow-disposable-writes')exit(2);
$_SERVER['HTTP_HOST']='localhost';$_SERVER['SCRIPT_NAME']='/index.php';$_SERVER['REQUEST_URI']='/index.php';
define('_JEXEC',1);define('JPATH_BASE',realpath($argv[1]));
require JPATH_BASE.'/includes/defines.php';require JPATH_BASE.'/includes/framework.php';
use Joomla\CMS\Factory;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;
use Nicode\Component\NicodeWebMonitor\Administrator\Service\RequestBudget;
use Nicode\Component\NicodeConnector\Administrator\Service\Connection;
use Nicode\Component\NicodeConnector\Administrator\Service\CredentialVault;
$c=Factory::getContainer();$c->alias('session','session.cli')->alias(Joomla\Session\SessionInterface::class,'session.cli');
$app=$c->get(Joomla\CMS\Application\ConsoleApplication::class);Factory::$application=$app;
$app->createExtensionNamespaceMap();$app->bootComponent('com_nicodewebmonitor');$app->bootComponent('com_nicodeconnector');
$db=$c->get(DatabaseInterface::class);$budget=new RequestBudget($db,'central',$app->get('secret'));
if(($argv[3]??'')==='worker'){
    $accepted=0;for($i=0;$i<20;$i++)if($budget->consume('pairing','192.0.2.250',(int)$argv[4])['ok'])$accepted++;
    echo json_encode(['accepted'=>$accepted]);exit;
}
$checks=[];
function check($ok,$name){global $checks;if(!$ok)throw new RuntimeException($name);$checks[]=$name;}
function rejects($fn,$name){try{$fn();}catch(Throwable){check(true,$name);return;}throw new RuntimeException($name);}
foreach(['central','connector'] as $owner)check((int)$db->setQuery('SELECT COUNT(*) FROM #__nwm_'.$owner.'_limits')->loadResult()===0,'empty disposable '.$owner.' budget');
$rows=$db->setQuery("SELECT extension_id,params,enabled FROM #__extensions WHERE (type='component' AND element='com_nicodeconnector') OR (type='plugin' AND folder='system' AND element='nicodewebmonitor')")->loadAssocList();
$admin=new User((int)$db->setQuery('SELECT user_id FROM #__user_usergroup_map WHERE group_id=8')->loadResult());
$clock=intdiv(time(),60)*60+1;$trigger=$db->quoteName($db->getPrefix().'nwm_security_revoke');
$storage=sys_get_temp_dir().'/nwm-security-'.bin2hex(random_bytes(8));mkdir($storage,0700);
$ownerBytes='{"owner":"core:security-uncertain"}';file_put_contents($storage.'/owner.json',$ownerBytes);
$testSite=0;
try{
    $vault=new Nicode\Component\NicodeWebMonitor\Administrator\Service\CredentialVault($app->get('secret'));
    $uuid='c3c6d3e1-f65b-4000-8000-'.bin2hex(random_bytes(6));$inventory=bin2hex(random_bytes(32));$extension=bin2hex(random_bytes(32));
    $site=(object)['site_id'=>$uuid,'label'=>'Disposable security','base_url'=>'https://example.invalid','address'=>'93.184.216.34','credential'=>$vault->seal($uuid,$inventory)];
    $db->insertObject('#__nwm_sites',$site,'id');$testSite=(int)$site->id;
    $db->setQuery('INSERT INTO #__nwm_update_credentials (site,credential) VALUES ('.$testSite.','.$db->quote($vault->seal($uuid.':update',$extension)).')')->execute();
    $backups=new Nicode\Component\NicodeWebMonitor\Administrator\Service\BackupCoordinator($db,$vault,$admin);
    rejects(fn()=>$backups->enroll($testSite,$extension),'Central refuses to reuse an extension credential for backups');
    check(!(int)$db->setQuery('SELECT COUNT(*) FROM #__nwm_backup_credentials WHERE site='.$testSite)->loadResult(),'rejected cross-purpose enrollment saves no credential');
    for($i=0;$i<30;$i++)check($budget->consume('pairing','192.0.2.1',$clock)['ok'],'pairing address allowance '.$i);
    $denied=$budget->consume('pairing','192.0.2.1',$clock);
    check(!$denied['ok']&&$denied['retry_after']===59,'address budget stops with bounded retry time');
    check($budget->consume('pairing','192.0.2.1',$clock+60)['ok'],'next window replenishes budget');
    for($i=0;$i<30;$i++)$budget->consume('pairing','192.0.2.1',$clock);
    check(!$budget->consume('pairing','192.0.2.1',$clock+60)['ok'],'late old-window request cannot reset a newer counter');
    $db->setQuery('DELETE FROM #__nwm_central_limits')->execute();$accepted=0;
    for($i=0;$i<500;$i++)if($budget->consume('pairing','198.51.'.intdiv($i,256).'.'.($i%256),$clock)['ok'])$accepted++;
    check($accepted===240,'global budget bounds distributed addresses');
    check((int)$db->setQuery('SELECT COUNT(*) FROM #__nwm_central_limits')->loadResult()<=257,'address churn cannot grow storage without bound');
    rejects(fn()=>$budget->consume('visitor-controlled-scope','192.0.2.1'),'unknown scope rejected');
    $db->setQuery('DELETE FROM #__nwm_central_limits')->execute();$workers=[];
    for($i=0;$i<5;$i++){
        $process=proc_open([PHP_BINARY,__FILE__,JPATH_BASE,'--allow-disposable-writes','worker',(string)$clock],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
        if(!is_resource($process))throw new RuntimeException('Cannot start disposable worker');
        fclose($pipes[0]);$workers[]=[$process,$pipes];
    }
    $accepted=0;
    foreach($workers as [$process,$pipes]){
        $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
        if(proc_close($process)!==0)throw new RuntimeException('Disposable concurrency worker failed');
        $accepted+=json_decode($out,true,8,JSON_THROW_ON_ERROR)['accepted'];
    }
    check($accepted>0&&$accepted<=30,'five PHP processes cannot exceed the shared address budget');
    $db->setQuery('CREATE TEMPORARY TABLE #__nwm_central_limits (broken int)')->execute();
    try{rejects(fn()=>$budget->consume('pairing','192.0.2.1',$clock),'budget database failure never returns permission');}
    finally{$db->setQuery('DROP TEMPORARY TABLE #__nwm_central_limits')->execute();}

    $where="type='plugin' AND folder='system' AND element='nicodewebmonitor'";
    $component="type='component' AND element='com_nicodeconnector'";
    $plugin=new Registry($db->setQuery('SELECT params FROM #__extensions WHERE '.$where)->loadResult());
    // A clean package has no paired identity yet. Exercise revocation with a valid
    // enrollment rather than failing the request's identity check before auth.
    $plugin->set('site_id','93f16d45-8ed7-4f93-989b-28216a0d4328');
    $tokens=[];foreach(\Nicode\Component\NicodeConnector\Administrator\Service\CapabilityPolicy::hashFields() as $key){$tokens[$key]=bin2hex(random_bytes(32));$plugin->set($key,hash('sha256',$tokens[$key]));}
    $plugin->set('maintenance_storage',$storage);
    $db->setQuery('UPDATE #__extensions SET params='.$db->quote($plugin->toString()).',enabled=1 WHERE '.$where)->execute();
    $params=new Registry(['connection_state'=>'pending','central_url'=>'https://example.invalid','pending_token'=>'synthetic-pending','inventory_sharing'=>['joomla'=>false]]);
    $db->setQuery('UPDATE #__extensions SET params='.$db->quote($params->toString()).' WHERE '.$component)->execute();
    $connection=new Connection($db,new CredentialVault($app->get('secret')));
    $connection->disconnect();
    check($connection->state()['state']==='disconnected'&&$connection->state()['maintenance_credentials']===count($tokens)-1,'inventory-only disconnection keeps emergency revocation available');
    $db->setQuery('UPDATE #__extensions SET params='.$db->quote($plugin->toString()).' WHERE '.$where)->execute();
    $db->setQuery('UPDATE #__extensions SET params='.$db->quote($params->toString()).' WHERE '.$component)->execute();
    $before=$db->setQuery('SELECT params FROM #__extensions WHERE '.$where)->loadResult();
    rejects(fn()=>$connection->revokeAll(new User(),true),'guest cannot revoke remote access');
    rejects(fn()=>$connection->revokeAll($admin,false),'server rejects missing confirmation');
    $blocked=clone $admin;$blocked->block=1;
    rejects(fn()=>$connection->revokeAll($blocked,true),'blocked administrator cannot revoke');
    check($before===$db->setQuery('SELECT params FROM #__extensions WHERE '.$where)->loadResult(),'rejected revocation leaves every credential unchanged');
    // Verify atomic rollback when the second database write fails.
    $db->getConnection()->query($db->replacePrefix('CREATE TRIGGER '.$trigger.' BEFORE UPDATE ON #__extensions FOR EACH ROW BEGIN IF NEW.element=\'com_nicodeconnector\' THEN SIGNAL SQLSTATE \'45000\' SET MESSAGE_TEXT=\'Disposable revocation failure\'; END IF; END'));
    try{rejects(fn()=>$connection->revokeAll($admin,true),'storage failure aborts revocation');}
    finally{$db->getConnection()->query('DROP TRIGGER IF EXISTS '.$trigger);}
    check($before===$db->setQuery('SELECT params FROM #__extensions WHERE '.$where)->loadResult(),'failed revocation rolls back all credential changes');
    $policy=$connection->sharing();$connection->revokeAll($admin,true);
    $after=new Registry($db->setQuery('SELECT params FROM #__extensions WHERE '.$where)->loadResult());
    foreach(array_keys($tokens) as $key)check($after->get($key,'')==='','emergency revocation removes '.$key);
    $providerCalls=0;$control=new \Nicode\Plugin\System\NicodeWebMonitor\Transport\ControlEndpoint($after->toArray());
    foreach(['clonesource'=>['clone_source_options','clone_source_token_hash'],'clonetarget'=>['clone_target_options','clone_target_token_hash']] as $cap=>[$action,$field]){
        $reply=$control->handle(['HTTPS'=>'on','REQUEST_METHOD'=>'GET','HTTP_AUTHORIZATION'=>'Bearer '.$tokens[$field]],['site_id'=>$after->get('site_id',''),'action'=>$action],'',function()use(&$providerCalls){$providerCalls++;return [];});
        check($reply[0]===401,'revoked '.$cap.' credential is rejected at the installed control endpoint');
        rejects(fn()=>(new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeClone($db,$app->get('secret'),$cap,hash('sha256',$tokens[$field])))->handle($action,[]),'native '.$cap.' authority also rejects the old credential');
    }
    check($providerCalls===0,'revoked cloning requests never reach either provider');
    check($connection->state()['state']==='disconnected'&&$connection->state()['maintenance_credentials']===0,'all access scopes report disconnected');
    check($connection->sharing()===$policy,'revocation preserves the local disclosure policy');
    check($after->get('maintenance_storage')===$storage&&file_get_contents($storage.'/owner.json')===$ownerBytes,'uncertain maintenance owner and storage are not removed');
    check(!str_contains($db->setQuery('SELECT params FROM #__extensions WHERE '.$component)->loadResult(),'pending_token'),'pending credential is removed');
    $db->setQuery('UPDATE #__extensions SET params='.$db->quote($plugin->toString()).' WHERE '.$where)->execute();
    require __DIR__.'/../extensions/com_nicodeconnector/script.php';
    (new Com_NicodeconnectorInstallerScript())->uninstall(null);
    $removed=new Registry($db->setQuery('SELECT params FROM #__extensions WHERE '.$where)->loadResult());
    foreach(array_keys($tokens) as $key)check($removed->get($key,'')==='','connector removal callback revokes '.$key);
    echo json_encode(['passed'=>count($checks),'checks'=>$checks],JSON_PRETTY_PRINT).PHP_EOL;
}finally{
    $db->getConnection()->query('DROP TRIGGER IF EXISTS '.$trigger);
    foreach(['central','connector'] as $owner)$db->setQuery('DELETE FROM #__nwm_'.$owner.'_limits')->execute();
    if($testSite){foreach(['update_credentials','backup_credentials','sites'] as $table)$db->setQuery('DELETE FROM #__nwm_'.$table.' WHERE '.($table==='sites'?'id':'site').'='.$testSite)->execute();}
    foreach($rows as $row)$db->setQuery('UPDATE #__extensions SET params='.$db->quote($row['params']).',enabled='.(int)$row['enabled'].' WHERE extension_id='.(int)$row['extension_id'])->execute();
    unlink($storage.'/owner.json');rmdir($storage);
}
