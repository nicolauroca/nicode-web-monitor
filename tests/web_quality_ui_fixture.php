<?php
/** Included only by the disposable CLI fixture, never installed in Joomla. */
if(PHP_SAPI!=='cli'||!is_file(JPATH_ROOT.'/.nwm-disposable-core'))exit(2);
use Joomla\CMS\User\User;
use Nicode\Component\NicodeWebMonitor\Administrator\Service as S;
$admin=new User((int)$db->setQuery('SELECT user_id FROM #__user_usergroup_map WHERE group_id=8')->loadResult());$vault=new S\CredentialVault($app->get('secret'));$service=new S\QualityCoordinator($db,$vault,$admin);
$owned=$db->setQuery("SELECT id,base_url FROM #__nwm_sites WHERE label='Self monitored central' AND connection_type='local'")->loadAssoc();if(!$owned||(int)$db->setQuery('SELECT COUNT(*) FROM #__nwm_sites')->loadResult()!==1)throw new RuntimeException('Single disposable self-enrollment required');$site=(int)$owned['id'];
$tables=['quality_pages','quality_jobs','quality_reports','quality_policies','quality_occurrences','quality_budget','quality_batches','quality_providers'];
if($input['action']==='quality_ui_setup'){
 foreach($tables as $t)if((int)$db->setQuery('SELECT COUNT(*) FROM #__nwm_'.$t)->loadResult())throw new RuntimeException('Empty quality fixture required');
 $snapshot=$db->setQuery("SELECT extension_id,params FROM #__extensions WHERE type='component' AND element='com_nicodeconnector'")->loadAssoc();
 echo json_encode(['site'=>$site,'base_url'=>$owned['base_url'],'snapshot'=>$snapshot,'runner'=>$db->setQuery('SELECT * FROM #__nwm_quality_runner')->loadAssocList()]);
}elseif($input['action']==='quality_ui_runner'){
 if((int)$db->setQuery('SELECT COUNT(*) FROM #__nwm_quality_jobs')->loadResult())throw new RuntimeException('Empty queue required before real CLI heartbeat');
 $p=proc_open([PHP_BINARY,JPATH_ROOT.'/administrator/components/com_nicodewebmonitor/cli/quality.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);if(!is_resource($p))throw new RuntimeException('CLI unavailable');fclose($pipes[0]);$result=stream_get_contents($pipes[1]);stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($p)!==0)throw new RuntimeException('Quality CLI failed');echo $result;
}elseif($input['action']==='quality_ui_seed'){
 $target=rtrim($owned['base_url'],'/').'/';$data=['lighthouseVersion'=>'13.8.0','requestedUrl'=>$target,'finalUrl'=>$target,'fetchTime'=>gmdate('c'),'configSettings'=>['formFactor'=>'mobile','throttlingMethod'=>'simulate','throttling'=>['rttMs'=>150,'throughputKbps'=>1638,'cpuSlowdownMultiplier'=>4]],'categories'=>[],'audits'=>['largest-contentful-paint'=>['numericValue'=>2100],'total-blocking-time'=>['numericValue'=>100]]];
 foreach(S\QualityContract::CATEGORIES as $name=>$label){$refs=[];for($i=0;$i<18;$i++){$id=$name.'-'.$i;$refs[]=['id'=>$id];$data['audits'][$id]=['title'=>($i===0?'<script>fixture</script> · ':'').'Recomendación '.$label.' '.$i,'description'=>'Revisa [guía](https://web.dev/articles/lcp).','score'=>.5,'scoreDisplayMode'=>'numeric','displayValue'=>'150 ms'];}$data['categories'][$name]=['score'=>$name==='performance'?.8:.9,'auditRefs'=>$refs];}
 $worker=new S\QualityWorker($db,$vault);$id=$worker->import($site,$admin,'/','mobile',json_encode($data),true);
 $old=$data;$old['fetchTime']=gmdate('c',time()-3600);$old['categories']['performance']['score']=.9;$previous=$worker->import($site,$admin,'/','mobile',json_encode($old),true);
 $reports=new S\ReportTemplates($db,$admin);echo json_encode(['report'=>$id,'previous'=>$previous,'json'=>$data]);
}elseif($input['action']==='quality_ui_counts'){
 $counts=[];foreach($tables as $t)$counts[$t]=(int)$db->setQuery('SELECT COUNT(*) FROM #__nwm_'.$t)->loadResult();echo json_encode($counts);
}elseif($input['action']==='quality_ui_cleanup'){
 foreach($tables as $t)$db->setQuery('DELETE FROM #__nwm_'.$t)->execute();$db->setQuery('DELETE FROM #__nwm_quality_runner')->execute();foreach($input['runner']??[] as $row){$object=(object)$row;$db->insertObject('#__nwm_quality_runner',$object);}$s=$input['snapshot'];
 $id=(int)$db->setQuery("SELECT extension_id FROM #__extensions WHERE type='component' AND element='com_nicodeconnector'")->loadResult();if($id!==(int)$s['extension_id'])throw new RuntimeException('Owned component snapshot required');
 $db->setQuery('UPDATE #__extensions SET params='.$db->quote($s['params']).' WHERE extension_id='.$id)->execute();echo '{"ok":true}';
}else throw new RuntimeException('Unknown quality fixture action');
