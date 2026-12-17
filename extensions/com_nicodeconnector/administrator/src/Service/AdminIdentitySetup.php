<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeConnector\Administrator\Service;
use Joomla\CMS\User\User;use Joomla\Database\DatabaseInterface;
use Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeAdminAccess;

/** Local root owns account, duration and the exact activity disclosure. */
final class AdminIdentitySetup
{
 public function __construct(private DatabaseInterface $db,private User $user,private string $secret){}
 private function permit():void{if($this->user->guest||$this->user->block||!$this->user->authorise('core.admin'))throw new \RuntimeException('Access denied',403);}
 private function p():array{return json_decode($this->db->setQuery("SELECT params FROM #__extensions WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor'")->loadResult()??'{}',true,32,JSON_THROW_ON_ERROR);}
 private function lock(\Closure $f):mixed{$k=$this->db->quote('nwm-connector:'.substr(hash('sha256',$this->db->getPrefix().JPATH_ROOT),0,40));if(!(int)$this->db->setQuery('SELECT GET_LOCK('.$k.',0)')->loadResult())throw new \RuntimeException('access_busy');try{return $f();}finally{$this->db->setQuery('SELECT RELEASE_LOCK('.$k.')')->loadResult();}}
 private function save(array $p):void{$this->db->setQuery('UPDATE #__extensions SET params='.$this->db->quote(json_encode($p,JSON_THROW_ON_ERROR))." WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor'")->execute();}
 public function state():array{$this->permit();(new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeAdminActivity($this->db,$this->secret))->prune();$p=$this->p();$problem='';if(($p['access_enabled']??false)===true)try{(new NativeAdminAccess($this->db,$this->secret))->target($p,false);}catch(\Throwable $e){$problem=isset(AdminAccess::ERRORS[$e->getMessage()])?$e->getMessage():'access_not_prepared';}
  return ['access_enabled'=>($p['access_enabled']??false)===true,'access_user'=>(int)($p['access_user']??0),'access_seconds'=>(int)($p['access_seconds']??600),'access_revision'=>$p['access_revision']??'','access_problem'=>$problem,
   'users'=>$this->db->setQuery('SELECT id,username,name FROM #__users WHERE block=0 ORDER BY username',0,501)->loadAssocList(),'access_sessions'=>$this->db->setQuery("SELECT operation,account,state,issued_at,session_expires_at FROM #__nwm_connector_access ORDER BY updated_at DESC",0,50)->loadAssocList(),
   'activity_record'=>($p['activity_record']??false)===true,'activity_share'=>($p['activity_share']??false)===true,'activity_identities'=>($p['activity_identities']??false)===true,'activity_sources'=>($p['activity_sources']??false)===true,'activity_events'=>$p['activity_events']??[],'activity_revision'=>$p['activity_revision']??'',
   'activity_count'=>(int)$this->db->setQuery('SELECT COUNT(*) FROM #__nwm_connector_activity')->loadResult(),'activity_dropped'=>(int)$this->db->setQuery('SELECT COALESCE(SUM(dropped),0) FROM #__nwm_connector_activity_limits')->loadResult()];
 }
 public function access(bool $enabled,int $user,int $seconds,string $url,string $expected,bool $confirmed):void{
  $this->permit();if(!$confirmed)throw new \RuntimeException('access_confirmation_required');$this->lock(function()use($enabled,$user,$seconds,$url,$expected){$p=$this->p();if(($p['access_revision']??'')!==$expected)throw new \RuntimeException('access_scope_changed');$p['access_enabled']=$enabled;$p['access_user']=$user;$p['access_seconds']=$seconds;$p['access_owner']=(int)$this->user->id;$p['access_revision']=bin2hex(random_bytes(32));
   $parsed=parse_url($url);if(!$parsed||($parsed['scheme']??'')!=='https'||isset($parsed['user'])||isset($parsed['pass'])||isset($parsed['query'])||isset($parsed['fragment']))throw new \RuntimeException('access_not_prepared');$p['access_url']=rtrim($url,'/');$service=new NativeAdminAccess($this->db,$this->secret);if($enabled)$service->target($p,false);$service->revokeAll();$this->save($p);
  });
 }
 public function activity(bool $record,bool $share,bool $identities,bool $sources,array $events,string $expected,bool $confirmed):void{
  $this->permit();if(!$confirmed||!array_is_list($events)||array_diff($events,AdminAccess::EVENTS)||($record&&!$events))throw new \RuntimeException('access_confirmation_required');
  $this->lock(function()use($record,$share,$identities,$sources,$events,$expected){$p=$this->p();if(($p['activity_revision']??'')!==$expected)throw new \RuntimeException('access_scope_changed');$p['activity_record']=$record;$p['activity_share']=$record&&$share;$p['activity_identities']=$record&&$identities;$p['activity_sources']=$record&&$sources;$p['activity_events']=array_values(array_unique($events));$p['activity_owner']=(int)$this->user->id;$p['activity_epoch']=$p['activity_epoch']??bin2hex(random_bytes(16));$p['activity_revision']=bin2hex(random_bytes(32));$this->save($p);});
 }
 public function clearActivity(string $expected,bool $confirmed):void{$this->permit();if(!$confirmed)throw new \RuntimeException('access_confirmation_required');$this->lock(function()use($expected){$p=$this->p();if(($p['activity_revision']??'')!==$expected)throw new \RuntimeException('access_scope_changed');$this->db->transactionStart(true);try{$this->db->setQuery('DELETE FROM #__nwm_connector_activity')->execute();$this->db->setQuery('DELETE FROM #__nwm_connector_activity_limits')->execute();$p['activity_epoch']=bin2hex(random_bytes(16));$p['activity_revision']=bin2hex(random_bytes(32));$this->save($p);$this->db->transactionCommit(true);}catch(\Throwable $e){$this->db->transactionRollback(true);throw $e;}});}
 public function revokeSessions(bool $confirmed):void{$this->permit();if(!$confirmed)throw new \RuntimeException('access_confirmation_required');(new NativeAdminAccess($this->db,$this->secret))->revokeAll();}
}
