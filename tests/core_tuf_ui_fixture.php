<?php
/** Owned CLI fixture only. No native installation is enqueued by the browser suite. */
if(PHP_SAPI!=='cli'||!is_file(JPATH_ROOT.'/.nwm-disposable-core')||(int)$db->setQuery('SELECT @@port')->loadResult()!==3308)exit(2);
if((int)$db->setQuery('SELECT COUNT(*) FROM #__nwm_sites')->loadResult()!==1)throw new RuntimeException('Single disposable enrollment required');
$site=(int)$db->setQuery("SELECT id FROM #__nwm_sites WHERE label='Self monitored central'")->loadResult();if(!$site)throw new RuntimeException('Owned enrollment required');
$private=$input['storage']??'';if(!is_string($private)||$private==='')throw new RuntimeException('Private fixture directory required');$where="type='plugin' AND folder='system' AND element='nicodewebmonitor'";
if($input['action']==='core_tuf_ui_begin'){
 if(file_exists($private)||!mkdir($private,0700))throw new RuntimeException('Fresh private fixture required');Nicode\Plugin\System\NicodeWebMonitor\Transport\BackupEndpoint::privateDirectory($private,JPATH_ROOT);file_put_contents($private.'/.nwm-core-tuf-ui-fixture','disposable');
 file_put_contents($private.'/params.before',$db->setQuery('SELECT params FROM #__extensions WHERE '.$where)->loadResult());file_put_contents($private.'/configuration.before',file_get_contents(JPATH_CONFIGURATION.'/configuration.php'));
 echo json_encode(['site'=>$site,'from'=>JVERSION,'storage'=>$private]);exit;
}
if(!is_file($private.'/.nwm-core-tuf-ui-fixture'))throw new RuntimeException('Owned fixture missing');
$metadata=(int)$db->setQuery("SELECT t.id FROM #__tuf_metadata t JOIN #__update_sites s ON s.update_site_id=t.update_site_id JOIN #__update_sites_extensions x ON x.update_site_id=s.update_site_id JOIN #__extensions e ON e.extension_id=x.extension_id WHERE s.type='tuf' AND e.type='file' AND e.element='joomla'")->loadResult();if(!$metadata)throw new RuntimeException('Native TUF root missing');
if($input['action']==='core_tuf_ui_corrupt'){
 if(is_file($private.'/root.before'))throw new RuntimeException('Already testing failed verification');file_put_contents($private.'/root.before',$db->setQuery('SELECT root FROM #__tuf_metadata WHERE id='.$metadata)->loadResult());$db->setQuery("UPDATE #__tuf_metadata SET root='{}' WHERE id=".$metadata)->execute();echo '{"ok":true}';exit;
}
if($input['action']==='core_tuf_ui_repair'){
 if(!is_file($private.'/root.before'))throw new RuntimeException('Owned backup missing');$db->setQuery('UPDATE #__tuf_metadata SET root='.$db->quote(file_get_contents($private.'/root.before')).' WHERE id='.$metadata)->execute();unlink($private.'/root.before');echo '{"ok":true}';exit;
}
if($input['action']==='core_tuf_ui_state'){
 $rows=$db->setQuery('SELECT status,operation FROM #__nwm_core_update_operations WHERE site='.$site)->loadAssocList();$queued=glob($private.'/updates/core/*/queued.json')?:[];echo json_encode(['operations'=>$rows,'queued'=>count($queued)]);exit;
}
if($input['action']==='core_tuf_ui_cleanup'){
 if(glob($private.'/updates/core/*/queued.json')||glob($private.'/updates/core/*/journal/op-*'))throw new RuntimeException('Resolve actual core effects before cleanup');
 if(is_file($private.'/root.before')){$db->setQuery('UPDATE #__tuf_metadata SET root='.$db->quote(file_get_contents($private.'/root.before')).' WHERE id='.$metadata)->execute();unlink($private.'/root.before');}
 $db->setQuery('DELETE FROM #__nwm_core_update_operations WHERE site='.$site)->execute();$db->setQuery("DELETE FROM #__nwm_operation_protection WHERE site=".$site." AND kind='core'")->execute();$db->setQuery('DELETE FROM #__nwm_core_update_credentials WHERE site='.$site)->execute();$db->setQuery("DELETE FROM #__nwm_capability_grants WHERE site=".$site." AND capability='core'")->execute();
 $db->setQuery('UPDATE #__extensions SET params='.$db->quote(file_get_contents($private.'/params.before')).' WHERE '.$where)->execute();file_put_contents(JPATH_CONFIGURATION.'/configuration.php',file_get_contents($private.'/configuration.before'));
 $owner=strtolower(str_replace('\\','/',realpath($private)));$remove=function(string $path)use(&$remove,$owner):void{$real=strtolower(str_replace('\\','/',realpath($path)));if($real!==$owner&&!str_starts_with($real,$owner.'/'))throw new RuntimeException('Cleanup outside owned fixture');foreach(new DirectoryIterator($path) as $entry){if($entry->isDot())continue;if($entry->isLink())throw new RuntimeException('Unexpected fixture link');if($entry->isDir())$remove($entry->getPathname());else unlink($entry->getPathname());}rmdir($path);};$remove($private);echo '{"ok":true}';exit;
}
throw new RuntimeException('Unknown core TUF fixture action');
