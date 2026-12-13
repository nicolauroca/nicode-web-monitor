<?php
/** Pure adversarial checks: planning never turns stale, denied or ambiguous data into authorization. */
require __DIR__.'/../tools/UpdateReview.php';
require __DIR__.'/../extensions/plg_console_nicodewebmonitor/src/Inventory/InventorySchema.php';
class_alias(\Nicode\Plugin\Console\NicodeWebMonitor\Inventory\InventorySchema::class, 'Nicode\\Component\\NicodeWebMonitor\\Administrator\\Service\\InventorySchema');
require __DIR__.'/../extensions/com_nicodewebmonitor/administrator/src/Service/UpdateCatalog.php';
require __DIR__.'/../extensions/plg_system_nicodewebmonitor/src/Transport/UpdateEndpoint.php';
class_alias(\Nicode\Maintenance\UpdateReview::class, 'Nicode\\Plugin\\System\\NicodeWebMonitor\\Maintenance\\UpdateReview');
use Nicode\Maintenance\UpdateReview;
use Nicode\Component\NicodeWebMonitor\Administrator\Service\UpdateCatalog;
use Nicode\Plugin\System\NicodeWebMonitor\Transport\UpdateEndpoint;
$checks=[];
function check($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks[]=$label;}
function rejects(Closure $f,$label){try{$f();throw new LogicException('Expected rejection');}catch(UnexpectedValueException){check(true,$label);}}
$now=time(); $date=gmdate('Y-m-d\TH:i:s\Z',$now);
$offer=['extension_id'=>10,'name'=>'Example <script>unsafe</script>','type'=>'plugin','element'=>'example','current_version'=>'1.0.0','version'=>'1.1.0'];
$observation=['ok'=>true,'received_at'=>$date,'inventory'=>['collected_at'=>$date,'sections'=>['updates'=>['status'=>'available',
    'data'=>['items'=>[$offer,$offer],'total'=>2,'enabled_sources'=>2,'oldest_checked_at'=>$date,'last_checked_at'=>$date,'truncated'=>false]]]]];
