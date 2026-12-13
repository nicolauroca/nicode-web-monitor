<?php
/** Native DB transactions and site ACL. Disposable installations only. No network I/O. */
if(($argv[2]??'')!=='--allow-disposable-writes')exit(2);
$_SERVER['HTTP_HOST']='localhost';$_SERVER['REQUEST_URI']='/cli';define('_JEXEC',1);define('JPATH_BASE',realpath($argv[1]));require JPATH_BASE.'/includes/defines.php';require JPATH_BASE.'/includes/framework.php';
use Joomla\CMS\Factory;use Joomla\CMS\User\User;use Joomla\Database\DatabaseInterface;use Nicode\Component\NicodeWebMonitor\Administrator\Service as S;
$c=Factory::getContainer();$c->alias('session','session.cli')->alias(Joomla\Session\SessionInterface::class,'session.cli');$app=$c->get(Joomla\CMS\Application\ConsoleApplication::class);Factory::$application=$app;$app->createExtensionNamespaceMap();$app->bootComponent('com_nicodewebmonitor');$app->bootPlugin('nicodewebmonitor','system');$db=$c->get(DatabaseInterface::class);
$f=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);$site=(int)$f['site'];$admin=new User((int)$db->setQuery('SELECT user_id FROM #__user_usergroup_map WHERE group_id=8')->loadResult());$reader=new User((int)$f['users']['reader']['id']);$group=(int)$f['groups'][0];$service=new S\InventoryChanges($db,$admin);$store=new S\InventoryStore($db);$checks=[];
function check($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks[]=$label;}
function rejects(Closure $f,$label){try{$f();}catch(Throwable){check(true,$label);return;}throw new RuntimeException($label);}
$asset=(int)$db->setQuery("SELECT id FROM #__assets WHERE name='com_nicodewebmonitor'")->loadResult();$rules=$db->setQuery('SELECT rules FROM #__assets WHERE id='.$asset)->loadResult();
$inventory=(new Nicode\Plugin\System\NicodeWebMonitor\Inventory\Collector($db,JVERSION,[]))->collect();$inventory['collected_at']=gmdate('Y-m-d\TH:i:s\Z',time()-300);
$inventory['sections']['joomla']=['status'=>'available','data'=>['version'=>'6.2.0']];
$inventory['sections']['extensions']=['status'=>'available','data'=>['items'=>[['id'=>1,'name'=>'<script>Example</script>','type'=>'component','element'=>'com_example','folder'=>'','client_id'=>1,'package_id'=>0,'enabled'=>true,'version'=>['status'=>'available','value'=>'1.0.0']]],'total'=>1,'truncated'=>false]];
$other=0;
try{
 $store->save($site,$inventory);check($service->listing($site)['total']===0,'first native inventory establishes baseline');
 $inventory['collected_at']=gmdate('Y-m-d\TH:i:s\Z',time()-250);$inventory['sections']['joomla']['data']['version']='6.2.1';$inventory['sections']['extensions']['data']['items'][0]['version']['value']='1.1.0';$store->save($site,$inventory);
 $list=$service->listing($site);check($list['total']===2&&count($list['rows'])===2,'inventory and two typed changes commit together');
 check(!str_contains(json_encode($list),'credential')&&!str_contains(json_encode($list),'parameters'),'records retain no credentials or extension parameters');
 $ids=array_map('intval',array_column($list['rows'],'id'));check($service->detail($site,$ids[0])['id']==$ids[0],'detail lookup is explicit and site scoped');
 rejects(fn()=>(new S\InventoryChanges($db,$reader))->listing($site),'inventory reader without monitor capability cannot read changes');
 rejects(fn()=>(new S\InventoryChanges($db,$reader))->review($site,$ids,$list['revision'],true),'inventory reader cannot acknowledge changes');
 $allow=json_decode($rules,true);$allow['nwm.monitor'][(string)$group]=true;$db->setQuery('UPDATE #__assets SET rules='.$db->quote(json_encode($allow)).' WHERE id='.$asset)->execute();Joomla\CMS\Access\Access::clearStatics();$reader->clearAccessRights();
 rejects(fn()=>(new S\InventoryChanges($db,$reader))->listing($site),'component permission alone does not override denied site monitor permission');
 (new S\SiteAccess($db))->assign($site,$group,['nwm.siteview'=>true,'nwm.monitor'=>true],$admin);$reader=new User((int)$reader->id);
 check((new S\InventoryChanges($db,$reader))->listing($site)['total']===2,'assigned team monitor can inspect its site changes');
 $registry=new S\SiteRegistry($db,new S\CredentialVault($app->get('secret')),$admin);$other=$registry->add('Other change fixture','https://example.org','93.184.216.34','12345678-1234-4123-8123-'.bin2hex(random_bytes(6)),bin2hex(random_bytes(32)));
 rejects(fn()=>(new S\InventoryChanges($db,$reader))->listing($other),'team membership cannot read another site changes');check($service->detail($other,$ids[0])===null,'foreign event ID cannot cross site scope');
 rejects(fn()=>$service->review($site,$ids,$list['revision'],false),'review requires explicit confirmation');
 rejects(fn()=>$service->review($site,$ids,str_repeat('0',64),true),'changed revision is rejected');
 rejects(fn()=>$service->review($site,[$ids[0],$ids[0]],$list['revision'],true),'duplicate selection is rejected');
 rejects(fn()=>$service->review($other,$ids,$list['revision'],true),'foreign selection cannot be reviewed with a valid hash');
 $db->transactionStart();$temporary=$inventory;$temporary['collected_at']=gmdate('Y-m-d\TH:i:s\Z',time()-240);$temporary['sections']['joomla']['data']['version']='6.2.2';$store->save($site,$temporary);$db->transactionRollback();
 check($service->listing($site)['total']===2&&$store->latest($site)['inventory']['sections']['joomla']['data']['version']==='6.2.1','outer rollback removes changes and inventory together');
 $inventory['collected_at']=gmdate('Y-m-d\TH:i:s\Z',time()-230);$inventory['sections']['joomla']['data']['version']='6.2.2';$store->save($site,$inventory);
 check($service->review($site,$ids,$list['revision'],true)===2,'exact previously displayed set can be reviewed');
 check($service->listing($site)['total']===1,'newer change remains pending after old-page review');
 $reviewed=$service->detail($site,$ids[0]);check((int)$reviewed['reviewed_at']>0&&(int)$reviewed['reviewed_by']===(int)$admin->id,'review preserves actor and time');
 check($service->review($site,$ids,$list['revision'],true)===0,'repeating review is idempotent');
 $blocked=clone $reader;$blocked->block=1;rejects(fn()=>(new S\InventoryChanges($db,$blocked))->detail($site,$ids[0]),'blocked users cannot inspect history');
 $all=$service->listing($site,'all');check($all['total']===3,'all filter includes retained reviewed records');rejects(fn()=>$service->listing($site,'unexpected'),'unknown list filter is rejected');
 $inventory['collected_at']=gmdate('Y-m-d\TH:i:s\Z',time()-220);$inventory['sections']['extensions']=['status'=>'denied','data'=>null];$store->save($site,$inventory);
 check($db->setQuery("SELECT COUNT(*) FROM #__nwm_inventory_changes WHERE site=".$site." AND category='extensions'")->loadResult()==0,'revoked category immediately purges reviewed and pending details');
 check($service->listing($site,'all')['total']===2,'revoking one category preserves other shared history');
 rejects(fn()=>$service->review($site,$ids,$list['revision'],true),'purged revision cannot be acknowledged after consent withdrawal');
 $inventory['sections']['extensions']=['status'=>'available','data'=>['items'=>[],'total'=>0,'truncated'=>false]];$inventory['collected_at']=gmdate('Y-m-d\TH:i:s\Z',time()-210);$store->save($site,$inventory);
 check($service->listing($site,'all')['total']===2,'sharing restored starts reference without fabricating removals');
 $inventory['sections']['joomla']=['status'=>'unavailable','data'=>null];$inventory['collected_at']=gmdate('Y-m-d\TH:i:s\Z',time()-200);$store->save($site,$inventory);check($service->listing($site,'all')['total']===2,'unavailable is not revocation or a changed version');
 $template=$service->listing($site,'all')['rows'][0];unset($template['id']);$template['reviewed_at']=0;$template['reviewed_by']=0;
 for($i=0;$i<1005;$i++){$row=(object)$template;$db->insertObject('#__nwm_inventory_changes',$row);}
 $store->save($site,$inventory);$page=$service->listing($site,'all',2);check($page['total']===1000&&count($page['rows'])===25&&$page['page']===2&&$page['pages']===40,'retention and native pagination are bounded');
 rejects(fn()=>$service->review($site,range(1,26),str_repeat('a',64),true),'review cannot cover hidden pages');
 $db->setQuery('UPDATE #__nwm_inventory_changes SET observed_at='.(time()-91*86400).' WHERE site='.$site)->execute();$store->save($site,$inventory);check($service->listing($site,'all')['total']===0,'ninety-day retention expires details');
 $db->setQuery("UPDATE #__nwm_sites SET connection_type='local',address='' WHERE id=".$site)->execute();$inventory['sections']['joomla']=['status'=>'available','data'=>['version'=>'6.2.0']];$inventory['collected_at']=gmdate('Y-m-d\TH:i:s\Z',time()-100);$store->save($site,$inventory);$inventory['sections']['joomla']['data']['version']='6.2.1';$inventory['collected_at']=gmdate('Y-m-d\TH:i:s\Z',time()-90);$store->save($site,$inventory);check($service->listing($site)['total']===1,'local self-monitoring enrollment uses the same change store');
 $registry->remove($site);check($service->listing($site,'all')['total']===0,'removing enrollment deletes its retained change history');
 $store->save($site,$inventory);check(($store->latest($site)['ok']??true)===false&&$service->listing($site,'all')['total']===0,'late inventory cannot recreate a deleted enrollment or its history');
 echo json_encode(['passed'=>count($checks),'checks'=>$checks],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE),"\n";
}finally{
 if($other)(new S\SiteRegistry($db,new S\CredentialVault($app->get('secret')),$admin))->remove($other);
 $db->setQuery('UPDATE #__assets SET rules='.$db->quote($rules).' WHERE id='.$asset)->execute();Joomla\CMS\Access\Access::clearStatics();
 foreach(['inventory_changes','inventory'] as $name)$db->setQuery('DELETE FROM #__nwm_'.$name.' WHERE site='.$site)->execute();
}
