<?php
require __DIR__.'/../extensions/plg_console_nicodewebmonitor/src/Inventory/InventorySchema.php';
require __DIR__.'/../extensions/com_nicodewebmonitor/administrator/src/Service/InventoryDiff.php';
use Nicode\Plugin\Console\NicodeWebMonitor\Inventory\InventorySchema as Schema;
use Nicode\Component\NicodeWebMonitor\Administrator\Service\InventoryDiff as Diff;
$checks=[];function check($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks[]=$label;}
function item($element='com_example',$type='component',$client=1,$folder=''):array{return ['id'=>100,'name'=>'Example','type'=>$type,'element'=>$element,'folder'=>$folder,'client_id'=>$client,'package_id'=>0,'enabled'=>true,'version'=>['status'=>'available','value'=>'1.0.0']];}
function clean(array $sections,int $offset):array{
 $all=[];foreach(Schema::categories() as $key=>$v)$all[$key]=['status'=>'denied','data'=>null];
 foreach($sections as $key=>$data)$all[$key]=['status'=>'available','data'=>$data];
 return Schema::normalise(['schema_version'=>2,'status'=>'complete','execution_context'=>'local_cli','collected_at'=>gmdate('Y-m-d\TH:i:s\Z',time()+$offset),'capabilities'=>['remote_inventory'=>false,'remote_updates'=>false,'remote_backups'=>false],'sections'=>$all],['local_cli']);
}
$base=['joomla'=>['version'=>'6.2.0'],'runtime'=>['php_version'=>'8.3.30'],'database'=>['version'=>'10.4.28','server_type'=>'mariadb'],
 'configuration'=>['offline'=>false,'gzip'=>false],'security'=>['debug'=>false,'force_ssl'=>2],
 'extensions'=>['items'=>[item()],'total'=>1,'truncated'=>false]];
$before=clean($base,-120);$after=clean($base,-60);
check(Diff::compare(null,$after)===[],'initial observation is a baseline');check(Diff::compare($before,$after)===[],'identical facts do not emit changes');
$changed=$base;$changed['joomla']['version']='6.2.1';$changed['runtime']['php_version']='8.4.0';$changed['database']['version']='11.4.0';
check(count(Diff::compare($before,clean($changed,-60)))===3,'installed Joomla PHP and DB versions are compared');
$context=clean($changed,-60);$context['execution_context']='local_web';check(count(Diff::compare($before,$context))===2,'switching web and CLI contexts is not a PHP upgrade');
$context=clean($changed,-60);$context['sections']['runtime']['data']['sapi']='cgi-fcgi';check(count(Diff::compare($before,$context))===2,'different PHP SAPI starts a new runtime reference');
$old=$before;$old['sections']['security']['data']['display_errors']=false;$context=$after;$context['execution_context']='local_web';$context['sections']['security']['data']['display_errors']=true;
check(Diff::compare($old,$context)===[],'web and CLI error visibility is not reported as a security configuration change');
$changed=$base;$changed['configuration']['offline']=true;$changed['security']['debug']=true;
check(count(Diff::compare($before,clean($changed,-60)))===2,'known configuration and security values retain typed changes');
$changed=$base;$changed['security']['debug']=null;check(Diff::compare($before,clean($changed,-60))===[],'unknown scalar is not a changed value');
$changed=$base;$changed['configuration']['sitename']='private';$changed['runtime']['memory_used_bytes']=123;$changed['runtime']['loaded_extensions']=['curl'];$changed['security']['https_observed']=true;
check(Diff::compare($before,clean($changed,-60))===[],'names process measurements and transport context are not tracked');
$changed=$base;$changed['extensions']['items'][0]['version']['value']='2.0.0';$changed['extensions']['items'][0]['enabled']=false;
$events=Diff::compare($before,clean($changed,-60));check(count($events)===2&&$events[0]['field']==='version'&&$events[1]['field']==='enabled','extension version and activation are separate facts');
$changed=$base;$changed['extensions']['items'][0]['id']=999;check(Diff::compare($before,clean($changed,-60))===[],'database row IDs do not define extension identity');
$changed=$base;$changed['extensions']['items'][0]['name']='Renamed';check(Diff::compare($before,clean($changed,-60))===[],'display-name changes do not become installation events');
$changed=$base;$changed['extensions']['items'][0]['version']=['status'=>'unknown','value'=>null];check(Diff::compare($before,clean($changed,-60))===[],'missing manifest version does not invent an update');
$changed['extensions']['items'][0]['enabled']=false;check(count(Diff::compare($before,clean($changed,-60)))===1,'known activation can change despite unknown version');
$changed=$base;$changed['extensions']['items'][]=item('mod_example','module',0);$changed['extensions']['total']=2;
$events=Diff::compare($before,clean($changed,-60));check(count($events)===1&&$events[0]['kind']==='added','complete extension inventory proves an addition');
$empty=$base;$empty['extensions']=['items'=>[],'total'=>0,'truncated'=>false];$events=Diff::compare($before,clean($empty,-60));check(count($events)===1&&$events[0]['kind']==='removed','complete empty inventory proves a removal');
foreach(['truncated','total','duplicate','identity','activation'] as $problem){
 $changed=$base;
 if($problem==='truncated')$changed['extensions']['truncated']=true;
 if($problem==='total')$changed['extensions']['total']=2;
 if($problem==='duplicate'){$changed['extensions']['items'][]=item();$changed['extensions']['total']=2;}
 if($problem==='identity')$changed['extensions']['items'][0]['element']=null;
 if($problem==='activation')$changed['extensions']['items'][0]['enabled']=null;
 $bad=clean($changed,-60);check(Diff::compare($before,$bad)===[]&&Diff::coverage($bad)['extensions']==='incomplete','unprovable extension list is incomplete: '.$problem);
 check(Diff::compare($bad,$after)===[],'incomplete baseline cannot prove later installation: '.$problem);
}
$changed=$after;$changed['sections']['extensions']=['status'=>'denied','reason'=>'sharing_disabled','data'=>null];check(Diff::compare($before,$changed)===[],'revoked sharing is never an uninstall');
$changed['sections']['extensions']['status']='unavailable';check(Diff::compare($before,$changed)===[],'unavailable collection is never an uninstall');
$changed=$base;$changed['joomla']['version']='6.2.1';
foreach([-121,-120,120] as $at)check(Diff::compare($before,clean($changed,$at))===[],'unordered repeated or future date does not assert a change: '.$at);
$changed=$base;$changed['extensions']['items'][0]['client_id']=0;$events=Diff::compare($before,clean($changed,-60));check(count($events)===2,'client is part of extension identity');
$changed=$base;$changed['extensions']['items'][0]['parameters']=['password'=>'DO_NOT_STORE'];$changed['extensions']['items'][0]['version']['value']='1.1.0';
check(!str_contains(json_encode(Diff::compare($before,clean($changed,-60))),'DO_NOT_STORE'),'non-schema parameters never enter change records');
check(Diff::coverage($before)['configuration']==='incomplete'&&Diff::coverage($before)['extensions']==='available','coverage distinguishes incomplete scalar and complete extension sections');
echo json_encode(['passed'=>count($checks),'checks'=>$checks],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE),"\n";
