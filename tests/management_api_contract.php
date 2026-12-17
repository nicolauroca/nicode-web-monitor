<?php
declare(strict_types=1);
require __DIR__.'/../tools/ManagementApi.php';
use Nicode\Maintenance\ManagementApi as A;
$checks=[];
function check($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks[]=$label;}
function reject(Closure $f,$label){try{$f();}catch(InvalidArgumentException){check(true,$label);return;}throw new RuntimeException($label);}
check(A::ids([3,1,3])===[1,3],'site selection is fixed, sorted and unique');
foreach([[],[0],['1'],[1.0],range(1,101),['url'=>'https://example.org']] as $bad)reject(fn()=>A::ids($bad),'invalid or unbounded site selection');
check(A::scopes(['sites.read','inventory.refresh','sites.read'])===['inventory.refresh','sites.read'],'scope vocabulary normalized');
foreach([[],['admin'],['sites.read',null],[[]]] as $bad)reject(fn()=>A::scopes($bad),'invalid scope rejected');
foreach(['../x',str_repeat('A',32),str_repeat('a',33),[]] as $bad)reject(fn()=>A::id($bad),'invalid API identifier rejected');
$v=['kind'=>'inventory','sites'=>[2,1],'payload'=>[],'scheduled_at'=>time()];$p=A::command($v);check($p['scope']==='inventory.refresh'&&$p['sites']===[1,2],'inventory plan uses the existing monitor permission');
foreach([['kind'=>[]],['kind'=>'shell'],['payload'=>['command'=>'whoami']],['sites'=>range(1,21)],['scheduled_at'=>'tomorrow']] as $bad)reject(fn()=>A::command(array_replace($v,$bad)),'arbitrary action or invalid plan rejected');
reject(fn()=>A::command($v+['url'=>'https://example.org']),'unknown plan fields rejected');
$v['kind']='backup';$v['payload']=['profile'=>1];check(A::command($v)['scope']==='backups.create','backup has a separate delegation scope');
$v['payload']=['profile'=>'1'];reject(fn()=>A::command($v),'backup profile requires a positive integer');
$v=['kind'=>'update','sites'=>[1],'payload'=>['review_hash'=>str_repeat('a',64),'operation'=>'prepared-update-id'],'scheduled_at'=>time()];$p=A::command($v);check(array_keys($p['payload'])===['operation','review_hash'],'native exact review is normalized before idempotency hashing');
$v['payload']['review_hash']='';reject(fn()=>A::command($v),'unreviewed updates cannot enter API planning');
echo json_encode(['passed'=>count($checks),'checks'=>$checks],JSON_PRETTY_PRINT),"\n";
