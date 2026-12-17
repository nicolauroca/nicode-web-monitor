<?php
declare(strict_types=1);
require __DIR__.'/../tools/AdminAccess.php';
require __DIR__.'/../tools/CapabilityPolicy.php';
use Nicode\Maintenance\AdminAccess as A;
use Nicode\Maintenance\CapabilityPolicy as P;
$checks=[];
function check(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException($label);$checks[]=$label;}
function reject(Closure $f,string $label):void{try{$f();}catch(Throwable){check(true,$label);return;}throw new RuntimeException($label);}
$op='access-'.str_repeat('a',32);
check(A::operation($op)===$op,'bounded operation identity');
foreach(['../x','access-'.str_repeat('A',32),$op.'x'] as $bad)reject(fn()=>A::operation($bad),'invalid operation rejected');
$receipt=['operation'=>$op,'state'=>'issued','issued_at'=>time(),'expires_at'=>time()+120,'session_expires_at'=>0,'account'=>'Operador','mfa_required'=>true,'reason'=>'','verifier'=>'must never leave'];
check(!isset(A::receipt($receipt,$op)['verifier']),'receipt strips untrusted secret fields');
reject(fn()=>A::receipt(array_replace($receipt,['state'=>'authenticated']),$op),'unknown state rejected');
reject(fn()=>A::receipt(array_replace($receipt,['expires_at'=>'123']),$op),'receipt timestamps require integers');
$batch=['epoch'=>str_repeat('a',32),'revision'=>str_repeat('b',64),'oldest'=>1,'latest'=>1,'after'=>0,'next'=>1,'dropped'=>0,'observed_at'=>time(),'has_more'=>false,'identities'=>false,'sources'=>false,'items'=>[['id'=>1,'at'=>time(),'type'=>'login_completed','subject'=>'','actor'=>str_repeat('c',24),'source'=>'','detail'=>'']]];
check(A::activity($batch)===$batch,'explicit bounded activity contract');
foreach(['subject'=>'username','source'=>str_repeat('d',24),'actor'=>'not-a-pseudonym','type'=>'unknown','at'=>time()+120] as $field=>$value){$bad=$batch;$bad['items'][0][$field]=$value;reject(fn()=>A::activity($bad),'invalid or unconsented activity field rejected');}
foreach(['next'=>2,'has_more'=>true,'oldest'=>2,'observed_at'=>time()+120] as $field=>$value){$bad=$batch;$bad[$field]=$value;reject(fn()=>A::activity($bad),'inconsistent cursor or observation rejected');}
$bad=$batch;$bad['items']=[];$bad['next']=0;reject(fn()=>A::activity($bad),'empty batch cannot silently stall the cursor');
$bad=$batch;$bad['items'][]=$bad['items'][0];reject(fn()=>A::activity($bad),'duplicate native event IDs rejected');
$batch['items']=[];$batch['oldest']=$batch['latest']=$batch['next']=0;check(A::activity($batch)===$batch,'explicit empty retained history');
check(P::ACTIONS['access_issue'][1]==='POST'&&P::ACTIONS['access_cancel'][1]==='POST'&&P::ACTIONS['access_status'][1]==='GET'&&P::ACTIONS['activity_feed'][1]==='GET','mutations use POST and reconciliation uses GET');
echo json_encode(['passed'=>count($checks),'checks'=>$checks],JSON_PRETTY_PRINT),"\n";
