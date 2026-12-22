<?php
/** State isolation for onboarding_http.py. Never use on an existing registry. */
if (($argv[2]??'')!=='--allow-disposable-writes'||!is_file(($argv[1]??'').'/.nwm-disposable-core')) exit(2);
$_SERVER['HTTP_HOST']='localhost'; $_SERVER['SCRIPT_NAME']='/index.php'; $_SERVER['REQUEST_URI']='/index.php';
define('_JEXEC',1); define('JPATH_BASE',realpath($argv[1]));
require JPATH_BASE.'/includes/defines.php'; require JPATH_BASE.'/includes/framework.php';
$c=Joomla\CMS\Factory::getContainer(); $c->alias('session','session.cli')->alias(Joomla\Session\SessionInterface::class,'session.cli');
$app=$c->get(Joomla\CMS\Application\ConsoleApplication::class); Joomla\CMS\Factory::$application=$app;
$app->createExtensionNamespaceMap(); $app->bootComponent('com_nicodeconnector'); $app->bootComponent('com_nicodewebmonitor');
$db=$c->get(Joomla\Database\DatabaseInterface::class);
if((int)$db->setQuery('SELECT @@port')->loadResult()!==3308)exit(2);
$input=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
if(in_array($input['action']??'',['revocation_clone_only','revocation_state'],true)){
    $where="type='plugin' AND folder='system' AND element='nicodewebmonitor'";$params=json_decode($db->setQuery('SELECT params FROM #__extensions WHERE '.$where)->loadResult(),true,64,JSON_THROW_ON_ERROR);
    if($input['action']==='revocation_clone_only'){
        foreach(\Nicode\Component\NicodeConnector\Administrator\Service\CapabilityPolicy::hashFields(false) as $field)$params[$field]=in_array($field,['clone_source_token_hash','clone_target_token_hash'],true)?hash('sha256',bin2hex(random_bytes(32))):'';
        $db->setQuery('UPDATE #__extensions SET params='.$db->quote(json_encode($params,JSON_THROW_ON_ERROR)).' WHERE '.$where)->execute();
        (new \Nicode\Component\NicodeConnector\Administrator\Service\Connection($db,new \Nicode\Component\NicodeConnector\Administrator\Service\CredentialVault($app->get('secret'))))->disconnect();
        $connection=new \Nicode\Component\NicodeConnector\Administrator\Service\Connection($db,new \Nicode\Component\NicodeConnector\Administrator\Service\CredentialVault($app->get('secret')));echo json_encode(['remaining'=>$connection->state()['maintenance_credentials'],'state'=>$connection->state()['state']]);
    }else{echo json_encode(['remaining'=>count(array_filter(\Nicode\Component\NicodeConnector\Administrator\Service\CapabilityPolicy::hashFields(),static fn($field)=>!empty($params[$field])))]);}
    exit;
}
if(str_starts_with($input['action']??'','clone_ui_')){require __DIR__.'/cloning_ui_fixture.php';exit;}
if(str_starts_with($input['action']??'','core_tuf_ui_')){require __DIR__.'/core_tuf_ui_fixture.php';exit;}
if(str_starts_with($input['action']??'','files_ui_')){require __DIR__.'/remote_files_ui_fixture.php';exit;}
if(str_starts_with($input['action']??'','users_ui_')){require __DIR__.'/remote_users_ui_fixture.php';exit;}
if(str_starts_with($input['action']??'','mcp_ui_')){require __DIR__.'/mcp_ui_fixture.php';exit;}
if(str_starts_with($input['action']??'','api_ui_')){require __DIR__.'/management_api_ui_fixture.php';exit;}
if(str_starts_with($input['action']??'','identity_ui_')){require __DIR__.'/admin_identity_ui_fixture.php';exit;}
if(str_starts_with($input['action']??'','security_ui_')){require __DIR__.'/security_ui_fixture.php';exit;}
if(str_starts_with($input['action']??'','quality_ui_')){require __DIR__.'/web_quality_ui_fixture.php';exit;}
if(str_starts_with($input['action']??'','integrity_ui_')){require __DIR__.'/integrity_ui_fixture.php';exit;}
if(str_starts_with($input['action']??'','lifecycle_ui_')){require __DIR__.'/lifecycle_ui_fixture.php';exit;}
if(str_starts_with($input['action']??'','automatic_ui_')){require __DIR__.'/automatic_ui_fixture.php';exit;}
if(str_starts_with($input['action']??'','campaign_ui_')){require __DIR__.'/update_campaign_ui_fixture.php';exit;}
if ($input['action']==='begin') {
    if ((int)$db->setQuery('SELECT COUNT(*) FROM #__nwm_sites')->loadResult()
        || (int)$db->setQuery('SELECT COUNT(*) FROM #__nwm_pairing')->loadResult()
        || (int)$db->setQuery("SELECT COUNT(*) FROM #__scheduler_tasks WHERE type='nicode.monitor'")->loadResult()) throw new RuntimeException('Empty disposable fixture required');
    $rows=$db->setQuery("SELECT extension_id,params,enabled FROM #__extensions WHERE element IN ('com_nicodeconnector','com_scheduler','nicodewebmonitor','guidedtours','stats','debug')")->loadAssocList();
    $db->setQuery("UPDATE #__extensions SET enabled=0 WHERE type='plugin' AND element IN ('guidedtours','stats','debug')")->execute();
    $schedulerParams=new Joomla\Registry\Registry($db->setQuery("SELECT params FROM #__extensions WHERE type='component' AND element='com_scheduler'")->loadResult());
    $schedulerParams->set('lazy_scheduler.enabled',0);
    $db->setQuery('UPDATE #__extensions SET params='.$db->quote($schedulerParams->toString())." WHERE type='component' AND element='com_scheduler'")->execute();
    $systemId=(int)$db->setQuery("SELECT extension_id FROM #__extensions WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor'")->loadResult();
    echo json_encode(['rows'=>$rows,'system_id'=>$systemId],JSON_THROW_ON_ERROR);
} elseif (in_array($input['action'],['reports_snapshot','reports_restore'],true)) {
    $actor=(int)$db->setQuery('SELECT user_id FROM #__user_usergroup_map WHERE group_id=8')->loadResult();$result=[];
    foreach(['templates','plans'] as $name){
        $table='#__nwm_report_'.$name;
        if($input['action']==='reports_restore'){
            $ids=array_map('intval',$input['ids'][$name]??[]);if(count($ids)>100||array_filter($ids,static fn($id)=>$id<1))throw new RuntimeException('Invalid report snapshot');
            $db->setQuery('DELETE FROM '.$table.' WHERE actor='.$actor.($ids?' AND id NOT IN ('.implode(',',$ids).')':''))->execute();
        }
        $result[$name]=array_map('intval',$db->setQuery('SELECT id FROM '.$table.' WHERE actor='.$actor)->loadColumn());
    }
    echo json_encode(['ids'=>$result]);
} elseif ($input['action']==='budget_reset') {
    foreach(['central','connector'] as $owner)$db->setQuery('DELETE FROM #__nwm_'.$owner.'_limits')->execute();
    echo '{"ok":true}';
} elseif ($input['action']==='budget_exhaust') {
    $owner=in_array($input['scope'],['pairing','health','artifact','api'],true)?'central':'connector';
    $budget=new Nicode\Component\NicodeWebMonitor\Administrator\Service\RequestBudget($db,$owner,$app->get('secret'));
    // Keep HTTP assertions deterministic across a real minute boundary. This clock
    // is private fixture input to the DB service, never a production HTTP parameter.
    $clock=intdiv(time(),60)*60+121;
    for($i=0;$i<1201;$i++)if(!$budget->consume($input['scope'],'127.0.0.1',$clock)['ok'])break;
    if($i===1201)throw new RuntimeException('Fixture budget not exhausted');
    echo '{"ok":true}';
} elseif ($input['action']==='fixture_credential') {
    $rows=$db->setQuery('SELECT id,site_id,credential FROM #__nwm_sites')->loadAssocList();
    if(count($rows)!==1)throw new RuntimeException('Single disposable enrollment required');
    $row=$rows[0];$vault=new Nicode\Component\NicodeWebMonitor\Administrator\Service\CredentialVault($app->get('secret'));
    echo json_encode(['id'=>(int)$row['id'],'token'=>$vault->open($row['site_id'],$row['credential'])],JSON_THROW_ON_ERROR);
} elseif ($input['action']==='ui_snapshot') {
    echo json_encode(['rows'=>$db->setQuery("SELECT extension_id,params,enabled FROM #__extensions WHERE (type='component' AND element='com_nicodeconnector') OR (type='plugin' AND folder='system' AND element='nicodewebmonitor')")->loadAssocList()],JSON_THROW_ON_ERROR);
} elseif ($input['action']==='ui_restore') {
    foreach($input['rows'] as $row)$db->setQuery('UPDATE #__extensions SET params='.$db->quote($row['params']).',enabled='.(int)$row['enabled'].' WHERE extension_id='.(int)$row['extension_id'])->execute();
    echo '{"ok":true}';
} elseif ($input['action']==='ui_preview') {
    if(!in_array($input['state'],['connected','pending','disconnected'],true))throw new RuntimeException('Invalid preview state');
    $params=new Joomla\Registry\Registry($db->setQuery("SELECT params FROM #__extensions WHERE type='component' AND element='com_nicodeconnector'")->loadResult());
    $params->set('connection_state',$input['state']);$params->set('central_url',$input['central_url']);$params->set('connection_type','https');
    $db->setQuery('UPDATE #__extensions SET params='.$db->quote($params->toString())." WHERE type='component' AND element='com_nicodeconnector'")->execute();
    $db->setQuery('UPDATE #__extensions SET enabled='.(int)$input['enabled']." WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor'")->execute();
    echo '{"ok":true}';
} elseif (in_array($input['action'],['changes_snapshot','changes_restore','changes_seed','changes_later','changes_revoke'],true)) {
    $rows=$db->setQuery("SELECT id FROM #__nwm_sites WHERE label='Self monitored central' AND connection_type='local'")->loadColumn();
    if(count($rows)!==1||(int)$db->setQuery('SELECT COUNT(*) FROM #__nwm_sites')->loadResult()!==1)throw new RuntimeException('Single disposable self-enrollment required');
    $site=(int)$rows[0];$store=new Nicode\Component\NicodeWebMonitor\Administrator\Service\InventoryStore($db);
    if($input['action']==='changes_snapshot'){
        echo json_encode(['inventory'=>$db->setQuery('SELECT * FROM #__nwm_inventory WHERE site='.$site)->loadAssoc(),'changes'=>$db->setQuery('SELECT * FROM #__nwm_inventory_changes WHERE site='.$site)->loadAssocList()],JSON_THROW_ON_ERROR);exit;
    }
    if($input['action']==='changes_restore'){
        $db->transactionStart(true);try{
            $db->setQuery('SELECT id FROM #__nwm_sites WHERE id='.$site.' FOR UPDATE')->loadResult();
            foreach(['inventory','changes'] as $name){
                $table=$name==='inventory'?'#__nwm_inventory':'#__nwm_inventory_changes';$db->setQuery('DELETE FROM '.$table.' WHERE site='.$site)->execute();
                foreach($name==='inventory'?[$input[$name]]:$input[$name] as $row){if((int)$row['site']!==$site)throw new RuntimeException('Foreign fixture row');$object=(object)$row;$db->insertObject($table,$object);}
            }
            $db->transactionCommit(true);
        }catch(Throwable $e){$db->transactionRollback(true);throw $e;}
        echo '{"ok":true}';exit;
    }
    if($input['action']==='changes_seed'){
        $inventory=$store->latest($site)['inventory'];$inventory['collected_at']=gmdate('Y-m-d\TH:i:s\Z',time()-120);
        $inventory['sections']['joomla']['data']['version']='6.2.0';
        $inventory['sections']['extensions']=['status'=>'available','data'=>['total'=>1,'truncated'=>false,'items'=>[['id'=>1,'name'=>'<img src=x onerror=alert(1)> Extensión de prueba','type'=>'component','element'=>'com_change_fixture','folder'=>'','client_id'=>1,'package_id'=>0,'enabled'=>true,'version'=>['status'=>'available','value'=>'1.0.0']]]]];
        $db->setQuery('DELETE FROM #__nwm_inventory_changes WHERE site='.$site)->execute();$store->save($site,$inventory);
        $inventory['collected_at']=gmdate('Y-m-d\TH:i:s\Z',time()-100);$inventory['sections']['joomla']['data']['version']='6.2.1';$inventory['sections']['extensions']['data']['items'][0]['version']['value']='1.1.0';$store->save($site,$inventory);
    }else{
        $inventory=$store->latest($site)['inventory'];$inventory['collected_at']=gmdate('Y-m-d\TH:i:s\Z',time()-($input['action']==='changes_later'?80:60));
        if($input['action']==='changes_later')$inventory['sections']['joomla']['data']['version']='6.2.2';
        else $inventory['sections']['extensions']=['status'=>'denied','data'=>null];
        $store->save($site,$inventory);
    }
    echo '{"ok":true}';
} elseif($input['action']==='protected_setup'){
    $admin=new Joomla\CMS\User\User((int)$db->setQuery('SELECT user_id FROM #__user_usergroup_map WHERE group_id=8')->loadResult());$vault=new Nicode\Component\NicodeWebMonitor\Administrator\Service\CredentialVault($app->get('secret'));
    $registry=new Nicode\Component\NicodeWebMonitor\Administrator\Service\SiteRegistry($db,$vault,$admin);$id=$registry->add('Protected UI fixture','https://example.invalid','93.184.216.34','12345678-1234-4123-8123-'.bin2hex(random_bytes(6)),bin2hex(random_bytes(32)));
    $guard=new Nicode\Component\NicodeWebMonitor\Administrator\Service\MaintenanceProtection($db,$vault,$admin,kind:'update');$guard->save($id,['backup_mode'=>'recent','profile'=>1,'maximum_age'=>3600,'page_checks'=>false],true);
    $plan=['extension_id'=>10,'from'=>'1.0','to'=>'1.1','package_sha256'=>str_repeat('a',64)];$review=['status'=>'prepared','plan'=>$plan,'review'=>['hash'=>str_repeat('b',64),'expires_at'=>time()+600,'offline'=>true,'maintenance_available'=>true,'identity'=>['type'=>'plugin','element'=>'protected_ui','folder'=>'system','client_id'=>0],'targets'=>[]]];
    $updates=new Nicode\Component\NicodeWebMonitor\Administrator\Service\UpdateCoordinator($db,$vault,$admin,static fn()=>['ok'=>true,'receipt'=>$review]);$updates->enroll($id,bin2hex(random_bytes(32)));$operation='protected-ui-'.bin2hex(random_bytes(6));$updates->begin($id,$operation,true);$updates->run($operation,false,false,true);
    $core=new Nicode\Component\NicodeWebMonitor\Administrator\Service\CoreUpdateCoordinator($db,$vault,$admin);$core->enroll($id,bin2hex(random_bytes(32)));$coreOp='core-ui-'.bin2hex(random_bytes(6));$core->begin($id,$coreOp,true,[...$plan,'from'=>'6.2.0','to'=>'6.2.1'],time()+600);
    echo json_encode(['site'=>$id,'operation'=>$operation,'core'=>$coreOp],JSON_THROW_ON_ERROR);
} elseif(in_array($input['action'],['protected_copy','protected_expire','protected_cleanup'],true)){
    $id=(int)$input['site'];if($db->setQuery('SELECT label FROM #__nwm_sites WHERE id='.$id)->loadResult()!=='Protected UI fixture')throw new RuntimeException('Owned fixture required');
    if($input['action']==='protected_copy'){$row=(object)['operation'=>'provider-'.bin2hex(random_bytes(16)),'site'=>$id,'profile'=>1,'completed_at'=>time()];$db->insertObject('#__nwm_backup_completions',$row);}
    elseif($input['action']==='protected_expire')$db->setQuery("UPDATE #__nwm_operation_protection SET expires_at=".(time()-1)." WHERE site=".$id." AND kind='core'")->execute();
    else{$admin=new Joomla\CMS\User\User((int)$db->setQuery('SELECT user_id FROM #__user_usergroup_map WHERE group_id=8')->loadResult());(new Nicode\Component\NicodeWebMonitor\Administrator\Service\SiteRegistry($db,new Nicode\Component\NicodeWebMonitor\Administrator\Service\CredentialVault($app->get('secret')),$admin))->remove($id);}
    echo '{"ok":true}';
} elseif ($input['action']==='seed_inventory') {
    $admin=new Joomla\CMS\User\User((int)$db->setQuery('SELECT user_id FROM #__user_usergroup_map WHERE group_id=8')->loadResult());
    $registry=new Nicode\Component\NicodeWebMonitor\Administrator\Service\SiteRegistry($db,new Nicode\Component\NicodeWebMonitor\Administrator\Service\CredentialVault($app->get('secret')),$admin);
    $registry->add($input['label'],'https://example.org','93.184.216.34',$input['site_id'],$input['credential']);
    echo '{"ok":true}';
} elseif ($input['action']==='cleanup') {
    $cleanupUser=new Joomla\CMS\User\User((int)$db->setQuery('SELECT user_id FROM #__user_usergroup_map WHERE group_id=8')->loadResult());
    $cleanupRegistry=new Nicode\Component\NicodeWebMonitor\Administrator\Service\SiteRegistry($db,new Nicode\Component\NicodeWebMonitor\Administrator\Service\CredentialVault($app->get('secret')),$cleanupUser);
    foreach($db->setQuery('SELECT id FROM #__nwm_sites')->loadColumn() as $id)$cleanupRegistry->remove((int)$id);
    foreach(['central','connector'] as $owner)$db->setQuery('DELETE FROM #__nwm_'.$owner.'_limits')->execute();
    $db->setQuery('DELETE FROM #__nwm_inventory')->execute();$db->setQuery('DELETE FROM #__nwm_checks')->execute(); $db->setQuery('DELETE FROM #__nwm_sites')->execute(); $db->setQuery('DELETE FROM #__nwm_pairing')->execute();
    $scheduler=$app->bootComponent('com_scheduler');
    $ids=$db->setQuery("SELECT id FROM #__scheduler_tasks WHERE type='nicode.monitor'")->loadColumn();
    foreach ($ids as $id) { $table=$scheduler->getMVCFactory()->createTable('Task','Administrator'); if (!$table->delete((int)$id)) throw new RuntimeException('Task cleanup failed'); }
    foreach ($input['rows'] as $row) $db->setQuery('UPDATE #__extensions SET params='.$db->quote($row['params']).',enabled='.(int)$row['enabled'].' WHERE extension_id='.(int)$row['extension_id'])->execute();
    echo '{"ok":true}';
} else throw new RuntimeException('Unknown fixture action');