$catalog=UpdateCatalog::read($observation,$now);
check($catalog['state']==='observed' && count($catalog['items'])===1,'identical offers deduplicate');
$old=$observation;$old['inventory']['sections']['updates']['data']['oldest_checked_at']=gmdate('Y-m-d\TH:i:s\Z',$now-86401);
check(UpdateCatalog::read($old,$now)['state']==='stale','oldest provider controls freshness, not most recent provider');
$old=$observation;$old['inventory']['collected_at']=gmdate('Y-m-d\TH:i:s\Z',$now-86401);
check(UpdateCatalog::read($old,$now)['state']==='stale','new receipt cannot freshen an old collection');
$old=$observation;$old['received_at']=gmdate('Y-m-d\TH:i:s\Z',$now+1000);
check(UpdateCatalog::read($old,$now)['state']==='stale','future receipt is not fresh');
$old=$observation;$old['inventory']['sections']['updates']['data']['enabled_sources']=0;
check(UpdateCatalog::read($old,$now)['state']==='stale','no enabled source is not up to date');
$denied=$observation;$denied['inventory']['sections']['updates']=['status'=>'denied','data'=>null];
check(UpdateCatalog::read($denied,$now)['state']==='denied' && UpdateCatalog::read($denied,$now)['items']===[],'denied data has no offers');
check(UpdateCatalog::read(['ok'=>false],$now)['state']==='unavailable','missing snapshot is explicit');
$other=$observation;$other['inventory']['sections']['updates']['data']['items'][]=array_replace($offer,['version'=>'1.2.0']);
$ambiguous=UpdateCatalog::read($other,$now)['items'][0];
check($ambiguous['state']==='ambiguous' && $ambiguous['to']===null,'different offers require local review rather than silently choosing a version');
$other=$observation;$other['inventory']['sections']['updates']['data']['items']=[array_replace($offer,['current_version'=>null])];
check(UpdateCatalog::read($other,$now)['items'][0]['state']==='unknown','unknown installed version is not a valid update');
$other=$observation;$other['inventory']['sections']['updates']['data']['items']=[array_replace($offer,['version'=>'1.0.0'])];
check(UpdateCatalog::read($other,$now)['items']===[],'already installed offers are discarded');
$identity=['type'=>'plugin','element'=>'example','folder'=>'system','client_id'=>0];
$permit=['identity'=>$identity,'expires_at'=>$now+600,'plan'=>['extension_id'=>10,'from'=>'1.0.0','to'=>'1.1.0','package_sha256'=>str_repeat('a',64)]];
$review=UpdateReview::project($permit,str_repeat('b',64),true,true);
check(UpdateCatalog::matches($catalog['items'][0],$review),'matching offer uses installed identity and exact versions');
check(!UpdateCatalog::matches($ambiguous,$review),'ambiguous offer cannot match prepared plan');
$wrong=$review;$wrong['review']['identity']['element']='other';
check(!UpdateCatalog::matches($catalog['items'][0],$wrong),'same numeric ID cannot match another element');
foreach ([['plan','to','0.9'],['plan','package_sha256','bad'],['review','hash','bad'],['review','offline',1],['review','expires_at','600'],['review','maintenance_available',null]] as [$section,$field,$value]) {
    $bad=$review;$bad[$section][$field]=$value;rejects(fn()=>UpdateReview::validate($bad),'invalid '.$field.' rejected');
}
$bad=$review;$bad['review']['identity']['element']='../../outside';rejects(fn()=>UpdateReview::validate($bad),'identity traversal rejected');
$bad=$review;$bad['review']['targets']=[['identity'=>$identity,'from'=>'1.0','to'=>'1.1']];rejects(fn()=>UpdateReview::validate($bad),'single extension cannot hide compound targets');
$extra=$review;$extra['internal_path']='private';$extra['review']['credential']='secret';$extra['plan']['download_url']='private';
check(UpdateReview::validate($extra)===$review,'review strips paths credentials and URLs');
$site='12345678-1234-4123-8123-123456789012';$token=str_repeat('1',64);$calls=[];
$endpoint=new UpdateEndpoint($site,hash('sha256',$token),[]);
$server=['HTTPS'=>'on','REQUEST_METHOD'=>'GET','HTTP_AUTHORIZATION'=>'Bearer '.$token];
$provider=function($id,$execute,$preview,$hash)use(&$calls,$review){$calls[]=[$id,$execute,$preview,$hash];return $id===''?['items'=>[['operation'=>'prepared-example']+$review],'truncated'=>false]:$review;};
$query=['site_id'=>$site,'operation'=>'prepared-example','action'=>'review'];
$reply=$endpoint->handle($server,$query,'',$provider);
check($reply[0]===200 && $reply[1]['status']==='prepared' && $calls===[['prepared-example',false,true,null]],'review is read only and explicit');
$reply=$endpoint->handle($server,['site_id'=>$site,'action'=>'preparations'],'',$provider);
check($reply[0]===200 && count($reply[1]['items'])===1 && end($calls)===['',false,true,null],'discovery never selects an execution');
check($endpoint->handle($server,array_replace($query,['action'=>'status']),'',$provider)[0]===409,'status cannot accept a preparation as an executed receipt');
$post=$server+['CONTENT_TYPE'=>'application/json'];$post['REQUEST_METHOD']='POST';
$request=['site_id'=>$site,'operation'=>'prepared-example','action'=>'update','confirmed'=>true];$before=count($calls);
check($endpoint->handle($post,[],json_encode($request),$provider)[0]===400 && count($calls)===$before,'execution without reviewed fingerprint never calls provider');
$request['review_hash']=str_repeat('b',64);
check($endpoint->handle($post,[],json_encode($request),$provider)[0]===409,'execution cannot masquerade as successful preparation');
check($endpoint->handle($server,['site_id'=>$site,'action'=>'preparations','url'=>'https://example.invalid'],'',$provider)[0]===400,'discovery refuses arbitrary input');
check((new UpdateEndpoint($site,hash('sha256',$token),[hash('sha256',$token)]))->handle($server,$query,'',$provider)[0]===503,'shared read and maintenance secrets remain forbidden');
echo json_encode(['passed'=>count($checks),'checks'=>$checks],JSON_UNESCAPED_UNICODE)."\n";
