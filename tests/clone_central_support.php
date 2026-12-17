<?php
/** Same full-copy fixture through actual Central grants, metadata coordinator, GuidedMaintenance and installed CLI. */
use Nicode\Component\NicodeWebMonitor\Administrator\Service as Central;
use Nicode\Plugin\System\NicodeWebMonitor\Maintenance as M;
if(PHP_SAPI!=='cli'||!isset($qaNativeDb,$qaOperation,$qaNativeRestore,$qaOwnerRoot))exit(2);
$qaCentralVault=new Central\CredentialVault($qaApp->get('secret'));$qaRegistry=new Central\SiteRegistry($qaNativeDb,$qaCentralVault,$qaOwnerRoot);$qaCentralSite=0;$qaBeforeCentralRestore=$qaNativeRestore;
$qaNativeRestore=function()use($qaNativeDb,$qaOperation,$qaRegistry,&$qaCentralSite,$qaBeforeCentralRestore){if($qaCentralSite){$qaNativeDb->setQuery('DELETE FROM #__nwm_clone_operations WHERE operation='.$qaNativeDb->quote($qaOperation).' AND source='.(int)$qaCentralSite.' AND target='.(int)$qaCentralSite)->execute();$qaRegistry->remove($qaCentralSite);}$qaBeforeCentralRestore();};
$qaProof=bin2hex(random_bytes(32));$qaCentralSite=$qaRegistry->add('Disposable full clone coordinator',$qaUrl,'1.1.1.1',$qaIdentity,$qaProof);$qaNativeDb->setQuery("UPDATE #__nwm_sites SET connection_type='local' WHERE id=".$qaCentralSite)->execute();$qaGrants=new Central\CapabilityGrants($qaNativeDb,$qaCentralVault);
foreach(['clonesource'=>$qaSourceToken,'clonetarget'=>$qaTargetToken] as $cap=>$token){$grantId=bin2hex(random_bytes(32));$p=json_decode($qaNativeDb->setQuery('SELECT params FROM #__extensions WHERE '.$qaWhere)->loadResult(),true,64,JSON_THROW_ON_ERROR);$p['grant_'.$cap]=$grantId;$qaNativeDb->setQuery('UPDATE #__extensions SET params='.$qaNativeDb->quote(json_encode($p,JSON_THROW_ON_ERROR)).' WHERE '.$qaWhere)->execute();$qaGrants->claim(['site_id'=>$qaIdentity,'capability'=>$cap,'credential'=>$token,'grant_id'=>$grantId],$qaProof,true);$qaGrants->accept($qaCentralSite,$cap,$grantId,$qaOwnerRoot,true);}
$qaCoordinator=new Central\CloneCoordinator($qaNativeDb,$qaCentralVault,$qaOwnerRoot);
$qaExport=new class($qaCoordinator,$qaLeaseNative,$qaSync) {
 public function __construct(private $coordinator,private $lease,private $sync){}
 public function prepare($attestation,$grant,$proof){return $this->coordinator->view($attestation['binding']['operation'])['source'];}
 public function queue($op,$hash,$yes){($this->sync)();$this->coordinator->capture($op,$hash,$yes);return $this->coordinator->view($op)['source'];}
 public function status($op){($this->sync)();return $this->coordinator->view($op)['source'];}
 public function run($op){global $qaRunCron;($this->sync)();return $qaRunCron();}
 public function chunk($op,$token,$index){($this->sync)();return $this->lease->transfer('chunk',$op,$token,$index);}
};
$qaReceiver=new class($qaCoordinator,$qaLeaseNative,$qaSetup,$qaRunCron,$qaSync,$qaCentralSite,$qaNativeDb) {
 public function __construct(private $coordinator,private $lease,private $setup,private $cron,private $sync,private $site,private $db){}
 public function prepare($op,$slot,$source,$site,$url,$grant){$this->coordinator->begin($op,$this->site,$this->site,$slot,true);return $this->coordinator->view($op)['target'];}
 public function attest($op,$token){return $this->lease->transfer('attest',$op,$token,null);}
 public function receive($op,$export,$yes){($this->sync)();$this->coordinator->receive($op,$yes);return $this->coordinator->view($op)['target'];}
 public function status($op){$result=$this->coordinator->view($op)['target'];$raw=$this->db->setQuery('SELECT * FROM #__nwm_clone_operations WHERE operation='.$this->db->quote($op))->loadAssoc();global $qaPassword;check(!str_contains(json_encode($raw),$qaPassword)&&!str_contains(json_encode($raw),'download_token'),'full copy through Central persists no DB password or transfer lease');return $result;}
 public function queue($op,$hash,$yes){$this->coordinator->create($op,$hash,$yes);return $this->coordinator->view($op)['target'];}
 public function run($op){global $qaFetches;$result=($this->cron)();$status=$this->coordinator->view($op)['target'];if(isset($status['received_bytes']))$qaFetches=(int)ceil($status['received_bytes']/M\CloneCrypto::BLOCK);return $result;}
 public function localAccess($op,$yes){return $this->setup->access($op,$yes);}
};
