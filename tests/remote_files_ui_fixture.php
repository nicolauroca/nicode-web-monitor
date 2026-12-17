<?php
if(PHP_SAPI!=='cli'||!is_file(JPATH_ROOT.'/.nwm-disposable-core')||(int)$db->setQuery('SELECT @@port')->loadResult()!==3308)exit(2);
if((int)$db->setQuery('SELECT COUNT(*) FROM #__nwm_sites')->loadResult()!==1)throw new RuntimeException('Single disposable enrollment required');
$site=(int)$db->setQuery("SELECT id FROM #__nwm_sites WHERE label='Self monitored central'")->loadResult();if(!$site)throw new RuntimeException('Owned enrollment required');
$path=JPATH_ROOT.'/media/customerqaui';$private=sys_get_temp_dir().'/nwm-files-ui-'.substr(hash_hmac('sha256',JPATH_ROOT,$app->get('secret')),0,20);$original="body { color: black; }\n";
if($input['action']==='files_ui_begin'){
 if(file_exists($path)||file_exists($private))throw new RuntimeException('Fresh file UI fixture required');mkdir($path,0700);file_put_contents($path.'/style.css',$original);mkdir($private,0700);file_put_contents($private.'/configuration.before',file_get_contents(JPATH_CONFIGURATION.'/configuration.php'));chmod($private.'/configuration.before',0600);echo json_encode(['site'=>$site,'root'=>'media/customerqaui','private'=>$private]);
}elseif($input['action']==='files_ui_info')echo json_encode(['text'=>file_get_contents($path.'/style.css'),'queued'=>(int)$db->setQuery("SELECT COUNT(*) FROM #__nwm_connector_file_operations WHERE state='queued'")->loadResult()]);
elseif($input['action']==='files_ui_worker'){$p=proc_open([PHP_BINARY,JPATH_ADMINISTRATOR.'/components/com_nicodeconnector/cli/maintenance.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);if(!is_resource($p))throw new RuntimeException('CLI unavailable');fclose($pipes[0]);$result=stream_get_contents($pipes[1]);stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($p)!==0)throw new RuntimeException('CLI failed');$decoded=json_decode($result,true,32,JSON_THROW_ON_ERROR);echo json_encode($decoded['files']??['state'=>'idle']);}
elseif($input['action']==='files_ui_cleanup'){
 if((int)$db->setQuery("SELECT COUNT(*) FROM #__nwm_connector_file_operations WHERE state IN ('executing','verifying','uncertain')")->loadResult())throw new RuntimeException('Resolve actual fixture effects before cleanup');
 $db->setQuery('DELETE FROM #__nwm_connector_file_operations')->execute();$db->setQuery('DELETE FROM #__nwm_file_operations WHERE site='.$site)->execute();foreach(['file_read_credentials','file_write_credentials'] as $t)$db->setQuery('DELETE FROM #__nwm_'.$t.' WHERE site='.$site)->execute();$db->setQuery("DELETE FROM #__nwm_capability_grants WHERE site=".$site." AND capability IN ('files','filemanage')")->execute();
 if(is_file($private.'/configuration.before'))file_put_contents(JPATH_CONFIGURATION.'/configuration.php',file_get_contents($private.'/configuration.before'));
 // Fixed descendants of a fixture-owned path only. Never enumerate arbitrary targets for deletion.
 foreach(['gate/owner.json','gate/maintenance.lock','configuration.before'] as $name){$f=$private.'/'.$name;if(is_file($f)&&!is_link($f))unlink($f);}
 foreach(['backups/site-operations','backups/sites','backups/site-trees','backups/site-databases','backups/site-verify','updates/journal','updates/prepared','updates','gate','backups'] as $name)if(is_dir($private.'/'.$name))rmdir($private.'/'.$name);if(is_dir($private))rmdir($private);
 if(is_file($path.'/style.css'))unlink($path.'/style.css');if(is_dir($path))rmdir($path);echo '{"ok":true}';
}else throw new RuntimeException('Unknown disposable action');
