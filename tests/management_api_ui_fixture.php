<?php
if(PHP_SAPI!=='cli'||!is_file(JPATH_ROOT.'/.nwm-disposable-core')||(int)$db->setQuery('SELECT @@port')->loadResult()!==3308)exit(2);
$owned=$db->setQuery("SELECT id FROM #__nwm_sites WHERE label='Self monitored central' AND connection_type='local'")->loadResult();if(!$owned||(int)$db->setQuery('SELECT COUNT(*) FROM #__nwm_sites')->loadResult()!==1)throw new RuntimeException('Single disposable enrollment required');
$root=new Joomla\CMS\User\User((int)$db->setQuery('SELECT user_id FROM #__user_usergroup_map WHERE group_id=8')->loadResult());$app->loadIdentity($root);$vault=new Nicode\Component\NicodeWebMonitor\Administrator\Service\CredentialVault($app->get('secret'));
if($input['action']==='api_ui_info')echo json_encode(['site'=>(int)$owned,'root'=>(int)$root->id]);
elseif($input['action']==='api_ui_run')echo json_encode((new Nicode\Component\NicodeWebMonitor\Administrator\Service\Jobs($db,$vault,$root))->run());
elseif($input['action']==='api_ui_counts')echo json_encode(['keys'=>(int)$db->setQuery('SELECT COUNT(*) FROM #__nwm_api_keys')->loadResult(),'commands'=>(int)$db->setQuery('SELECT COUNT(*) FROM #__nwm_api_commands')->loadResult(),'jobs'=>(int)$db->setQuery('SELECT COUNT(*) FROM #__nwm_api_jobs')->loadResult()]);
elseif($input['action']==='api_ui_cleanup'){
 if((int)$db->setQuery("SELECT COUNT(*) FROM #__nwm_api_keys WHERE label NOT LIKE 'QA Browser API%'")->loadResult())throw new RuntimeException('Only owned API fixtures may be removed');
 $db->setQuery('DELETE j FROM #__nwm_jobs j JOIN #__nwm_api_jobs a ON a.job=j.id')->execute();foreach(['api_jobs','api_commands','api_audit','api_keys'] as $name)$db->setQuery('DELETE FROM #__nwm_'.$name)->execute();$db->setQuery("DELETE FROM #__nwm_central_limits WHERE scope='api'")->execute();echo '{"ok":true}';
}else throw new RuntimeException('Unknown disposable action');
