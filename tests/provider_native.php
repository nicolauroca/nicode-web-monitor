<?php
/** Disposable provider protocol and local account provisioning. Does not claim an Akeeba Pro runtime test. */
if(($argv[2]??'')!=='--allow-disposable-writes')exit(2);
$_SERVER['HTTP_HOST']='provider.example.invalid';$_SERVER['SCRIPT_NAME']='/index.php';$_SERVER['REQUEST_URI']='/index.php';$_SERVER['HTTPS']='on';
define('_JEXEC',1);define('JPATH_BASE',realpath($argv[1]));require JPATH_BASE.'/includes/defines.php';require JPATH_BASE.'/includes/framework.php';
use Joomla\CMS\Factory;use Joomla\CMS\User\User;use Joomla\Database\DatabaseInterface;
use Nicode\Plugin\System\NicodeWebMonitor\Maintenance as M;
$c=Factory::getContainer();$c->alias('session','session.cli')->alias(Joomla\Session\SessionInterface::class,'session.cli');$app=$c->get(Joomla\CMS\Application\ConsoleApplication::class);Factory::$application=$app;$app->createExtensionNamespaceMap();$app->bootComponent('com_nicodeconnector');$app->bootPlugin('nicodewebmonitor','system');$db=$c->get(DatabaseInterface::class);
$admin=new User((int)$db->setQuery('SELECT user_id FROM #__user_usergroup_map WHERE group_id=8')->loadResult());$app->loadIdentity($admin);$checks=[];
function check($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks[]=$label;}
function rejects(Closure $f,$label){try{$f();}catch(Throwable){check(true,$label);return;}throw new RuntimeException($label);}
if($db->setQuery("SELECT extension_id FROM #__extensions WHERE element='com_akeebabackup'")->loadResult())throw new RuntimeException('Provider must be absent in disposable lab');
$db->setQuery('CREATE TEMPORARY TABLE #__akeebabackup_profiles (id INT PRIMARY KEY,description VARCHAR(120))')->execute();$db->setQuery("INSERT INTO #__akeebabackup_profiles VALUES (1,'Synthetic provider profile')")->execute();
$db->setQuery('CREATE TEMPORARY TABLE #__akeebabackup_backups (id INT PRIMARY KEY,description VARCHAR(120),status VARCHAR(16))')->execute();
$path=dirname(__DIR__).'/.local/provider-protocol-'.bin2hex(random_bytes(6));mkdir($path,0700);foreach(['gate','backups'] as $name)mkdir($path.'/'.$name,0700);
$db->transactionStart(true);try{
    $base=(array)$db->setQuery("SELECT * FROM #__extensions WHERE type='component' AND element='com_nicodeconnector'")->loadAssoc();unset($base['extension_id']);$component=(object)array_replace($base,['type'=>'component','name'=>'Synthetic backup provider','element'=>'com_akeebabackup','folder'=>'','enabled'=>1,'manifest_cache'=>json_encode(['version'=>'10.5.0']),'params'=>'{}','package_id'=>0]);$db->insertObject('#__extensions',$component,'extension_id');
    $plugin=(object)array_replace($base,['type'=>'plugin','folder'=>'webservices','element'=>'akeebabackup','name'=>'Synthetic provider API','enabled'=>0,'params'=>'{}','manifest_cache'=>'{}','package_id'=>0]);$db->insertObject('#__extensions',$plugin);
    $asset=new \Nicode\Component\NicodeConnector\Administrator\Service\TransactionalAsset($db);$asset->name='com_akeebabackup';$asset->title='Synthetic backup provider';$asset->setLocation(1,'last-child');$asset->rules='{}';check($asset->check()&&$asset->store(),'native provider asset created transactionally');
    $account=new \Nicode\Component\NicodeConnector\Administrator\Service\BackupAccount($db,new \Nicode\Component\NicodeConnector\Administrator\Service\CredentialVault($app->get('secret')));
    rejects(fn()=>$account->setup($admin,[1],false),'backup account requires local root confirmation');$account->setup($admin,[1],true);$state=$account->state();$apiUser=new User($state['user']);
    check($apiUser->authorise('core.login.api')&&!$apiUser->authorise('core.login.admin')&&!$apiUser->authorise('core.login.site'),'generated account permits API login only');
    check($apiUser->authorise('core.api','com_akeebabackup')&&!$apiUser->authorise('core.api')&&!$apiUser->authorise('core.api','com_content'),'API entry is allowed only for the backup component, not globally or for content');
    check(!$apiUser->authorise('core.admin')&&$apiUser->authorise('akeebabackup.backup','com_akeebabackup')&&!$apiUser->authorise('akeebabackup.download','com_akeebabackup')&&!$apiUser->authorise('akeebabackup.configure','com_akeebabackup'),'generated account cannot download archives or change backup configuration');
    $params=json_decode($db->setQuery("SELECT params FROM #__extensions WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor'")->loadResult(),true);
    check(!str_contains($params['backup_api_token'],'sha256:')&&$params['backup_profiles']===[1],'backup token is encrypted and profiles are explicit');
    $params+=['maintenance_storage'=>$path.'/gate','backup_storage'=>$path.'/backups'];$params['maintenance_storage']=$path.'/gate';$params['backup_storage']=$path.'/backups';$calls=0;$crash=false;
    $provider=new M\BackupProvider($db,$params,function($method,$payload)use(&$calls,&$crash){$calls++;if($crash)throw new RuntimeException('Lost provider response');return ['HasRun'=>$method==='startBackup','stepNumber'=>$method==='startBackup'?0:1,'Progress'=>$method==='startBackup'?5:100,'backupid'=>'synthetic-backup','BackupID'=>7,'Error'=>'','Warnings'=>[],'sleepTime'=>0];});
    $request=['operation'=>'provider-'.bin2hex(random_bytes(16)),'profile'=>1];$r=$provider->handle('backup_start',$request);check($r['status']==='running'&&$calls===1,'provider starts through fixed approved profile');
    check(!isset($r['backupid'],$r['Archive'],$r['absolute_path'])&&$r['restore_verified']===false,'provider receipt excludes archive paths and never claims restored');
    $provider->handle('backup_start',$request);check($calls===1,'repeated start returns existing journal without repeating effect');
    $provider->handle('backup_step',['operation'=>$request['operation'],'expected_step'=>99]);check($calls===1,'stale or forged sequence cannot advance provider');
    $r=$provider->handle('backup_step',['operation'=>$request['operation'],'expected_step'=>0]);check($r['status']==='complete'&&$calls===2&&!file_exists($path.'/gate/owner.json'),'completed provider step releases shared maintenance gate');
    $completedAt=$r['completed_at'];$again=$provider->handle('backup_status',['operation'=>$request['operation']]);check($completedAt>0&&$again['completed_at']===$completedAt,'reading a completed backup preserves its original completion time');
    $provider->handle('backup_step',['operation'=>$request['operation'],'expected_step'=>0]);check($calls===2,'duplicate step cannot repeat after completion');
    $crash=true;$request['operation']='provider-'.bin2hex(random_bytes(16));$r=$provider->handle('backup_start',$request);check($r['status']==='uncertain'&&$calls===3,'lost provider response persists uncertainty');
    $provider->handle('backup_start',$request);check($calls===3,'uncertain start never retries provider automatically');
    rejects(fn()=>$provider->handle('backup_start',['operation'=>'provider-'.bin2hex(random_bytes(16)),'profile'=>1]),'shared gate blocks another backup while first is uncertain');
    $record=(object)['id'=>8,'description'=>'Nicode Web Monitor '.$request['operation'],'status'=>'complete'];$db->insertObject('#__akeebabackup_backups',$record);
    check($provider->handle('backup_status',['operation'=>$request['operation']])['status']==='complete'&&$calls===3,'provider record reconciles completion without repeating a write');
    $providerAsset=new \Nicode\Component\NicodeConnector\Administrator\Service\TransactionalAsset($db);$providerAsset->loadByName('com_akeebabackup');$rules=json_decode((string)$providerAsset->rules,true);unset($rules['core.api'][(string)$params['backup_service_group']]);$providerAsset->rules=json_encode($rules);$providerAsset->store();\Joomla\CMS\Access\Access::clearStatics();
    $before=$apiUser->id;$account->setup($admin,[1],true);check($account->state()['user']===$before,'renewal reuses dedicated account and rotates its local token');$renewed=new User($before);check($renewed->authorise('core.api','com_akeebabackup')&&!$renewed->authorise('core.api'),'explicit renewal restores scoped API entry without granting global API access');
    echo json_encode(['passed'=>count($checks),'checks'=>$checks,'vendor_runtime_tested'=>false]);
}finally{
    $db->transactionRollback(true);Joomla\CMS\Access\Access::clearStatics();
    foreach(['profiles','backups'] as $name)$db->setQuery('DROP TEMPORARY TABLE #__akeebabackup_'.$name)->execute();
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach($it as $entry){if($entry->isLink())throw new RuntimeException('Unexpected fixture link');$entry->isDir()?rmdir($entry->getPathname()):unlink($entry->getPathname());}rmdir($path);
}
