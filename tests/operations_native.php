<?php
/** Native Joomla 6 ACL, scoped grants, deduplicated incidents, exports and effect reservations. */
if(($argv[2]??'')!=='--allow-disposable-writes')exit(2);
$_SERVER['HTTP_HOST']='localhost';$_SERVER['SCRIPT_NAME']='/index.php';$_SERVER['REQUEST_URI']='/index.php';
define('_JEXEC',1);define('JPATH_BASE',realpath($argv[1]));
require JPATH_BASE.'/includes/defines.php';require JPATH_BASE.'/includes/framework.php';
use Joomla\CMS\Factory;use Joomla\CMS\User\User;use Joomla\Database\DatabaseInterface;
use Nicode\Component\NicodeWebMonitor\Administrator\Service as S;
use Nicode\Plugin\System\NicodeWebMonitor\Transport\ControlEndpoint;
$c=Factory::getContainer();$c->alias('session','session.cli')->alias(Joomla\Session\SessionInterface::class,'session.cli');$app=$c->get(Joomla\CMS\Application\ConsoleApplication::class);Factory::$application=$app;$app->createExtensionNamespaceMap();$app->bootComponent('com_nicodewebmonitor');$app->bootPlugin('nicodewebmonitor','system');
$db=$c->get(DatabaseInterface::class);$fixture=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);$site=(int)$fixture['site'];
$admin=new User((int)$db->setQuery('SELECT user_id FROM #__user_usergroup_map WHERE group_id=8')->loadResult());$reader=new User((int)$fixture['users']['reader']['id']);
$vault=new S\CredentialVault($app->get('secret'));$registry=new S\SiteRegistry($db,$vault,$admin);$other=null;$checks=[];
function check($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks[]=$label;}
function rejects(Closure $f,$label){try{$f();}catch(Throwable){check(true,$label);return;}throw new RuntimeException($label);}
try{
    $other=$registry->add('Private other site','https://other.example.invalid','93.184.216.34','12345678-1234-4123-8123-'.bin2hex(random_bytes(6)),bin2hex(random_bytes(32)));
    check(S\SiteAccess::allows($reader,$site),'explicit membership permits site view');
    check(!S\SiteAccess::allows($reader,$other),'component access never implies another site membership');
    $limited=new S\SiteRegistry($db,$vault,$reader);check(count($limited->all())===1,'directory filters before returning site data');
    rejects(fn()=>$limited->latest($other),'stored inventory cannot bypass site ACL');rejects(fn()=>$limited->inspect($other),'remote inventory cannot bypass site ACL');rejects(fn()=>$limited->find($other),'direct site ID cannot bypass site ACL');
    rejects(fn()=>(new S\Reports($db,$reader))->csv($other,30),'export applies site ACL');
    rejects(fn()=>(new S\PublicMonitor($db,$reader))->recent($other),'public history applies site ACL');
    $row=$db->setQuery('SELECT * FROM #__nwm_sites WHERE id='.$site)->loadAssoc();$proof=$vault->open($row['site_id'],$row['credential']);$token=bin2hex(random_bytes(32));$grant=['site_id'=>$row['site_id'],'capability'=>'actions','credential'=>$token,'grant_id'=>bin2hex(random_bytes(32))];$calls=0;
    $grants=new S\CapabilityGrants($db,$vault,function($s,$g)use(&$calls){$calls++;return true;});
    rejects(fn()=>$grants->claim($grant,str_repeat('0',64)),'invalid connection proof rejected before callback');check($calls===0,'unauthenticated grant makes no callback');
    rejects(fn()=>$grants->claim($grant,$proof,true),'HTTP enrollment cannot choose local grant transport');
    check($grants->claim($grant,$proof)['ok'],'verified local consent stages a scoped grant');
    check(!$db->setQuery('SELECT credential FROM #__nwm_action_credentials WHERE site='.$site)->loadResult(),'staging cannot activate maintenance');
    rejects(fn()=>$grants->accept($site,'actions',$grant['grant_id'],$reader,true),'inventory reader cannot accept maintenance');
    rejects(fn()=>$grants->accept($site,'actions',$grant['grant_id'],$admin,false),'acceptance requires explicit confirmation');
    $grants->accept($site,'actions',$grant['grant_id'],$admin,true);$sealed=$db->setQuery('SELECT credential FROM #__nwm_action_credentials WHERE site='.$site)->loadResult();check($sealed!==$token&&$vault->open($row['site_id'].':actions',$sealed)===$token,'grant uses encrypted purpose-bound storage');
    $grants->claim($grant,$proof);check((int)$grants->pending($site,$admin)[0]['accepted_at']>0,'same claim replay preserves acceptance');
    rejects(fn()=>$vault->open($row['site_id'].':backup',$sealed),'credential cannot cross encryption scopes');
    $params=['site_id'=>$row['site_id'],'action_token_hash'=>hash('sha256',$token),'token_hash'=>hash('sha256',$proof)];$endpoint=new ControlEndpoint($params);$server=['HTTPS'=>'on','REQUEST_METHOD'=>'POST','CONTENT_TYPE'=>'application/json','HTTP_AUTHORIZATION'=>'Bearer '.$token];$effects=0;$provider=function()use(&$effects){$effects++;return ['status'=>'complete'];};
    $request=['site_id'=>$row['site_id'],'action'=>'cache_clear','groups'=>['com_content'],'confirmed'=>true];
    check($endpoint->handle($server,[],json_encode($request),$provider)[0]===200&&$effects===1,'scoped confirmed action dispatches once');
    check($endpoint->handle([...$server,'HTTP_AUTHORIZATION'=>'Bearer '.$proof],[],json_encode($request),$provider)[0]===401&&$effects===1,'inventory credential cannot execute actions');
    check($endpoint->handle($server,[],json_encode([...$request,'confirmed'=>false]),$provider)[0]===400&&$effects===1,'missing confirmation produces no effect');
    check($endpoint->handle($server,[],json_encode([...$request,'path'=>'/tmp']),$provider)[0]===400&&$effects===1,'arbitrary action fields rejected');
    check($endpoint->handle([...$server,'HTTPS'=>'off'],[],json_encode($request),$provider)[0]===403,'plain HTTP rejected');
    $incidents=new S\Incidents($db,$admin);$incidents->observe($site,'public_http',false,'critical');check(!$incidents->recent($site),'healthy baseline creates no recovery');
    $incidents->observe($site,'public_http',true,'critical');$incidents->observe($site,'public_http',true,'critical');$incidents->observe($site,'public_http',null,'critical');check(count($incidents->recent($site))===1,'duplicates and unobserved periods do not recover incidents');
    $incidents->observe($site,'public_http',false,'critical');check(count($incidents->recent($site))===2,'known recovery creates one event');
    $sends=0;$delivery=new S\EventDelivery($db,$vault,$admin,function()use(&$sends){$sends++;throw new RuntimeException('Lost SMTP acknowledgement');});$delivery->save($site,true,'qa@example.invalid','', '',true);
    check($delivery->run()['attempted']===0,'new channel does not send historical events');
    $incidents->observe($site,'public_http',true,'critical');check($delivery->run()['uncertain']===1&&$sends===1,'lost delivery remains durable uncertainty');check($delivery->run()['attempted']===0&&$sends===1,'uncertain delivery is never resent automatically');
    $coverage=S\PublicMonitor::coverage([['observed_at'=>100,'state'=>'up'],['observed_at'=>130,'state'=>'down']],100,300,30);check($coverage['up_seconds']===30&&$coverage['down_seconds']===60&&$coverage['unknown_seconds']===110,'availability excludes unobserved gaps');
    check((new S\PublicMonitor($db,$admin))->run($site)['status']==='disabled','public probing is opt-in');
    $incidents->observe($site,'storage',true);$incidents->evaluate($site,[...$row,'check_state'=>'stale']);
    check($db->setQuery("SELECT state FROM #__nwm_incidents WHERE site=".$site." AND code='storage'")->loadResult()==='open','stale inventory cannot recover a storage incident from cached observations');
    $reports=new S\Reports($db,$admin);check(str_starts_with(S\Reports::cell('  =HYPERLINK("bad")'),"'"),'CSV escapes spreadsheet formula prefixes');check(str_contains($reports->csv($site,30),'inventory_observed_at'),'report includes dated observation metadata');
    $metadata=new S\Portfolio($db,$admin);$metadata->save($site,'QA site','Client A',['critical','joomla'],'Host A');check($metadata->read($site)['client']==='Client A','portfolio metadata persists independently of credentials');
    rejects(fn()=>(new S\Portfolio($db,$reader))->save($site,'Changed','',[],''),'ordinary readers cannot change client assignment');
    $path=sys_get_temp_dir().'/nwm-safe-config-'.bin2hex(random_bytes(8)).'.php';file_put_contents($path,'<?php class JConfig {}');$config=new Joomla\Registry\Registry(['secret'=>'PRIVATE','offline'=>false]);
    try{
        $before=\Nicode\Component\NicodeConnector\Administrator\Service\SafeConfiguration::read($path,$config);check(!str_contains(json_encode($before),'PRIVATE'),'configuration preview excludes secrets');
        rejects(fn()=>\Nicode\Component\NicodeConnector\Administrator\Service\SafeConfiguration::apply($path,$config,$before['revision'],['secret'=>'remote']),'configuration secrets cannot be modified');
        $after=\Nicode\Component\NicodeConnector\Administrator\Service\SafeConfiguration::apply($path,$config,$before['revision'],['offline'=>true]);check($after['values']['offline']===true,'allowlisted change is written atomically');
        rejects(fn()=>\Nicode\Component\NicodeConnector\Administrator\Service\SafeConfiguration::apply($path,$config,$before['revision'],['offline'=>false]),'concurrent or repeated stale change cannot overwrite current configuration');
    }finally{unlink($path);}
    $many=[];for($n=1;$n<=80;$n++)$many[]=['id'=>$n,'label'=>'Site '.str_pad((string)$n,3,'0',STR_PAD_LEFT),'base_url'=>'https://example.invalid','client'=>$n===80?'Target client':'Another client','tags'=>'[]','server_group'=>'','check_state'=>'recent_complete','health'=>['tone'=>'neutral']];
    $selection=S\Fleet::select($many,['search'=>'Target client']);check($selection['total']===1&&$selection['rows'][0]['id']===80,'directory searches every row before pagination');
    $selection=S\Fleet::select($many,['page'=>2]);check(count($selection['rows'])===25&&$selection['rows'][0]['id']===26,'directory sorts all matches and bounds each page');
    $selection=S\Fleet::select($many,['page'=>999]);check($selection['page']===4&&count($selection['rows'])===5,'directory clamps an invalid page without losing matches');
    $record=['id'=>'GHSA-synthetic','summary'=>'Synthetic advisory','affected'=>[['package'=>['ecosystem'=>'Packagist','name'=>'joomla/joomla-cms'],'ranges'=>[['type'=>'SEMVER','events'=>[['introduced'=>'6.1.0'],['fixed'=>'6.2.1']]]]]]];
    check(count(S\Advisories::match([$record],'6.2.0'))===1&&S\Advisories::match([$record],'6.2.1')===[],'advisory matching excludes fixed versions');
    $record['affected'][0]['package']['name']='unrelated/joomla';check(S\Advisories::match([$record],'6.2.0')===[],'similar package names never produce advisory matches');
    $effects=0;$jobs=new S\Jobs($db,$vault,$admin,function($job,$actor)use(&$effects,$db){$effects++;check($db->setQuery('SELECT state FROM #__nwm_jobs WHERE id='.(int)$job['id'])->loadResult()==='uncertain','job uncertainty is durable before dispatch');return false;});
    rejects(fn()=>$jobs->enqueue([$site],'cache',[],time(),false),'batch requires explicit confirmation');
    $jobs->enqueue([$site],'cache',[],time(),true);check($jobs->run()['status']==='uncertain'&&$effects===1,'unconfirmed job result retains uncertainty');check($jobs->run()['processed']===0&&$effects===1,'uncertain job cannot be replayed automatically');
    $jobs->enqueue([$site],'inventory',[],time(),true);$jobId=(int)$db->setQuery('SELECT MAX(id) FROM #__nwm_jobs')->loadResult();$jobs->change($jobId,'paused');check($jobs->run()['processed']===0,'paused job cannot execute');$jobs->change($jobId,'pending');
    $db->setQuery('UPDATE #__nwm_jobs SET actor='.(int)$reader->id.' WHERE id='.$jobId)->execute();check($jobs->run()['processed']===0&&$effects===1&&$db->setQuery('SELECT state FROM #__nwm_jobs WHERE id='.$jobId)->loadResult()==='revoked','execution rechecks current actor permissions');
    $initialSchedule=(int)$db->setQuery('SELECT MAX(id) FROM #__nwm_report_schedules')->loadResult();$deliveries=0;
    try{
        $schedules=new S\ReportSchedules($db,$admin,function($recipient,$csv)use(&$deliveries,$db){$deliveries++;check(str_contains($csv,'inventory_observed_at'),'scheduled report retains observation dates');check($db->setQuery('SELECT last_state FROM #__nwm_report_schedules ORDER BY id DESC')->loadResult()==='uncertain','scheduled report reserves delivery before SMTP');throw new RuntimeException('Lost SMTP acknowledgement');});
        $schedules->create('Client A','qa@example.invalid',30,86400,true);$db->setQuery('UPDATE #__nwm_report_schedules SET next_run='.(time()-1).' WHERE id>'.$initialSchedule)->execute();check($schedules->run()['status']==='uncertain'&&$deliveries===1,'scheduled report records uncertain delivery');check($schedules->run()['status']==='idle'&&$deliveries===1,'same reporting period never retries uncertain delivery');
    }finally{$db->setQuery('DELETE FROM #__nwm_report_schedules WHERE id>'.$initialSchedule)->execute();}
    $db->transactionStart(true);try{
        $centralChannel=new S\ReleaseChannel($db,'nicodemonitor');$connectorChannel=new S\ReleaseChannel($db,'nicodeconnector');$oldCentral=$centralChannel->state();$global=$db->setQuery("SELECT params FROM #__extensions WHERE type='component' AND element='com_installer'")->loadResult();
        $connectorChannel->save($admin,'development',true);check($connectorChannel->state()==='development'&&$centralChannel->state()===$oldCentral,'package channels remain independent');check($global===$db->setQuery("SELECT params FROM #__extensions WHERE type='component' AND element='com_installer'")->loadResult(),'development channel never relaxes other vendors minimum stability');
    }finally{$db->transactionRollback(true);}
    $db->transactionStart(true);try{
        $health=new S\CentralHealth($db);rejects(fn()=>$health->rotate($reader,true),'observer token rotation requires local root');
        $observer=$health->rotate($admin,true);$server=['HTTPS'=>'on','REQUEST_METHOD'=>'GET','HTTP_AUTHORIZATION'=>'Bearer '.$observer];
        $result=$health->read($server,[]);check($result[0]===200&&array_keys($result[1])===['ok','schema','observed_at','scheduler'],'observer exposes scheduler state without site or inventory data');
        check($health->read([...$server,'HTTP_AUTHORIZATION'=>'Bearer '.$proof],[])[0]===401,'inventory token cannot read observer endpoint');
        check($health->read([...$server,'HTTPS'=>'off'],[])[0]===403&&$health->read([...$server,'REQUEST_METHOD'=>'POST'],[])[0]===405,'observer rejects HTTP and write requests');
    }finally{$db->transactionRollback(true);}
    echo json_encode(['passed'=>count($checks),'checks'=>$checks]);
}finally{
    if($other)$registry->remove($other);
    foreach(['capability_grants','action_credentials','event_delivery','incident_events','incidents','integrations','site_metadata','jobs'] as $name){
        if($name==='event_delivery')$db->setQuery('DELETE d FROM #__nwm_event_delivery d JOIN #__nwm_incident_events e ON e.id=d.event WHERE e.site='.$site)->execute();
        else $db->setQuery('DELETE FROM #__nwm_'.$name.' WHERE site='.$site)->execute();
    }
}
