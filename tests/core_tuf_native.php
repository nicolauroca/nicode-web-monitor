<?php
declare(strict_types=1);
/** Native verifier and official registered metadata; disposable DB, no installer effects. */
if(PHP_SAPI!=='cli'||count($argv)!==4||$argv[3]!=='--allow-disposable-writes'
    ||!is_file($argv[1].'/.nwm-disposable-core')||!is_file($argv[2]))exit(2);
$_SERVER['HTTP_HOST']='localhost';$_SERVER['SCRIPT_NAME']='/cli/joomla.php';$_SERVER['REQUEST_URI']='/cli/joomla.php';$_SERVER['HTTPS']='on';
define('_JEXEC',1);define('JPATH_BASE',realpath($argv[1]));require JPATH_BASE.'/includes/defines.php';require JPATH_BASE.'/includes/framework.php';
use Joomla\CMS\Factory;use Joomla\Database\DatabaseInterface;
use Nicode\Plugin\System\NicodeWebMonitor\Maintenance\CoreTufProvider;
use Nicode\Plugin\System\NicodeWebMonitor\Maintenance\CoreTufLoader;
$qaContainer=Factory::getContainer();$qaContainer->alias('session','session.cli')->alias(Joomla\Session\SessionInterface::class,'session.cli');$qaApp=$qaContainer->get(Joomla\CMS\Application\ConsoleApplication::class);Factory::$application=$qaApp;$qaApp->createExtensionNamespaceMap();$qaApp->bootPlugin('nicodewebmonitor','system');$qaDb=$qaContainer->get(DatabaseInterface::class);if((int)$qaDb->setQuery('SELECT @@port')->loadResult()!==3308)exit(2);
foreach([CoreTufLoader::class,CoreTufProvider::class] as $qaClass)if(!class_exists($qaClass))throw new RuntimeException('Current Connector package required');
$qaInstalled=$qaDb->setQuery("SELECT extension_id,name,type,element FROM #__extensions WHERE type='file' AND element='joomla'")->loadAssoc();
$qaSources=$qaDb->setQuery('SELECT s.update_site_id,s.type,s.location FROM #__update_sites s JOIN #__update_sites_extensions x ON x.update_site_id=s.update_site_id WHERE x.extension_id='.(int)$qaInstalled['extension_id']." AND s.enabled=1 AND s.type='tuf'")->loadAssocList();if(count($qaSources)!==1)throw new RuntimeException('Single native registered TUF source required');$qaSource=$qaSources[0];$qaId=(int)$qaSource['update_site_id'];
$qaBefore=$qaDb->setQuery('SELECT * FROM #__tuf_metadata WHERE update_site_id='.$qaId)->loadAssoc();$qaHttp=new Nicode\Plugin\System\NicodeWebMonitor\Connection\SafeHttp($argv[2]);$qaChecks=[];$qaCalls=0;$qaCorrupt=false;$qaConcurrent=false;$qaDeadline=hrtime(true)+120000000000;
function check(bool $ok,string $label):void{global $qaChecks;if(!$ok)throw new RuntimeException($label);$qaChecks[]=$label;}
function rejected(Closure $f,string $reason,string $label):void{try{$f();}catch(RuntimeException $e){if($e->getMessage()!==$reason)throw $e;check(true,$label);return;}throw new RuntimeException($label);}
$qaRequest=function(...$args)use($qaDb,$qaHttp,$qaId,&$qaCalls,&$qaCorrupt,&$qaConcurrent,$qaDeadline):array{
 ++$qaCalls;$remaining=(int)(($qaDeadline-hrtime(true))/1000000);if($remaining<100)throw new RuntimeException('Test network budget');$args[5]=min($args[5],$remaining);
 $reply=$qaHttp->request(...$args);
 if($qaConcurrent){$qaConcurrent=false;$qaDb->setQuery("UPDATE #__tuf_metadata SET mirrors='{}' WHERE update_site_id=".$qaId)->execute();}
 if($qaCorrupt&&str_ends_with($args[0],'/timestamp.json')){
  $changed=json_decode($reply['body'],true,32,JSON_THROW_ON_ERROR);$changed['signed']['version']++;
  $reply['body']=json_encode($changed,JSON_THROW_ON_ERROR);
 }
 return $reply;
};
$qaProvider=new CoreTufProvider($qaDb,$qaRequest);
$qaDb->transactionStart();
try{
 $qaOffers=$qaProvider->offers($qaSource,$qaInstalled,JVERSION);
 check($qaCalls>0,'registered official metadata passes the installed native verifier over pinned TLS');
 $qaVerified=$qaDb->setQuery('SELECT * FROM #__tuf_metadata WHERE update_site_id='.$qaId)->loadAssoc();$qaTargets=json_decode($qaVerified['targets'],true,128,JSON_THROW_ON_ERROR)['signed']['targets'];
 check(is_array($qaTargets)&&count($qaTargets)>0,'only verified targets reach the native metadata cache');
 foreach($qaOffers as $offer)check(explode('.',$offer['to'])[0]===explode('.',JVERSION)[0]&&$offer['expected_bytes']>0&&$offer['hash_algorithm']==='sha512','official offer retains same-major version, signed length and digest');
 $qaFrom=str_starts_with(JVERSION,'5.')?'5.4.11':'6.2.1';$qaSelected=CoreTufProvider::select($qaTargets,$qaInstalled,$qaFrom);
 check(count($qaSelected)>=1,'compatible stable signed target supplies an exact core offer');
 $qaFirst=$qaSelected[0];check($qaFirst['expected_bytes']<134217728&&str_starts_with($qaFirst['download_url'],'https://'),'target bytes and HTTPS download remain bounded');
 $qaCopies=$qaTargets;foreach($qaCopies as &$qaTarget)$qaTarget['custom']['channel']='99.x';unset($qaTarget);check(CoreTufProvider::select($qaCopies,$qaInstalled,$qaFrom)===[],'another channel cannot supply a same-purpose offer');
 $qaCopies=$qaTargets;foreach($qaCopies as &$qaTarget)$qaTarget['custom']['stability']='Beta';unset($qaTarget);check(CoreTufProvider::select($qaCopies,$qaInstalled,$qaFrom)===[],'development targets are not offered');
 $qaCopies=$qaTargets;foreach($qaCopies as &$qaTarget)$qaTarget['hashes']=[];unset($qaTarget);check(CoreTufProvider::select($qaCopies,$qaInstalled,$qaFrom)===[],'missing strong target digest cannot enable preparation');
 $qaCopies=$qaTargets;foreach($qaCopies as &$qaTarget)$qaTarget['length']=134217729;unset($qaTarget);check(CoreTufProvider::select($qaCopies,$qaInstalled,$qaFrom)===[],'oversized targets cannot enable preparation');
 $qaCopies=$qaTargets;foreach($qaCopies as &$qaTarget)$qaTarget['custom']['php_minimum']='99.0.0';unset($qaTarget);check(CoreTufProvider::select($qaCopies,$qaInstalled,$qaFrom)===[],'native PHP compatibility is mandatory');
 $qaCopies=$qaTargets;foreach($qaCopies as &$qaTarget)$qaTarget['custom']['supported_databases']=['mysql'=>'99.0','mariadb'=>'99.0'];unset($qaTarget);check(CoreTufProvider::select($qaCopies,$qaInstalled,$qaFrom)===[],'native database compatibility is mandatory');
 $qaCopies=$qaTargets;foreach($qaCopies as &$qaTarget)$qaTarget['custom']['downloads']=[['type'=>'full','format'=>'zip','url'=>'http://example.invalid/package.zip']];unset($qaTarget);check(CoreTufProvider::select($qaCopies,$qaInstalled,$qaFrom)===[],'plaintext package destinations are refused');
 $qaCallsBefore=$qaCalls;$qaCorrupt=true;
 rejected(fn()=>$qaProvider->offers($qaSource,$qaInstalled,JVERSION),'provider_signed_metadata_unconfirmed','changed signed content is rejected by the installed native verifier');$qaCorrupt=false;
 check($qaDb->setQuery('SELECT * FROM #__tuf_metadata WHERE update_site_id='.$qaId)->loadAssoc()===$qaVerified,'failed verification does not alter prior trusted metadata');
 $qaDb->transactionStart(true);
 try{$qaDb->setQuery('UPDATE #__tuf_metadata SET root=NULL WHERE update_site_id='.$qaId)->execute();$qaCount=$qaCalls;rejected(fn()=>$qaProvider->offers($qaSource,$qaInstalled,JVERSION),'provider_trusted_root_required','missing installed trust root blocks before network');check($qaCalls===$qaCount,'remote metadata cannot bootstrap its own trust');}finally{$qaDb->transactionRollback(true);}
 $qaDb->transactionStart(true);
 try{$qaConcurrent=true;rejected(fn()=>$qaProvider->offers($qaSource,$qaInstalled,JVERSION),'provider_metadata_changed','concurrent metadata change is not overwritten');check($qaDb->setQuery('SELECT mirrors FROM #__tuf_metadata WHERE update_site_id='.$qaId)->loadResult()==='{}','concurrent cache value remains intact');}finally{$qaDb->transactionRollback(true);}
 $qaNoRequests=0;$qaLoader=new CoreTufLoader('https://example.invalid/',function()use(&$qaNoRequests){++$qaNoRequests;throw new RuntimeException('Unexpected network');});
 foreach(['../root.json','/root.json','https://other.invalid/root.json','%2e%2e/root.json','1.root.json?x=1','root\\x.json','./root.json'] as $qaBad)rejected(fn()=>$qaLoader->load($qaBad,1024),'provider_metadata_invalid','noncanonical metadata locator rejected: '.$qaBad);
 check($qaNoRequests===0,'invalid locators cannot reach any transport');
 // Shadow only provider registration. Nine legacy rows precede the real signed
 // source, so a bounded unordered read would hide it or contact the legacy URL.
 $qaDb->setQuery('CREATE TEMPORARY TABLE #__update_sites (update_site_id INTEGER,type VARCHAR(32),location TEXT,extra_query TEXT,enabled INTEGER)')->execute();
 try{
  $qaDb->setQuery('CREATE TEMPORARY TABLE #__update_sites_extensions (update_site_id INTEGER,extension_id INTEGER)')->execute();
  try{
   for($qaIndex=0;$qaIndex<9;++$qaIndex){
    $qaLegacy=100000+$qaIndex;
    $qaDb->setQuery('INSERT INTO #__update_sites VALUES ('.$qaLegacy.", 'extension', 'http://example.invalid/legacy.xml', '', 1)")->execute();
    $qaDb->setQuery('INSERT INTO #__update_sites_extensions VALUES ('.$qaLegacy.','.(int)$qaInstalled['extension_id'].')')->execute();
   }
   $qaDb->setQuery('INSERT INTO #__update_sites VALUES ('.$qaId.", 'tuf', ".$qaDb->quote($qaSource['location']).", '', 1)")->execute();
   $qaDb->setQuery('INSERT INTO #__update_sites_extensions VALUES ('.$qaId.','.(int)$qaInstalled['extension_id'].')')->execute();
   $qaMixed=new Nicode\Plugin\System\NicodeWebMonitor\Maintenance\ProviderUpdates($qaDb,$qaHttp,JVERSION);
   $qaMixedOffers=$qaMixed->offers((int)$qaInstalled['extension_id'],true);
   check(count($qaMixedOffers)===count($qaOffers),'registered TUF remains authoritative when legacy sources exceed the query bound');
   $qaDb->transactionStart(true);
   try{
    $qaDb->setQuery('UPDATE #__tuf_metadata SET root=NULL WHERE update_site_id='.$qaId)->execute();
    rejected(fn()=>(new Nicode\Plugin\System\NicodeWebMonitor\Maintenance\ProviderUpdates($qaDb,$qaHttp,JVERSION))->offers((int)$qaInstalled['extension_id'],true),'provider_trusted_root_required','unconfirmed signed source cannot downgrade to a registered XML feed');
   }finally{$qaDb->transactionRollback(true);}
  }finally{$qaDb->setQuery('DROP TEMPORARY TABLE #__update_sites_extensions')->execute();}
 }finally{$qaDb->setQuery('DROP TEMPORARY TABLE #__update_sites')->execute();}
}finally{$qaDb->transactionRollback();}
check($qaDb->setQuery('SELECT * FROM #__tuf_metadata WHERE update_site_id='.$qaId)->loadAssoc()===$qaBefore,'native metadata fixture restores the complete original row');
echo json_encode(['passed'=>count($qaChecks),'checks'=>$qaChecks,'joomla'=>JVERSION,'offers'=>count($qaOffers),'updates_installed'=>false],JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT),"\n";
