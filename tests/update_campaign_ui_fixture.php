<?php
/** Explicit disposable UI fixture. Provider effects are simulated, DB/ACL/jobs are native. */
defined('_JEXEC') or die;
use Joomla\CMS\User\User;use Nicode\Component\NicodeWebMonitor\Administrator\Service as S;
$admin=new User((int)$db->setQuery('SELECT user_id FROM #__user_usergroup_map WHERE group_id=8')->loadResult());$vault=new S\CredentialVault($app->get('secret'));$registry=new S\SiteRegistry($db,$vault,$admin);
if($input['action']==='campaign_ui_setup'){
 $sites=[];
 foreach(['a','b'] as $index=>$suffix){
  $id=$registry->add('Campaign UI '.$suffix,'https://example.invalid','93.184.216.34','12345678-1234-4123-8123-'.bin2hex(random_bytes(6)),bin2hex(random_bytes(32)));$sites[]=$id;
  (new S\UpdateCoordinator($db,$vault,$admin))->enroll($id,bin2hex(random_bytes(32)));(new S\MaintenanceProtection($db,$vault,$admin,kind:'update'))->save($id,['backup_mode'=>'manual','profile'=>0,'maximum_age'=>86400,'page_checks'=>false],true);
  $inventory=(new Nicode\Plugin\System\NicodeWebMonitor\Inventory\Collector($db,JVERSION,[]))->collect();$inventory['sections']['updates']=['status'=>'available','data'=>['total'=>1,'last_checked_at'=>gmdate('Y-m-d\TH:i:s\Z'),'oldest_checked_at'=>gmdate('Y-m-d\TH:i:s\Z'),'enabled_sources'=>1,'truncated'=>false,'items'=>[['extension_id'=>101+$index,'name'=>'UI update '.$suffix.' <img src=x onerror=alert(1)>','type'=>'plugin','element'=>'ui_batch_'.$suffix,'current_version'=>'1.0.0','version'=>'1.1.0']]]];(new S\InventoryStore($db))->save($id,$inventory);
 }echo json_encode(['sites'=>$sites]);return;
}
$sites=array_map('intval',$input['sites']??[]);if(count($sites)!==2)throw new RuntimeException('Owned UI sites required');
foreach($sites as $id)if(!in_array($db->setQuery('SELECT label FROM #__nwm_sites WHERE id='.$id)->loadResult(),['Campaign UI a','Campaign UI b'],true))throw new RuntimeException('Owned UI site required');
if($input['action']==='campaign_ui_cleanup'){
 $batches=$db->setQuery('SELECT DISTINCT campaign FROM #__nwm_update_targets WHERE site IN ('.implode(',',$sites).')')->loadColumn();
 foreach($batches as $batch){$all=$db->setQuery('SELECT site FROM #__nwm_update_targets WHERE campaign='.$db->quote($batch))->loadColumn();if(array_diff(array_map('intval',$all),$sites))throw new RuntimeException('Unowned campaign');$db->setQuery('DELETE FROM #__nwm_update_targets WHERE campaign='.$db->quote($batch))->execute();$db->setQuery('DELETE FROM #__nwm_update_campaigns WHERE id='.$db->quote($batch))->execute();}
 foreach($sites as $site)$registry->remove($site);echo '{"ok":true}';return;
}
$builder=function(string $operation)use($db,$sites){
 $target=$db->setQuery('SELECT site,selection FROM #__nwm_update_targets WHERE operation='.$db->quote($operation))->loadAssoc();if(!$target||!in_array((int)$target['site'],$sites,true))throw new RuntimeException('Owned preparation required');$offer=json_decode($target['selection'],true);
 return ['status'=>'prepared','plan'=>['extension_id'=>(int)$offer['extension_id'],'from'=>$offer['from'],'to'=>$offer['to'],'package_sha256'=>str_repeat('a',64)],'review'=>['hash'=>hash('sha256',$operation),'expires_at'=>time()+600,'offline'=>true,'maintenance_available'=>true,'identity'=>['type'=>'plugin','element'=>$offer['element'],'folder'=>'system','client_id'=>0],'targets'=>[]]];
};
$transport=function(...$args)use($builder){$r=$builder($args[4]);return ['ok'=>true,'receipt'=>$args[7]?$r:['status'=>'updated','plan'=>$r['plan']]];};
$factory=fn($user)=>new S\UpdateCoordinator($db,$vault,$user,$transport);
$request=static function($site,$action,$fields){$op='ui-update-'.bin2hex(random_bytes(10));$suffix=$fields['extension_id']===101?'a':'b';return ['operation'=>$op,'status'=>'prepared','plan'=>['extension_id'=>$fields['extension_id'],'from'=>$fields['from'],'to'=>$fields['to'],'package_sha256'=>str_repeat('a',64)],'review'=>['hash'=>hash('sha256',$op),'expires_at'=>time()+600,'offline'=>true,'maintenance_available'=>true,'identity'=>['type'=>'plugin','element'=>'ui_batch_'.$suffix,'folder'=>'system','client_id'=>0],'targets'=>[]]];};
$campaigns=new S\UpdateCampaigns($db,$vault,$admin,$request,$factory);
$id=$input['campaign']??'';$batch=$campaigns->get($id);if(array_diff(array_map(static fn($target)=>(int)$target['site'],$batch['targets']),$sites))throw new RuntimeException('Unowned campaign');
if($input['action']==='campaign_ui_prepare')foreach($batch['targets'] as $target)$campaigns->prepare($id,(int)$target['id'],true);
elseif($input['action']==='campaign_ui_tick'){$campaigns->tick();(new S\Jobs($db,$vault,$admin,updateFactory:$factory))->run();$campaigns->tick();}
else throw new RuntimeException('Unknown campaign UI action');
echo json_encode(['state'=>$campaigns->get($id)['state']]);
