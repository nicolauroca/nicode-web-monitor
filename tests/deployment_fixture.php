<?php
/** Disposable native deployment fixture; credentials only on stdin/private runner pipes. */
if(($argv[2]??'')!=='--allow-disposable-writes')exit(2);
$_SERVER['HTTP_HOST']='localhost';$_SERVER['REQUEST_URI']='/cli';$_SERVER['HTTPS']='on';
define('_JEXEC',1);define('JPATH_BASE',realpath($argv[1]));require JPATH_BASE.'/includes/defines.php';require JPATH_BASE.'/includes/framework.php';
use Joomla\CMS\Factory;use Joomla\Database\DatabaseInterface;use Nicode\Plugin\System\NicodeWebMonitor\Maintenance as M;
$c=Factory::getContainer();$c->alias('session','session.cli')->alias(Joomla\Session\SessionInterface::class,'session.cli');$app=$c->get(Joomla\CMS\Application\ConsoleApplication::class);Factory::$application=$app;$app->createExtensionNamespaceMap();$app->bootComponent('com_nicodeconnector');$app->bootPlugin('nicodewebmonitor','system');$db=$c->get(DatabaseInterface::class);
$d=json_decode(stream_get_contents(STDIN),true,64,JSON_THROW_ON_ERROR);$where="type='plugin' AND folder='system' AND element='nicodewebmonitor'";
$settings=json_decode($db->setQuery('SELECT params FROM #__extensions WHERE '.$where)->loadResult(),true);
switch($d['action']){
case 'setup':
    if((int)$db->setQuery("SELECT COUNT(*) FROM #__extensions WHERE element LIKE '%nwmdeployqa%'")->loadResult())throw new RuntimeException('Fixture already present');
    $old=$db->setQuery('SELECT params,enabled FROM #__extensions WHERE '.$where)->loadAssoc();
    $path=realpath($d['storage']);if(!$path||str_starts_with(strtolower(str_replace('\\','/',$path)),strtolower(str_replace('\\','/',JPATH_ROOT)).'/'))throw new RuntimeException('Private storage required');
    foreach(['prepared','journal','gate'] as $name)mkdir($path.'/'.$name,0700);
    $params=['site_id'=>'12345678-1234-4123-8123-'.bin2hex(random_bytes(6)),'deployment_token_hash'=>hash('sha256',$d['deployment_token']??bin2hex(random_bytes(32))),'update_storage'=>$path,'maintenance_storage'=>$path.'/gate','maintenance_window_until'=>time()+900,'writers_stopped'=>true,'recovery_verified'=>true,'maintenance_runner'=>(int)$db->setQuery('SELECT user_id FROM #__user_usergroup_map WHERE group_id=8')->loadResult()];
    $db->setQuery('UPDATE #__extensions SET enabled=1,params='.$db->quote(json_encode($params)).' WHERE '.$where)->execute();echo json_encode(['old'=>$old,'site_id'=>$params['site_id']]);break;
case 'control':
    $component="type='component' AND element='com_nicodeconnector'";$previous=$db->setQuery('SELECT params FROM #__extensions WHERE '.$component)->loadResult();
    try{
        $connection=json_decode($previous,true)?:[];$connection['central_url']=$d['central'];$connection['connection_state']='connected';$connection['connection_type']='https';$db->setQuery('UPDATE #__extensions SET params='.$db->quote(json_encode($connection)).' WHERE '.$component)->execute();
        $http=new Nicode\Plugin\System\NicodeWebMonitor\Connection\SafeHttp($d['ca'],['127.0.0.1'],static fn()=>'127.0.0.1');$provider=new M\DeploymentProvider($db,$settings,$http);
        $method=$d['method']??'POST';$fields=['site_id'=>$settings['site_id'],'action'=>$d['command']]+$d['fields'];if($method==='POST')$fields['confirmed']=$d['confirmed']??true;
        $server=['HTTPS'=>$d['https']??'on','REQUEST_METHOD'=>$method,'CONTENT_TYPE'=>'application/json','HTTP_AUTHORIZATION'=>'Bearer '.$d['token']];
        echo json_encode((new Nicode\Plugin\System\NicodeWebMonitor\Transport\ControlEndpoint($settings))->handle($server,$method==='GET'?$fields:[],$method==='POST'?json_encode($fields):'',fn($action,$input)=>$provider->handle($action,$input)),JSON_THROW_ON_ERROR);
    }finally{$db->setQuery('UPDATE #__extensions SET params='.$db->quote($previous).' WHERE '.$component)->execute();}
    break;
case 'prepare':
    echo json_encode((new M\DeploymentDispatch($db,$settings))->prepare($d['operation'],$d['package'],$d['sha256'],$d['profile']),JSON_THROW_ON_ERROR);break;
case 'rotate_authority':
    $settings['deployment_token_hash']=hash('sha256',random_bytes(32));$db->setQuery('UPDATE #__extensions SET params='.$db->quote(json_encode($settings)).' WHERE '.$where)->execute();echo '{"rotated":true}';break;
case 'expire_core_window':
    if(($settings['deployment_window_until']??0)<time()+900)throw new RuntimeException('Long deployment window required');$settings['maintenance_window_until']=time()-1;$db->setQuery('UPDATE #__extensions SET params='.$db->quote(json_encode($settings)).' WHERE '.$where)->execute();echo '{"expired":true}';break;
case 'window_checks':
    $previous=$db->setQuery('SELECT params FROM #__extensions WHERE '.$where)->loadResult();$checks=[];
    $admin=new Joomla\CMS\User\User((int)$db->setQuery('SELECT user_id FROM #__user_usergroup_map WHERE group_id=8')->loadResult());
    $window=new Nicode\Component\NicodeConnector\Administrator\Service\LocalMaintenance($db,$app->get('secret'));
    $deny=function(Closure $f,string $label)use(&$checks){try{$f();}catch(Throwable){$checks[]=$label;return;}throw new RuntimeException($label);};
    try{
        $deny(fn()=>$window->prepare(new Joomla\CMS\User\User(),$d['storage'],true,true,true,false),'guest cannot establish a maintenance window');
        foreach([[false,true,true],[true,false,true],[true,true,false]] as $confirm)$deny(fn()=>$window->prepare($admin,$d['storage'],...array_merge($confirm,[false])),'each local privacy/writers/recovery confirmation is required');
        foreach(['relative/path','//server/share',JPATH_ROOT] as $path)$deny(fn()=>$window->prepare($admin,$path,true,true,true,false),'relative, UNC and webroot maintenance storage rejected');
        $deny(fn()=>$window->prepare($admin,$d['storage'],true,true,true,false,30),'unapproved maintenance duration rejected');
        foreach([15,60,240] as $minutes){
            $path=DIRECTORY_SEPARATOR==='\\'?str_replace('/','\\',$d['storage']):$d['storage'];$now=time();$window->prepare($admin,$path,true,true,true,false,$minutes);$state=$window->state();
            if($state['deployment_window_until']<$now+60*$minutes||$state['deployment_window_until']>time()+60*$minutes||$state['window_until']>time()+900)throw new RuntimeException('Window duration or core isolation');
            $checks[]='native private path accepts declared duration without extending core window';
        }
        $window->close($admin);$state=$window->state();$params=json_decode($db->setQuery('SELECT params FROM #__extensions WHERE '.$where)->loadResult(),true);
        if($state['window_until']!==0||$state['deployment_window_until']!==0||$params['writers_stopped']||$params['recovery_verified'])throw new RuntimeException('Window closure incomplete');$checks[]='closing clears both windows and local attestations';
        echo json_encode(['checks'=>$checks]);
    }finally{$db->setQuery('UPDATE #__extensions SET params='.$db->quote($previous).' WHERE '.$where)->execute();}
    break;
case 'queue':case 'cancel':
    $provider=new M\DeploymentDispatch($db,$settings);echo json_encode($d['action']==='queue'?$provider->queue($d['operation'],$d['review_hash']):$provider->cancel($d['operation'],$d['review_hash']),JSON_THROW_ON_ERROR);break;
case 'status':echo json_encode((new M\DeploymentDispatch($db,$settings))->status($d['operation']),JSON_THROW_ON_ERROR);break;
case 'inspect':
    echo json_encode($db->setQuery("SELECT extension_id,type,element,package_id,manifest_cache FROM #__extensions WHERE element LIKE '%nwmdeployqa%' ORDER BY type,element")->loadAssocList());break;
case 'identities':
    $invalid=[];foreach((new M\DeploymentEnvironment($db,sys_get_temp_dir()))->installed() as $row){try{M\DeploymentPlan::identity($row['identity']);}catch(Throwable){$invalid[]=$row['identity'];}}echo json_encode($invalid);break;
case 'cleanup':
    foreach(['package','module','plugin'] as $type){
        foreach($db->setQuery('SELECT extension_id FROM #__extensions WHERE type='.$db->quote($type)." AND element LIKE '%nwmdeployqa%'")->loadColumn() as $id){$installer=new Joomla\CMS\Installer\Installer();$installer->setDatabase($db);if(!$installer->uninstall($type,(int)$id))throw new RuntimeException('Fixture cleanup failed');}
    }
    $db->setQuery('UPDATE #__extensions SET params='.$db->quote($d['old']['params']).',enabled='.(int)$d['old']['enabled'].' WHERE '.$where)->execute();echo '{"clean":true}';break;
default:throw new RuntimeException('Unknown fixture action');
}
