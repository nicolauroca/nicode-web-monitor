<?php
require __DIR__.'/../tools/AutomaticUpdatePolicy.php';
require __DIR__.'/../tools/CapabilityPolicy.php';
use Nicode\Maintenance\AutomaticUpdatePolicy as P;
use Nicode\Maintenance\CapabilityPolicy as C;
$checks=[];function check($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks[]=$label;}
function rejects(Closure $f,$label){try{$f();}catch(Throwable){check(true,$label);return;}throw new RuntimeException($label);}
$p=['revision'=>str_repeat('a',32),'actor'=>1,'timezone'=>'Europe/Madrid','days'=>[1,2,3,4,5,6,7],'start'=>'03:00','minutes'=>60,'expires_at'=>2000000000,'level'=>'patch',
 'extensions'=>[['id'=>12,'type'=>'plugin','element'=>'example','folder'=>'system','client_id'=>0,'package_id'=>0]],'update_hash'=>str_repeat('1',64),'automatic_hash'=>str_repeat('2',64)];
check(P::clean($p)===$p,'standing approval has a bounded canonical contract');
check(P::validateSummary(P::summary($p))===P::summary($p)&&!isset(P::summary($p)['update_hash']),'public consent has no credential hashes or actor');
foreach([['timezone'=>'Not/AZone'],['days'=>[1,1]],['days'=>['1']],['start'=>'24:00'],['minutes'=>1440],['actor'=>0],['level'=>'major'],['extensions'=>[]],['update_hash'=>'x']] as $change)rejects(fn()=>P::clean(array_replace($p,$change)),'malformed standing consent denied');
$bad=$p;$bad['extensions'][]=$bad['extensions'][0];rejects(fn()=>P::clean($bad),'duplicate local identities denied');
foreach([['1.2.3','1.2.4','patch',true],['1.2.3','1.3.0','patch',false],['1.2.3','1.3.0','minor',true],['1.2.3','2.0.0','minor',false],['1.2.3','1.2.3','patch',false],['1.2.3','1.2.2','minor',false],['1.2','1.2.1','patch',false],['1.2.3','1.2.4-beta','minor',false],['01.2.3','1.2.4','patch',false]] as [$from,$to,$level,$ok])check(P::version($from,$to,$level)===$ok,'version range '.$from.' to '.$to.' '.$level);
$at=(new DateTimeImmutable('2026-12-14 03:15',new DateTimeZone('Europe/Madrid')))->getTimestamp();$w=P::window($p,$at);
check($w&&$w['until']-$w['start']===3600,'local weekly window is computed in the approved timezone');
check(P::window($p,$w['start']-1)===null&&P::window($p,$w['until'])===null,'window boundaries never extend authority');
$overnight=$p;$overnight['start']='23:30';$overnight['minutes']=240;check(P::window($overnight,(new DateTimeImmutable('2026-12-15 01:00',new DateTimeZone('Europe/Madrid')))->getTimestamp())!==null,'cross-midnight window belongs to its starting day');
$dst=$p;$dst['start']='02:30';check(P::window($dst,(new DateTimeImmutable('2027-03-28 03:40',new DateTimeZone('Europe/Madrid')))->getTimestamp())===null,'nonexistent DST start is skipped rather than shifted');
check(P::summaryWindow(P::summary($p),$at)===$w,'Central computes the same period without copying credential hashes');check(P::nextStart(P::summary($p),$w['until'])>$w['until'],'outside a period the next turn is scheduled at a future approved start');$short=$p;$short['expires_at']=$at;check(P::window($short,$at)===null,'standing consent expires even during its scheduled window');
$token=str_repeat('a',64);$s=['automatic_token_hash'=>hash('sha256',$token),'update_token_hash'=>hash('sha256',str_repeat('b',64))];
check(C::authenticate('autoupdates',$token,$s)&&!C::authenticate('updates',$token,$s),'automatic and manual credentials are separate scopes');
$s['update_token_hash']=$s['automatic_token_hash'];check(!C::authenticate('autoupdates',$token,$s),'credential collision disables automation');
echo json_encode(['passed'=>count($checks),'checks'=>$checks]),"\n";
