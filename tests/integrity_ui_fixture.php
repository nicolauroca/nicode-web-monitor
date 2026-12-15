<?php
/** Synthetic reference for UI only; official archive validation is integrity_native.php. */
use Nicode\Plugin\System\NicodeWebMonitor\Maintenance as IM;
if(!is_file(JPATH_ROOT.'/.nwm-disposable-core')||(int)$db->setQuery('SELECT @@port')->loadResult()!==3308)throw new RuntimeException('Disposable local lab required');
$root=$input['storage'];if(!is_dir($root)&&!mkdir($root,0700))throw new RuntimeException('Private UI fixture unavailable');Nicode\Plugin\System\NicodeWebMonitor\Transport\BackupEndpoint::privateDirectory($root,JPATH_ROOT);
$where="type='plugin' AND folder='system' AND element='nicodewebmonitor'";
if($input['action']==='integrity_ui_setup'){
 $site=$db->setQuery('SELECT * FROM #__nwm_sites')->loadAssoc();if(!$site||$site['connection_type']!=='local')throw new RuntimeException('Self monitoring fixture required');
 $snapshot=$db->setQuery('SELECT params FROM #__extensions WHERE '.$where)->loadResult();file_put_contents($root.'/original-params.json',$snapshot);$p=json_decode($snapshot,true);$token=bin2hex(random_bytes(32));$p['integrity_token_hash']=hash('sha256',$token);unset($p['integrity_storage'],$p['integrity_runner']);
 $db->setQuery('UPDATE #__extensions SET params='.$db->quote(json_encode($p)).' WHERE '.$where)->execute();$vault=new Nicode\Component\NicodeWebMonitor\Administrator\Service\CredentialVault($app->get('secret'));$row=(object)['site'=>(int)$site['id'],'credential'=>$vault->seal($site['site_id'].':integrity',$token)];$db->insertObject('#__nwm_integrity_credentials',$row);echo json_encode(['site'=>(int)$site['id'],'storage'=>$root.'/private']);
}elseif($input['action']==='integrity_ui_reference'){
 $p=json_decode($db->setQuery('SELECT params FROM #__extensions WHERE '.$where)->loadResult(),true);$files=[];foreach(['index.php','administrator/index.php','libraries/src/Version.php','administrator/manifests/files/joomla.xml'] as $name)$files[$name]=['sha256'=>hash_file('sha256',JPATH_ROOT.'/'.$name),'bytes'=>filesize(JPATH_ROOT.'/'.$name)];
 for($i=0;$i<81;$i++)$files['media/synthetic-integrity-fixture/'.str_repeat('long-relative-segment-',5).$i.'.txt']=['sha256'=>str_repeat('a',64),'bytes'=>1];ksort($files);
 file_put_contents($p['integrity_storage'].'/reference.json',json_encode(['source'=>['version'=>JVERSION,'url'=>'https://github.com/joomla/joomla-cms/releases/download/'.JVERSION.'/Joomla_'.JVERSION.'-Stable-Full_Package.zip','sha256'=>str_repeat('a',64),'bytes'=>1],'files'=>$files]));echo '{"ok":true}';
}elseif($input['action']==='integrity_ui_worker'){
 $p=proc_open([PHP_BINARY,JPATH_ADMINISTRATOR.'/components/com_nicodeconnector/cli/maintenance.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);fclose($pipes[0]);$result=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($p)!==0)throw new RuntimeException('Installed integrity CLI failed');echo $result;
}elseif($input['action']==='integrity_ui_revoke'){
 $p=json_decode($db->setQuery('SELECT params FROM #__extensions WHERE '.$where)->loadResult(),true);$p['integrity_token_hash']='';$db->setQuery('UPDATE #__extensions SET params='.$db->quote(json_encode($p)).' WHERE '.$where)->execute();echo '{"ok":true}';
}elseif($input['action']==='integrity_ui_cleanup'){
 $p=file_get_contents($root.'/original-params.json');$db->setQuery('UPDATE #__extensions SET params='.$db->quote($p).' WHERE '.$where)->execute();$db->setQuery('DELETE FROM #__nwm_integrity_credentials')->execute();$db->setQuery('DELETE FROM #__nwm_integrity_reports')->execute();echo '{"ok":true}';
}else throw new RuntimeException('Unknown integrity fixture');
