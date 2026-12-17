<?php
/** Installed bounded worker, invoked from the hosting's cron. */
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
$_SERVER['HTTP_HOST']='joomla.invalid';$_SERVER['REQUEST_URI']='/cli';$_SERVER['HTTPS']='on';
define('_JEXEC',1);define('JPATH_BASE',dirname(__DIR__,4));
require JPATH_BASE.'/includes/defines.php';require JPATH_BASE.'/includes/framework.php';
use Joomla\CMS\Factory;use Joomla\Database\DatabaseInterface;
use Nicode\Plugin\System\NicodeWebMonitor\Maintenance as M;
try{
    $c=Factory::getContainer();$c->alias('session','session.cli')->alias(Joomla\Session\SessionInterface::class,'session.cli');$app=$c->get(Joomla\CMS\Application\ConsoleApplication::class);Factory::$application=$app;$app->createExtensionNamespaceMap();
    $db=$c->get(DatabaseInterface::class);$app->bootComponent('com_nicodeconnector');$app->bootPlugin('nicodewebmonitor','system');
    $raw=$db->setQuery("SELECT params FROM #__extensions WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor' AND enabled=1")->loadResult();$p=json_decode((string)$raw,true,32,JSON_THROW_ON_ERROR);
    $cloneRunner=new M\NativeClone($db,$app->get('secret'));$cloneDeferred=intdiv(time(),60)%4===0;
    if(!empty($p['maintenance_storage'])){$cloneOwner=(new M\MaintenanceGate($p['maintenance_storage'],JPATH_ROOT))->currentOwner()??'';if(str_starts_with($cloneOwner,'clone_'))$cloneDeferred=false;}
    if(!$cloneDeferred){$clone=$cloneRunner->tick();if(!in_array($clone['state'],['idle','waiting'],true)){echo json_encode(['status'=>'complete','cloning'=>$clone],JSON_THROW_ON_ERROR),"\n";exit;}}
    // Account/file effects keep their own consent and durable reservations. The same cron serves all three lanes.
    $accountLanes=intdiv(time(),60)%2?['files','users']:['users','files'];
    if(!empty($p['maintenance_storage'])){$owner=(new M\MaintenanceGate($p['maintenance_storage'],JPATH_ROOT))->currentOwner()??'';foreach(['files','users'] as $lane)if(str_starts_with($owner,$lane.':'))$accountLanes=[$lane,...array_diff($accountLanes,[$lane])];}
    foreach($accountLanes as $lane){$out=$lane==='files'?(new M\NativeRemoteFiles($db,$app->get('secret')))->run():(new M\NativeRemoteUsers($db,$app->get('secret')))->run();if(!in_array($out['state'],['idle','waiting'],true)){echo json_encode(['status'=>'complete',$lane=>$out],JSON_THROW_ON_ERROR),"\n";exit;}}
    if(!empty($p['integrity_storage'])){
        try{$scan=(new M\NativeIntegrity($db,$p))->tick();}catch(Throwable){$scan=['status'=>'unavailable'];}
        if(empty($p['maintenance_runner'])){echo json_encode(['status'=>'complete','integrity'=>$scan],JSON_THROW_ON_ERROR),"\n";exit;}
    }
    $user=new Joomla\CMS\User\User((int)($p['maintenance_runner']??0));
    if(!$user->id||$user->guest||$user->block||!$user->authorise('core.admin')||(empty($p['core_token_hash'])&&empty($p['deployment_token_hash'])&&empty($p['update_token_hash'])&&empty($p['lifecycle_token_hash'])&&!is_dir(($p['update_storage']??'').'/lifecycle'))){
        if($cloneDeferred&&!empty($p['clone_storage'])){$clone=$cloneRunner->tick();echo json_encode(['status'=>'complete','cloning'=>$clone],JSON_THROW_ON_ERROR),"\n";exit;}
        if(isset($scan)){echo json_encode(['status'=>'complete','integrity'=>$scan],JSON_THROW_ON_ERROR),"\n";exit;}
        if(!empty($p['files_policy']['roots'])||!empty($p['users_policy']['groups'])){echo json_encode(['status'=>'complete','operations'=>[]],JSON_THROW_ON_ERROR),"\n";exit;}
        throw new RuntimeException('Worker not authorised');
    }
    // Local scheduling cannot be triggered through the public controller.
    if(!empty($p['update_storage'])){try{(new M\AutomaticWindow($db,$p))->tick();}catch(Throwable){/* Invalid/revoked consent never authorizes new work. */}}
    $lifecycleBase=($p['update_storage']??'').'/lifecycle';
    if(is_dir($lifecycleBase)){
        Nicode\Plugin\System\NicodeWebMonitor\Transport\BackupEndpoint::privateDirectory($lifecycleBase,JPATH_ROOT);$provider=new M\NativeLifecycle($db,$p);$count=0;
        foreach(new DirectoryIterator($lifecycleBase) as $entry){
            if($entry->isDot())continue;if(++$count>200)throw new RuntimeException('Lifecycle quota');$op=$entry->getFilename();if(!$entry->isDir()||$entry->isLink()||!preg_match('/^lifecycle-[a-f0-9]{32}$/D',$op)||!is_file($entry->getPathname().'/permit.json'))continue;
            $state=$provider->status($op);if(!in_array($state['status'],['queued','verifying','complete','cancelled'],true))continue;
            if(in_array($state['status'],['complete','cancelled'],true)){if((new M\MaintenanceGate($p['maintenance_storage'],JPATH_ROOT))->currentOwner()==='extension:'.$op)$provider->reconcile($op);continue;}
            try{$state=$state['status']==='queued'?$provider->execute($op):$provider->reconcile($op);}catch(Throwable){$state=['status'=>'review_required'];}
            echo json_encode(['status'=>'complete','operations'=>[['operation'=>$op,'status'=>$state['status']]]],JSON_THROW_ON_ERROR),"\n";exit;
        }
    }
    $extensionsBase=($p['update_storage']??'').'/prepared';
    if(!empty($p['update_token_hash'])&&is_dir($extensionsBase)){
        Nicode\Plugin\System\NicodeWebMonitor\Transport\BackupEndpoint::privateDirectory($extensionsBase,JPATH_ROOT);
        $dispatch=new M\ExtensionDispatch($db,$p);$count=0;
        foreach(new DirectoryIterator($extensionsBase) as $entry){
            if($entry->isDot())continue;if(++$count>200)throw new RuntimeException('Preparation limit');
            $op=$entry->getFilename();if(!$entry->isDir()||$entry->isLink()||!preg_match('/^[a-z0-9-]{8,64}$/D',$op)||!is_file($entry->getPathname().'/queued.json'))continue;
            $state=$dispatch->status($op);if($state['status']!=='queued')continue;
            try{$state=$dispatch->execute($op);}catch(Throwable){$state=['status'=>'review_required'];}
            try{(new M\AutomaticWindow($db,$p))->tick();}catch(Throwable){}
            echo json_encode(['status'=>'complete','operations'=>[['operation'=>$op,'status'=>$state['status']]]],JSON_THROW_ON_ERROR),"\n";exit;
        }
    }
    $deploymentBase=($p['update_storage']??'').'/deployments';
    if(!empty($p['deployment_token_hash'])&&is_dir($deploymentBase)){
        Nicode\Plugin\System\NicodeWebMonitor\Transport\BackupEndpoint::privateDirectory($deploymentBase,JPATH_ROOT);
        $deployments=new M\DeploymentDispatch($db,$p);$count=0;
        foreach(new DirectoryIterator($deploymentBase) as $entry){
            if($entry->isDot())continue;if(++$count>200)throw new RuntimeException('Preparation limit');
            $op=$entry->getFilename();if(!$entry->isDir()||$entry->isLink()||!preg_match('/^deploy-[a-f0-9]{32}$/D',$op)||!is_file($entry->getPathname().'/queued.json'))continue;
            $state=$deployments->status($op);if(in_array($state['status'],['verified','cancelled','blocked'],true))continue;
            try{$state=$state['status']==='queued'?$deployments->execute($op):$deployments->reconcile($op);}
            catch(Throwable){$state=['status'=>'review_required'];}
            echo json_encode(['status'=>'complete','operations'=>[['operation'=>$op,'status'=>$state['status']]]],JSON_THROW_ON_ERROR),"\n";exit;
        }
    }
    $base=($p['update_storage']??'').'/core';$results=[];
    if(!empty($p['core_token_hash'])&&is_dir($base)){
        Nicode\Plugin\System\NicodeWebMonitor\Transport\BackupEndpoint::privateDirectory($base,JPATH_ROOT);
        $dispatch=new M\CoreDispatch($p['update_storage'],new M\MaintenanceGate($p['maintenance_storage']??'',JPATH_ROOT),JPATH_ROOT);$count=0;
        foreach(new DirectoryIterator($base) as $entry){
            if($entry->isDot())continue;if(++$count>200)throw new RuntimeException('Preparation limit');
            $op=$entry->getFilename();if(!$entry->isDir()||$entry->isLink()||!preg_match('/^[a-z0-9-]{8,64}$/D',$op))continue;
            $dir=$entry->getPathname();if(!is_file($dir.'/queued.json')||is_link($dir.'/queued.json'))continue;
            try{
                $state=$dispatch->handle($op,false,false);
                if(in_array($state['status'],['verified','blocked','failed','cancelled'],true))continue;
                if($state['status']==='queued'){
                    if(!(bool)Factory::getConfig()->get('offline'))throw new RuntimeException('Offline required');
                    $state=$dispatch->execute($op,M\InstalledCore::inspect(...),M\NativeCoreUpdate::apply(...));
                }else $state=$dispatch->reconcile($op,M\InstalledCore::inspect(...));
                $results[]=['operation'=>$op,'status'=>$state['status']];
            }catch(Throwable){$results[]=['operation'=>$op,'status'=>'review_required'];}
            break;
        }
    }
    if(!$results&&$cloneDeferred&&!empty($p['clone_storage'])){$clone=$cloneRunner->tick();echo json_encode(['status'=>'complete','cloning'=>$clone,'integrity'=>$scan??null],JSON_THROW_ON_ERROR),"\n";exit;}
    echo json_encode(['status'=>'complete','operations'=>$results,'integrity'=>$scan??null],JSON_THROW_ON_ERROR),"\n";
}catch(Throwable){fwrite(STDERR,"Nicode maintenance worker unavailable. Check local authorisation, private storage and prerequisites.\n");exit(2);}
