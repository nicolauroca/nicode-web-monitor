<?php
declare(strict_types=1);
/** Ordinary Joomla accounts; independent site/capability permission and export data boundary. */
if(($argv[2]??'')!=='--allow-disposable-writes'||!is_file(($argv[1]??'').'/.nwm-disposable-core'))exit(2);
$_SERVER['HTTP_HOST']='localhost';$_SERVER['REQUEST_URI']='/cli';define('_JEXEC',1);define('JPATH_BASE',realpath($argv[1]));require JPATH_BASE.'/includes/defines.php';require JPATH_BASE.'/includes/framework.php';
use Joomla\CMS\Factory;use Joomla\CMS\User\User;use Joomla\CMS\Access\Access;use Joomla\Database\DatabaseInterface;use Nicode\Component\NicodeWebMonitor\Administrator\Service as S;
$c=Factory::getContainer();$c->alias('session','session.cli')->alias(Joomla\Session\SessionInterface::class,'session.cli');Factory::$application=$c->get(Joomla\CMS\Application\ConsoleApplication::class);Factory::$application->createExtensionNamespaceMap();Factory::$application->bootComponent('com_nicodewebmonitor');$db=$c->get(DatabaseInterface::class);$f=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);$site=(int)$f['site'];$reader=new User((int)$f['users']['reader']['id']);$admin=new User((int)$db->setQuery('SELECT user_id FROM #__user_usergroup_map WHERE group_id=8')->loadResult());$vault=new S\CredentialVault(Factory::$application->get('secret'));$acl=new S\SiteAccess($db);$asset=$db->setQuery("SELECT id,rules FROM #__assets WHERE name='com_nicodewebmonitor'")->loadAssoc();$checks=[];
function check(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException($label);$checks[]=$label;}
function denied(Closure $f,string $label):void{try{$f();}catch(Throwable){check(true,$label);return;}throw new RuntimeException($label);}
$service=new S\QualityCoordinator($db,$vault,$reader);$pages=new S\QualityPages($db,$reader);$settings=new S\QualitySettings($db,$vault,$reader);
try{
 check(S\SiteAccess::allows($reader,$site)&&!S\SiteAccess::allows($reader,$site,'nwm.quality'),'site visibility does not grant quality authority');
 denied(fn()=>$service->history($site),'ordinary reader cannot enumerate quality reports');denied(fn()=>$service->jobs($site),'ordinary reader cannot enumerate audit jobs');denied(fn()=>$pages->all($site),'ordinary reader cannot enumerate page definitions');
 $rules=json_decode($asset['rules'],true);$rules['nwm.quality'][(string)$f['groups'][0]]=true;$db->setQuery('UPDATE #__assets SET rules='.$db->quote(json_encode($rules)).' WHERE id='.(int)$asset['id'])->execute();Access::clearStatics();$reader->clearAccessRights();
 check(!S\SiteAccess::allows($reader,$site,'nwm.quality'),'component quality grant alone does not override site denial');
 $acl->assign($site,(int)$f['groups'][0],['nwm.siteview'=>true,'nwm.quality'=>true],$admin);$reader->clearAccessRights();
 check(S\SiteAccess::allows($reader,$site,'nwm.quality')&&$service->history($site)['total']===0,'delegated account can read quality only in its allowed site');
 denied(fn()=>$settings->public('pagespeed'),'delegated quality account cannot enumerate global provider configuration');denied(fn()=>$settings->save('pagespeed','synthetic_not_allowed',false,true,['daily_limit'=>1],'',true),'delegated quality account cannot change global credentials');
 denied(fn()=>$pages->save($site,0,['label'=>'Forbidden','path'=>'/contact','enabled'=>true],true),'quality authority does not grant component administration');denied(fn()=>$service->savePolicy($site,[],'',true),'quality authority does not grant recurring spending configuration');
 $lhr=['lighthouseVersion'=>'13.8.0','requestedUrl'=>'https://example.invalid/','finalUrl'=>'https://example.invalid/','fetchTime'=>gmdate('c'),'configSettings'=>['formFactor'=>'mobile'],'categories'=>['performance'=>['score'=>.9]],'audits'=>[]];
 $consent=static fn()=>['ok'=>true,'inventory'=>['collected_at'=>gmdate('c'),'capabilities'=>['quality_imports'=>true]]];$id=(new S\QualityWorker($db,$vault,consentReader:$consent))->import($site,$admin,'/','auto',json_encode($lhr),true);
 check($service->report($site,$id)['data']['scores']['performance']==90,'authorized report read follows the site permission');check((new S\Reports($db,$reader))->summary($site,30)['quality_performance']===90,'authorized client summary includes normalized quality data');
 $acl->assign($site,(int)$f['groups'][0],['nwm.siteview'=>true],$admin);$reader->clearAccessRights();denied(fn()=>$service->report($site,$id),'revoked capability blocks a previously known report ID');check((new S\Reports($db,$reader))->summary($site,30)['quality_performance']==='unknown','client exports cannot leak quality after capability revocation');
 $blocked=clone $reader;$blocked->block=1;denied(fn()=>(new S\QualityCoordinator($db,$vault,$blocked))->history($site),'blocked users cannot read quality history');
 echo json_encode(['passed'=>count($checks),'checks'=>$checks],JSON_PRETTY_PRINT),"\n";
}finally{
 $db->setQuery('UPDATE #__assets SET rules='.$db->quote($asset['rules']).' WHERE id='.(int)$asset['id'])->execute();Access::clearStatics();foreach(['quality_reports','quality_jobs'] as $t)$db->setQuery('DELETE FROM #__nwm_'.$t.' WHERE site='.$site)->execute();
}
