<?php
/** Owned data only, on the explicitly marked disposable MySQL instance. */
if(PHP_SAPI!=='cli'||!is_file(JPATH_ROOT.'/.nwm-disposable-core')||(int)$db->setQuery('SELECT @@port')->loadResult()!==3308)exit(2);
$site=(int)$db->setQuery("SELECT id FROM #__nwm_sites WHERE label='Self monitored central' AND connection_type='local'")->loadResult();if(!$site||(int)$db->setQuery('SELECT COUNT(*) FROM #__nwm_sites')->loadResult()!==1)throw new RuntimeException('Single disposable enrollment required');
$root=new Joomla\CMS\User\User((int)$db->setQuery('SELECT user_id FROM #__user_usergroup_map WHERE group_id=8')->loadResult());$app->loadIdentity($root);$vault=new Nicode\Component\NicodeWebMonitor\Administrator\Service\CredentialVault($app->get('secret'));$keys=new Nicode\Component\NicodeWebMonitor\Administrator\Service\ApiKeys($db);
if($input['action']==='mcp_ui_create'){
 if((int)$db->setQuery('SELECT COUNT(*) FROM #__nwm_api_keys')->loadResult())throw new RuntimeException('Empty API registry required');
 $key=$keys->create($root,(int)$root->id,'QA MCP',[$site],['sites.read','inventory.read','inventory.refresh'],time()+3600,true);echo json_encode(['site'=>$site,'token'=>$key['token'],'key_id'=>$key['id']]);
}elseif($input['action']==='mcp_ui_run')echo json_encode((new Nicode\Component\NicodeWebMonitor\Administrator\Service\Jobs($db,$vault,$root))->run());
elseif($input['action']==='mcp_ui_revoke'){$keys->revoke($root,$input['key_id'],true);echo '{"ok":true}';}
elseif($input['action']==='mcp_ui_cleanup'){
 if((int)$db->setQuery("SELECT COUNT(*) FROM #__nwm_api_keys WHERE label<>'QA MCP'")->loadResult())throw new RuntimeException('Only owned MCP fixtures may be removed');
 $db->setQuery('DELETE j FROM #__nwm_jobs j JOIN #__nwm_api_jobs a ON a.job=j.id')->execute();foreach(['api_jobs','api_commands','api_audit','api_keys'] as $name)$db->setQuery('DELETE FROM #__nwm_'.$name)->execute();$db->setQuery("DELETE FROM #__nwm_central_limits WHERE scope='api'")->execute();echo '{"ok":true}';
}else throw new RuntimeException('Unknown disposable action');
