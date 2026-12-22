<?php
/** Disposable native provider preparation with a local TLS vendor; never installs an update. */
if(($argv[2]??'')!=='--allow-disposable-writes')exit(2);
$_SERVER['HTTP_HOST']='localhost';$_SERVER['REQUEST_URI']='/cli';$_SERVER['HTTPS']='on';
define('_JEXEC',1);define('JPATH_BASE',realpath($argv[1]));require JPATH_BASE.'/includes/defines.php';require JPATH_BASE.'/includes/framework.php';
use Joomla\CMS\Factory;use Joomla\Database\DatabaseInterface;
use Nicode\Plugin\System\NicodeWebMonitor\Maintenance as M;
$c=Factory::getContainer();$c->alias('session','session.cli')->alias(Joomla\Session\SessionInterface::class,'session.cli');$app=$c->get(Joomla\CMS\Application\ConsoleApplication::class);Factory::$application=$app;$app->createExtensionNamespaceMap();$app->bootPlugin('nicodewebmonitor','system');
$db=$c->get(DatabaseInterface::class);$d=json_decode(stream_get_contents(STDIN),true,16,JSON_THROW_ON_ERROR);
if(parse_url($d['url'],PHP_URL_HOST)!=='localhost'||!is_dir($d['storage']))throw new RuntimeException('Local fixture required');
$http=new Nicode\Plugin\System\NicodeWebMonitor\Connection\SafeHttp($d['ca'],['127.0.0.1'],static fn()=>'127.0.0.1');
$checks=[];function check($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks[]=$label;}
$core=(int)$db->setQuery("SELECT extension_id FROM #__extensions WHERE type='file' AND element='joomla'")->loadResult();
$extension=(int)$d['extension'];
foreach(['update_sites','update_sites_extensions'] as $name){$ddl=$db->setQuery('SHOW CREATE TABLE #__'.$name)->loadRow()[1];$db->setQuery(preg_replace('/^CREATE TABLE /','CREATE TEMPORARY TABLE ',$ddl))->execute();}
try{
    foreach([[$core,'core.xml'],[$extension,'extension.xml']] as [$id,$feed]){
        $row=(object)['name'=>'Disposable TLS vendor','type'=>'extension','location'=>$d['url'].'/'.$feed,'enabled'=>1,'last_check_timestamp'=>0,'extra_query'=>''];$db->insertObject('#__update_sites',$row,'update_site_id');
        $link=(object)['update_site_id'=>$row->update_site_id,'extension_id'=>$id];$db->insertObject('#__update_sites_extensions',$link);
    }
    foreach(['prepared','journal','gate'] as $name)mkdir($d['storage'].'/'.$name,0700);
    $settings=['update_storage'=>$d['storage'],'maintenance_storage'=>$d['storage'].'/gate','writers_stopped'=>true,'recovery_verified'=>true,'maintenance_window_until'=>time()+900,'extension_window_until'=>time()+3600];
    $providers=new M\ProviderUpdates($db,$http,JVERSION);$offers=$providers->offers($extension);check(count($offers)===1&&$offers[0]['to']==='1.1.0','registered native extension provider supplies exact offer');
    try{$providers->prepare($extension,'1.0.0','1.1.0',$settings,false);throw new LogicException('Online accepted');}catch(RuntimeException){check(true,'online preparation is blocked before download');}
    $result=$providers->prepare($extension,'1.0.0','1.1.0',$settings,true);check($result['plan']['to']==='1.1.0','TLS download becomes a reviewed native extension preparation');
    $op=$result['operation'];check(is_file($d['storage'].'/prepared/'.$op.'/permit.json')&&!is_dir($d['storage'].'/journal/'.$op),'preparation persists a permit without installation reservation');
    check($result['review']['expires_at']>time()+3000,'registered provider honors the longer locally authorized extension window');
    $version=json_decode($db->setQuery('SELECT manifest_cache FROM #__extensions WHERE extension_id='.$extension)->loadResult(),true)['version'];check($version==='1.0.0','preparation never changes installed extension');
    Factory::getConfig()->set('offline',true);
    $provider=new M\CoreProvider($db,$settings,$http);$coreOffer=$provider->offers();check(count($coreOffer)===1&&$coreOffer[0]['to']===$d['core_to'],'registered core provider supplies exact version');
    $prepared=$provider->prepare(JVERSION,$d['core_to'],true);$dir=$d['storage'].'/core/'.$prepared['operation'];
    check($prepared['status']==='prepared'&&$prepared['plan']['to']===$d['core_to']&&is_file($dir.'/package.zip'),'official core package is downloaded checked and prepared through installed service');
    check(!file_exists($dir.'/queued.json')&&!file_exists($d['storage'].'/gate/owner.json'),'core preparation never queues or reserves execution');
    check(M\InstalledCore::inspect()['runtime_version']===JVERSION,'core preparation leaves current runtime unchanged');
    $db->setQuery('UPDATE #__update_sites s JOIN #__update_sites_extensions x ON x.update_site_id=s.update_site_id SET s.location='.$db->quote($d['url'].'/core-major.xml').' WHERE x.extension_id='.$core)->execute();
    check($provider->offers()===[],'registered feed cannot offer a major core upgrade');
    try{$provider->prepare(JVERSION,$d['blocked_core_version'],true);throw new LogicException('Major core upgrade accepted');}catch(RuntimeException){check(true,'major core upgrade is refused before download or reservation');}
    $db->setQuery('UPDATE #__update_sites s JOIN #__update_sites_extensions x ON x.update_site_id=s.update_site_id SET s.location='.$db->quote($d['url'].'/slow.xml').' WHERE x.extension_id='.$extension)->execute();$start=hrtime(true);
    try{(new M\ProviderUpdates($db,$http,JVERSION,150))->offers($extension);throw new LogicException('Provider ignored network budget');}catch(RuntimeException){check((hrtime(true)-$start)/1000000<900,'one real slow TLS feed cannot overrun the aggregate provider network budget');}
    echo json_encode(['passed'=>count($checks),'checks'=>$checks]);
}finally{foreach(['update_sites_extensions','update_sites'] as $name)$db->setQuery('DROP TEMPORARY TABLE #__'.$name)->execute();}
