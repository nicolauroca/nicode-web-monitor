<?php
/** Real Joomla ACL/vault and temporary MariaDB tables; transport is deterministic and has no network. */
if (($argv[2] ?? '') !== '--allow-disposable-writes') { exit(2); }
$_SERVER['HTTP_HOST']='localhost'; $_SERVER['SCRIPT_NAME']='/index.php'; $_SERVER['REQUEST_URI']='/index.php';
define('_JEXEC',1); define('JPATH_BASE',realpath($argv[1]));
require JPATH_BASE.'/includes/defines.php'; require JPATH_BASE.'/includes/framework.php';
use Joomla\CMS\Factory;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Nicode\Component\NicodeWebMonitor\Administrator\Service\CredentialVault;
use Nicode\Component\NicodeWebMonitor\Administrator\Service\UpdateCoordinator;
use Nicode\Component\NicodeWebMonitor\Administrator\Service\UpdateReview;
$c=Factory::getContainer(); $c->alias('session','session.cli')->alias(\Joomla\Session\SessionInterface::class,'session.cli');
Factory::$application=$c->get(\Joomla\CMS\Application\ConsoleApplication::class);
Factory::$application->createExtensionNamespaceMap();
$services=dirname(__DIR__).'/extensions/com_nicodewebmonitor/administrator/src/Service/';
require $services.'CredentialVault.php'; require $services.'UpdateCoordinator.php';
$db=$c->get(DatabaseInterface::class);
$admin=new User((int)$db->setQuery('SELECT user_id FROM #__user_usergroup_map WHERE group_id=8')->loadResult());
$vault=new CredentialVault(bin2hex(random_bytes(32))); $tables=[]; $checks=[];
function check($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks[]=$label;}
try {
    foreach (explode(';',file_get_contents(dirname($services,2).'/sql/install.mysql.utf8.sql')) as $sql) {
        if (!trim($sql)) { continue; } preg_match('/`(#__[a-z_]+)`/',$sql,$m); $tables[]=$m[1];
        $db->setQuery(str_replace('CREATE TABLE IF NOT EXISTS','CREATE TEMPORARY TABLE',$sql))->execute();
    }
    $uuid='12345678-1234-4123-8123-123456789012';
    $record=(object)['site_id'=>$uuid,'label'=>'Review fixture','base_url'=>'https://example.invalid','address'=>'93.184.216.34',
        'credential'=>$vault->seal($uuid,bin2hex(random_bytes(32)))];
    $db->insertObject('#__nwm_sites',$record,'id'); $site=(int)$record->id;
    $review=['site_id'=>$uuid,'operation'=>'review-coordinator','scope'=>'extension_update']+UpdateReview::project([
        'identity'=>['type'=>'plugin','element'=>'example','folder'=>'system','client_id'=>0], 'expires_at'=>time()+600,
        'plan'=>['extension_id'=>10,'from'=>'1.0','to'=>'1.1','package_sha256'=>str_repeat('a',64)]],str_repeat('b',64),true,true);
    $calls=[]; $mode='review';
    $transport=function(...$args)use(&$calls,&$mode,&$review,$db){
        $calls[]=$args; $execute=$args[5]; $isReview=$args[7] ?? false;
        if ($args[9] ?? false) { return ['ok'=>true,'items'=>[$review],'truncated'=>false]; }
        if ($execute) {
            check($db->setQuery('SELECT status FROM #__nwm_update_operations WHERE operation='.$db->quote($args[4]))->loadResult()==='uncertain','uncertainty committed before dispatch');
            check($args[8]===$review['review']['hash'],'execution sends precisely the reviewed fingerprint');
        }
        if ($mode==='fail') { return ['ok'=>false,'error'=>'connection_failed']; }
        if ($isReview) { return ['ok'=>true,'receipt'=>$review]; }
        $receipt=$review; unset($receipt['review']); $receipt['status']='updated';
        if ($mode==='mismatch') { $receipt['plan']['to']='9.0'; }
        return ['ok'=>true,'receipt'=>$receipt];
    };
    $service=new UpdateCoordinator($db,$vault,$admin,$transport);
    $service->enroll($site,bin2hex(random_bytes(32)));
    $service->begin($site,'review-coordinator',true);
    check(!$service->run('review-coordinator',true,true)['ok'] && !$calls,'registered operation cannot execute before review');
    check($service->discover($site)['ok'] && end($calls)[9]===true,'discovery uses an explicit read request');
    check($service->recent($site)[0]['status']==='ready','discovery cannot approve an operation');
    $service->run('review-coordinator',false,false,true);
    check($service->recent($site)[0]['status']==='prepared','full review enables a separately confirmed action');
    $before=count($calls);
    check(!$service->run('review-coordinator',true,true,false,str_repeat('c',64))['ok'] && count($calls)===$before,'old or forged browser confirmation has no remote effect');
    try { $service->run('review-coordinator',true,false,false,$service->approvalHash('review-coordinator')); throw new LogicException('Confirmation bypass'); }
    catch(InvalidArgumentException){check(count($calls)===$before,'missing confirmation rejected on server');}
    foreach (['offline','maintenance_available'] as $field) {
        $review['review'][$field]=false; $service->run('review-coordinator',false,false,true); $before=count($calls);
        check(!$service->run('review-coordinator',true,true,false,$service->approvalHash('review-coordinator'))['ok'] && count($calls)===$before,$field.' blocks execution');
        $review['review'][$field]=true;
    }
    $review['review']['expires_at']=time()-1; $service->run('review-coordinator',false,false,true); $before=count($calls);
    check(!$service->run('review-coordinator',true,true,false,$service->approvalHash('review-coordinator'))['ok'] && count($calls)===$before,'expired approval cannot send effects');
    $review['review']['expires_at']=time()+600; $service->run('review-coordinator',false,false,true);
    $credential=$db->setQuery('SELECT * FROM #__nwm_update_credentials WHERE site='.$site)->loadObject();
    $db->setQuery('DELETE FROM #__nwm_update_credentials WHERE site='.$site)->execute();
    check(!$service->run('review-coordinator',false,false,true)['ok'] && $service->recent($site)[0]['status']==='ready','failed local authorization also invalidates a prior review');
    $db->insertObject('#__nwm_update_credentials',$credential);
    $service->run('review-coordinator',false,false,true);
    $mode='fail'; $service->run('review-coordinator',false,false,true);
    check($service->recent($site)[0]['status']==='ready' && !isset($service->recent($site)[0]['review']),'failed re-review removes an earlier approval');
    $mode='review'; $review['review']['hash']=str_repeat('d',64); $service->run('review-coordinator',false,false,true); $before=count($calls);
    check(!$service->run('review-coordinator',true,true,false,str_repeat('b',64))['ok'] && count($calls)===$before,'a second review invalidates an already open older form');
    $approval=$service->approvalHash('review-coordinator');$mode='fail'; $service->run('review-coordinator',true,true,false,$approval);
    check($service->recent($site)[0]['status']==='uncertain','lost response retains durable uncertain status');
    $before=count($calls); $service->run('review-coordinator',true,true,false,$approval);
    check(count($calls)===$before,'uncertain operation cannot resend installation');
    $service->run('review-coordinator',false,false,true); check(count($calls)===$before,'uncertain operation cannot return to review');
    $mode='mismatch'; $result=$service->run('review-coordinator');
    check(!$result['ok'] && $result['reconcile_required'] && $service->recent($site)[0]['status']==='uncertain','reconciliation refuses a different plan');
    $mode='success'; check($service->run('review-coordinator')['ok'] && $service->recent($site)[0]['status']==='updated','matching status reconciles without effects');
    $before=count($calls); $service->run('review-coordinator',true,true,false,$approval);
    check(count($calls)===$before,'completed operation cannot reinstall');
    $mode='mismatch'; $result=$service->run('review-coordinator');
    check(!$result['ok'] && $result['reconcile_required'] && $service->recent($site)[0]['status']==='updated','later status cannot rewrite an already verified plan');
    check($service->recent($site+1,'review-coordinator')===[],'detail is scoped to the selected site before loading history');
    $db->setQuery("UPDATE #__nwm_sites SET connection_type='local' WHERE id=".$site)->execute(); $before=count($calls);
    check(!$service->discover($site)['ok'] && count($calls)===$before,'self-monitoring never starts HTTP maintenance');
    try {$service->begin($site,'local-review-01',true);throw new LogicException('Local maintenance created');}
    catch(RuntimeException){check(count($calls)===$before,'local update registration directs users to native tools');}
    $reader=new class($admin->id) extends User {public function authorise($a,$asset=null){return $a==='core.manage';}};
    try {(new UpdateCoordinator($db,$vault,$reader,$transport))->discover($site);throw new LogicException('ACL bypass');}
    catch(RuntimeException $e){check($e->getCode()===403,'inventory readers cannot discover maintenance preparations');}
    echo json_encode(['passed'=>count($checks),'checks'=>$checks],JSON_UNESCAPED_UNICODE)."\n";
} finally {
    foreach (array_reverse($tables) as $table) { $db->setQuery('DROP TEMPORARY TABLE IF EXISTS '.$db->quoteName($table))->execute(); }
}
