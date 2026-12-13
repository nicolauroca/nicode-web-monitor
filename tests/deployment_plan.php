<?php
require __DIR__.'/../extensions/plg_system_nicodewebmonitor/src/Maintenance/ExtensionIdentity.php';
class_alias(Nicode\Plugin\System\NicodeWebMonitor\Maintenance\ExtensionIdentity::class,'Nicode\Maintenance\ExtensionIdentity');
require __DIR__.'/../tools/PackagePreflight.php';require __DIR__.'/../tools/DeploymentArchive.php';require __DIR__.'/../tools/DeploymentPlan.php';
use Nicode\Maintenance\DeploymentArchive as Archive;use Nicode\Maintenance\DeploymentPlan as Plan;
$checks=[];function check($ok,$label){global $checks;if(!$ok)throw new RuntimeException($label);$checks[]=$label;}
function rejects(Closure $f,$label){try{$f();}catch(Throwable){check(true,$label);return;}throw new RuntimeException($label);}
$dir=sys_get_temp_dir().'/nwm-deploy-contract-'.bin2hex(random_bytes(6));mkdir($dir,0700);
$path=$dir.'/fixture.zip';$zip=new ZipArchive();$zip->open($path,ZipArchive::CREATE);$zip->addFromString('example.xml','<extension type="plugin" group="system"><name>Example</name><version>2.0.0</version><files><filename plugin="example">example.php</filename></files></extension>');$zip->addFromString('example.php','<?php defined("_JEXEC") or die;');$zip->close();
try{
 $report=Archive::inspect($path,hash_file('sha256',$path));check($report['identity']['element']==='example','inspect original ZIP without executing PHP');
 rejects(fn()=>Archive::inspect($path,str_repeat('0',64)),'corrupt package digest rejected');
 $profile=['joomla_min'=>'6.0.0','joomla_max'=>'6.3.0','php_min'=>'8.3.0','php_max'=>'8.6.0','mysql_min'=>'8.0.13','mariadb_min'=>'10.4.0','php_extensions'=>['curl'],'dependencies'=>[],'conflicts'=>[],'evidence'=>'https://vendor.example.invalid/compatibility'];
 $env=['joomla'=>'6.2.0','php'=>'8.5.8','database_vendor'=>'mariadb','database'=>'10.4.28','php_extensions'=>['curl','zip'],'schema_errors'=>0,'free_bytes'=>1073741824];
 $before=[];$build=fn($r=null,$p=null,$e=null,$b=null)=>Plan::build($r??$report,$p??$profile,$e??$env,$b??$before);
 $plan=$build();check(!$plan['blocked']&&$plan['targets'][0]['kind']==='install','absent exact identity plans a fresh installation');
 foreach(['joomla'=>['6.3.0','joomla_unsupported'],'php'=>['8.2.30','php_unsupported'],'database'=>['10.3.0','database_unsupported'],'schema_errors'=>[1,'schema_not_clean'],'free_bytes'=>[1024,'insufficient_storage']] as $key=>[$value,$reason])check(in_array($reason,$build(e:[...$env,$key=>$value])['blocked'],true),$key.' mismatch blocks only that site');
 check(in_array('database_unsupported',$build(e:[...$env,'database_vendor'=>'postgresql'])['blocked'],true),'unverified database engine blocked');
 check(in_array('php_extension_missing',$build(e:[...$env,'php_extensions'=>[]])['blocked'],true),'required PHP module blocked');
 $row=['id'=>100,'identity'=>$report['identity'],'version'=>'1.0.0','package_id'=>0,'protected'=>0,'enabled'=>1];
 check(!$build(b:[$row])['blocked']&&$build(b:[$row])['targets'][0]['kind']==='update','same identity with older version plans an update');
 check(in_array('identity_or_version_conflict',$build(b:[...[$row],$row])['blocked'],true),'duplicate identity blocks');
 check(in_array('identity_or_version_conflict',$build(b:[[...$row,'version'=>'2.0.0']])['blocked'],true),'equal version is never forced or reinstalled');
 check(in_array('identity_or_version_conflict',$build(b:[[...$row,'version'=>'3.0.0']])['blocked'],true),'downgrade is blocked');
 check(in_array('identity_or_version_conflict',$build(b:[[...$row,'protected'=>1]])['blocked'],true),'protected extension is blocked');
 check(in_array('update_owning_package',$build(b:[[...$row,'package_id'=>44]])['blocked'],true),'independent update cannot steal packaged child');
 $constraint=['identity'=>['type'=>'component','element'=>'com_dependency','folder'=>'','client_id'=>1],'min'=>'1.0.0','max'=>'2.0.0'];
 check(in_array('dependencies_unsatisfied',$build(p:[...$profile,'dependencies'=>[$constraint]])['blocked'],true),'missing dependency blocks');
 $dependency=['id'=>101,'identity'=>$constraint['identity'],'version'=>'1.2.0','package_id'=>0,'protected'=>0,'enabled'=>1];
 check(!$build(p:[...$profile,'dependencies'=>[$constraint]],b:[$dependency])['blocked'],'installed compatible dependency accepted');
 check(in_array('conflicts_unsatisfied',$build(p:[...$profile,'conflicts'=>[$constraint]],b:[$dependency])['blocked'],true),'declared installed conflict blocks');
 check(Plan::hash($build(b:[$dependency]))!==Plan::hash($build(b:[[...$dependency,'enabled'=>0]])),'changed installed baseline invalidates exact approval');
 check($build(e:[...$env,'free_bytes'=>1073741823])['environment_sha256']===$plan['environment_sha256'],'ordinary free-space fluctuation does not invalidate a safe plan');
 check($build(e:[...$env,'php_extensions'=>['curl','zip','additional_module']])['environment_sha256']===$plan['environment_sha256'],'different unrelated CLI modules do not invalidate declared platform compatibility');
 rejects(fn()=>Plan::profile([...$profile,'php_max'=>'8.0.0']),'inverted compatibility range rejected');
 rejects(fn()=>Plan::profile([...$profile,'evidence'=>'http://vendor.example.invalid']),'vendor evidence requires HTTPS');
 rejects(fn()=>Plan::profile([...$profile,'mysql_min'=>'','mariadb_min'=>'']),'unknown database compatibility cannot be assumed');
 check(in_array('database_unsupported',$build(p:[...$profile,'mariadb_max'=>'10.4.28'])['blocked'],true),'database upper bound is exclusive and blocks too-new servers');
 rejects(fn()=>Plan::profile([...$profile,'mysql_max'=>'5.7.0']),'inverted database range cannot silently permit a server');
 rejects(fn()=>Plan::profile([...$profile,'conflicts'=>[[...$constraint,'min'=>'2.0.0','max'=>'1.0.0']]]),'inverted conflict range cannot silently bypass a conflict');
 $zip=new ZipArchive();$zip->open($path);$zip->addFromString('../escape.php','bad');$zip->close();rejects(fn()=>Archive::inspect($path,hash_file('sha256',$path)),'archive traversal rejected before extraction');
 echo json_encode(['passed'=>count($checks),'checks'=>$checks]);
}finally{unlink($path);rmdir($dir);}
