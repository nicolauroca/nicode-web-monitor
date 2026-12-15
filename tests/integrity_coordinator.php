<?php
/** Joomla DB/ACL orchestration; remote scan/reference are deliberately simulated. */
if(($argv[2]??'')!=='--allow-disposable-writes')exit(2);
$_SERVER['HTTP_HOST']='localhost';$_SERVER['REQUEST_URI']='/cli';define('_JEXEC',1);define('JPATH_BASE',realpath($argv[1]));require JPATH_BASE.'/includes/defines.php';require JPATH_BASE.'/includes/framework.php';
use Joomla\CMS\Factory;use Joomla\CMS\User\User;use Joomla\Database\DatabaseInterface;use Nicode\Component\NicodeWebMonitor\Administrator\Service as S;
$c=Factory::getContainer();$c->alias('session','session.cli')->alias(Joomla\Session\SessionInterface::class,'session.cli');$app=$c->get(Joomla\CMS\Application\ConsoleApplication::class);Factory::$application=$app;$app->createExtensionNamespaceMap();$app->bootComponent('com_nicodewebmonitor');$db=$c->get(DatabaseInterface::class);$f=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);$site=(int)$f['site'];$checks=[];
if(!is_file(JPATH_ROOT.'/.nwm-disposable-core')||(int)$db->setQuery('SELECT @@port')->loadResult()!==3308||$db->setQuery('SELECT site FROM #__nwm_integrity_reports WHERE site='.$site)->loadResult())throw new RuntimeException('Empty disposable fixture required');
$admin=new User((int)$db->setQuery('SELECT user_id FROM #__user_usergroup_map WHERE group_id=8')->loadResult());$vault=new S\CredentialVault($app->get('secret'));$count=0;$mode='drop';$last=null;
function check($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks[]=$label;}
function denied(Closure $f,$label){try{$f();}catch(Throwable){check(true,$label);return;}throw new RuntimeException($label);}
$request=function($id,$action,$fields,$write)use(&$count,&$mode,&$last){
 if($action==='integrity_start'){$count++;$last=['operation'=>$fields['operation'],'status'=>'queued','version'=>'6.2.1','created_at'=>time(),'completed_at'=>0,'checked'=>0,'total'=>0,'counts'=>array_fill_keys(['matched',...S\CoreIntegrity::TYPES],0),'findings'=>[],'source'=>null,'reason'=>''];if($mode==='drop')throw new RuntimeException('Lost reply');return $last;}
 if($mode==='wrong')return array_replace($last,['operation'=>'integrity-'.str_repeat('f',32)]);
 if($action==='integrity_cancel')$last['status']='cancelled';return $last;
};$coordinator=new S\IntegrityCoordinator($db,$vault,$admin,$request);
try{
 denied(fn()=>$coordinator->start($site,false),'confirmation denial has no durable request');check($count===0&&$coordinator->view($site)===null,'no remote call or report before confirmation');
 $reader=new User((int)$f['users']['reader']['id']);denied(fn()=>(new S\IntegrityCoordinator($db,$vault,$reader,$request))->start($site,true),'ordinary inventory reader cannot start file reads');
 denied(fn()=>$coordinator->start($site,true),'lost request acknowledgement is not represented as success');check($count===1&&$coordinator->view($site)['status']==='uncertain','identity is durable before first POST and retained on loss');
 denied(fn()=>$coordinator->start($site,true),'uncertainty cannot create a second scan');check($count===1,'rejected second submission never repeats POST');
 denied(fn()=>$coordinator->refresh($site,false),'query requires native action confirmation');$coordinator->refresh($site,true);check($coordinator->view($site)['status']==='queued'&&$count===1,'read reconciles the exact queued observation without another start');
 $mode='wrong';denied(fn()=>$coordinator->refresh($site,true),'foreign operation receipt rejected');check($coordinator->view($site)['status']==='queued','bad receipt does not overwrite prior coverage');
 $mode='ok';$coordinator->refresh($site,true,true);check($coordinator->view($site)['status']==='cancelled'&&$coordinator->view($site)['result']['total']===0,'cancelled unobserved request has no fabricated coverage');
 $coordinator->start($site,true);check($count===2&&$coordinator->view($site)['status']==='queued','only a new explicit confirmation creates the next observation');
 $last['status']='complete';$last['checked']=$last['total']=4;$last['counts']['matched']=4;$last['completed_at']=time();$last['source']=['url'=>'https://github.com/joomla/joomla-cms/releases/download/6.2.1/Joomla_6.2.1-Stable-Full_Package.zip','sha256'=>str_repeat('a',64)];$coordinator->refresh($site,true);check($coordinator->view($site)['result']['checked']===4,'complete counts and official provenance are preserved');
 $last['checked']=3;denied(fn()=>$coordinator->refresh($site,true),'false completed coverage rejected');check($coordinator->view($site)['result']['checked']===4,'invalid completion cannot replace known observation');
 echo json_encode(['passed'=>count($checks),'simulated_scan'=>true,'checks'=>$checks]),"\n";
}finally{$db->setQuery('DELETE FROM #__nwm_integrity_reports WHERE site='.$site)->execute();}
