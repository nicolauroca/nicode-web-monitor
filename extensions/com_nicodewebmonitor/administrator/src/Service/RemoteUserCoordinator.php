<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\CMS\User\User;use Joomla\Database\DatabaseInterface;

/** Central stores workflow metadata, never directory names/emails or prepared account values. */
final class RemoteUserCoordinator
{
 public function __construct(private DatabaseInterface $db,private CredentialVault $vault,private User $user,private ?\Closure $request=null){}
 private function permit(int $site,bool $write=false):array{$this->user=new User((int)$this->user->id);if($this->user->requireReset)throw new \RuntimeException('Access denied',403);SiteAccess::permit($this->user,$site,'nwm.users');if($write)SiteAccess::permit($this->user,$site,'nwm.usermanage');$s=$this->db->setQuery('SELECT * FROM #__nwm_sites WHERE id='.$site)->loadAssoc();if(!$s)throw new \RuntimeException('users_unavailable');return $s;}
 private function call(int $site,string $action,array $fields=[],bool $write=false):array{$this->permit($site,str_starts_with($action,'users_p')||in_array($action,['users_status','users_queue','users_cancel'],true));return $this->request?($this->request)($site,$action,$fields,$write):(new GuidedMaintenance($this->db,$this->vault,$this->user))->call($site,in_array($action,['users_list','users_detail','users_options'],true)?'users':'usermanage',$action,$fields,$write,$write);}
 public function directory(int $site,int $page,string $search):array{return $this->call($site,'users_list',['page'=>$page,'search'=>$search],true);}
 public function detail(int $site,int $id):array{return $this->call($site,'users_detail',['user'=>$id]);}
 public function options(int $site):array{return $this->call($site,'users_options');}
 private function row(string $op):array{RemoteUsers::operation($op);$r=$this->db->setQuery('SELECT * FROM #__nwm_user_operations WHERE operation='.$this->db->quote($op))->loadAssoc();if(!$r)throw new \RuntimeException('users_unavailable');$s=$this->permit((int)$r['site'],true);if($s['site_id']!==$r['site_identity']||((int)$r['actor']!==(int)$this->user->id&&!$this->user->authorise('core.admin','com_nicodewebmonitor')))throw new \RuntimeException('Access denied',403);return $r;}
 private function ingest(array $r,array $reply):array{
  if(($reply['operation']??'')!==$r['operation']||!in_array($reply['state']??'',['unknown','prepared','expired','queued','executing','verifying','complete','cancelled','revoked','reviewed','uncertain'],true)||!is_int($reply['expires_at']??null)||!is_int($reply['result_id']??null)||!is_string($reply['review_hash']??null)||strlen($reply['review_hash'])>64)throw new \RuntimeException('users_unavailable');
  $plan=$reply['plan']??null;if($plan!==null){if(!is_array($plan)||($plan['action']??'')!==$r['intent']||!is_int($plan['user']??null)||!is_array($plan['data']??null)||RemoteUsers::hash(RemoteUsers::intent($plan['action'],$plan['user'],$plan['data']))!==$r['request_hash']||!preg_match('/^[a-f0-9]{64}$/D',$reply['review_hash']))throw new \RuntimeException('users_changed');if($r['review_hash']!==''&&!hash_equals($r['review_hash'],$reply['review_hash']))throw new \RuntimeException('users_changed');}
  if($plan!==null)RemoteUsers::receiptPlan($plan);
  $state=$reply['state'];$hash=$plan?$reply['review_hash']:$r['review_hash'];$this->db->setQuery('UPDATE #__nwm_user_operations SET state='.$this->db->quote($state).',review_hash='.$this->db->quote($hash).',expires_at='.$reply['expires_at'].',result_id='.$reply['result_id'].',updated_at='.time().' WHERE operation='.$this->db->quote($r['operation']))->execute();return $reply;
 }
 public function prepare(int $site,string $op,string $intent,int $target,array $data,bool $confirmed):string{
  if(!$confirmed)throw new \RuntimeException('users_confirmation_required');$s=$this->permit($site,true);RemoteUsers::operation($op);$value=RemoteUsers::intent($intent,$target,$data);$hash=RemoteUsers::hash($value);
  $old=$this->db->setQuery('SELECT * FROM #__nwm_user_operations WHERE operation='.$this->db->quote($op))->loadAssoc();if($old){$old=$this->row($op);if((int)$old['site']!==$site||!hash_equals($old['request_hash'],$hash))throw new \RuntimeException('users_changed');return $op;}
  $this->db->setQuery("DELETE FROM #__nwm_user_operations WHERE updated_at<".(time()-2592000)." AND state IN ('complete','cancelled','revoked','reviewed','expired')")->execute();
  if((int)$this->db->setQuery('SELECT COUNT(*) FROM #__nwm_user_operations WHERE site='.$site)->loadResult()>=1000||(int)$this->db->setQuery('SELECT COUNT(*) FROM #__nwm_user_operations')->loadResult()>=5000)throw new \RuntimeException('users_busy');
  $r=(object)['operation'=>$op,'site'=>$site,'site_identity'=>$s['site_id'],'actor'=>(int)$this->user->id,'intent'=>$intent,'request_hash'=>$hash,'state'=>'preparing','created_at'=>time(),'updated_at'=>time()];$this->db->insertObject('#__nwm_user_operations',$r);
  try{$reply=$this->call($site,'users_prepare',['operation'=>$op,'intent'=>$intent,'user'=>$target,'data'=>$data],true);$this->ingest((array)$r+['review_hash'=>''],$reply);}catch(\Throwable){$this->db->setQuery("UPDATE #__nwm_user_operations SET state='uncertain' WHERE operation=".$this->db->quote($op))->execute();}return $op;
 }
 public function view(string $op):array{$r=$this->row($op);$reply=$this->ingest($r,$this->call((int)$r['site'],'users_status',['operation'=>$op]));return ['record'=>$r,'receipt'=>$reply];}
 public function confirm(string $op,string $review,bool $confirmed):void{
  if(!$confirmed)throw new \RuntimeException('users_confirmation_required');$r=$this->row($op);$reply=$this->view($op)['receipt'];if(hash_equals($r['review_hash'],$review)&&in_array($reply['state'],['queued','executing','verifying','complete','reviewed'],true))return;if(!hash_equals($r['review_hash'],$review)||$reply['plan']===null||$reply['state']!=='prepared'||$reply['expires_at']<time())throw new \RuntimeException('users_changed');
  $this->db->setQuery("UPDATE #__nwm_user_operations SET state='uncertain',updated_at=".time().' WHERE operation='.$this->db->quote($op))->execute();$this->ingest($r,$this->call((int)$r['site'],'users_queue',['operation'=>$op,'review_hash'=>$review],true));(new Audit($this->db))->record((int)$r['site'],$this->user,'users_queued','requested');
 }
 public function cancel(string $op,bool $confirmed):void{if(!$confirmed)throw new \RuntimeException('users_confirmation_required');$r=$this->row($op);$this->ingest($r,$this->call((int)$r['site'],'users_cancel',['operation'=>$op],true));}
 public function recent(int $site):array{$this->permit($site,true);$out=[];foreach($this->db->setQuery('SELECT * FROM #__nwm_user_operations WHERE site='.$site.' ORDER BY updated_at DESC',0,50)->loadAssocList() as $r)if((int)$r['actor']===(int)$this->user->id||$this->user->authorise('core.admin','com_nicodewebmonitor'))$out[]=$r;return $out;}
 public function tick():array{
  if(!$this->user->authorise('core.admin','com_nicodewebmonitor')||$this->user->block)throw new \RuntimeException('Access denied',403);
  foreach($this->db->setQuery("SELECT operation,site,actor FROM #__nwm_user_operations WHERE state IN ('preparing','queued','executing','verifying','uncertain','paused') AND updated_at<".(time()-60).' ORDER BY updated_at',0,25)->loadAssocList() as $r){$actor=new User((int)$r['actor']);if(!SiteAccess::allows($actor,(int)$r['site'],'nwm.usermanage')||!SiteAccess::allows($actor,(int)$r['site'],'nwm.users')){$this->db->setQuery("UPDATE #__nwm_user_operations SET state='paused',updated_at=".time().' WHERE operation='.$this->db->quote($r['operation']))->execute();continue;}
   try{$transport=new GuidedMaintenance($this->db,$this->vault,$actor,new ControlClient(timeoutMs:5000));$service=new self($this->db,$this->vault,$actor,fn($site,$a,$f,$write)=>$transport->call($site,'usermanage',$a,$f,$write,$write));$service->view($r['operation']);return ['status'=>'checked'];}catch(\Throwable){$this->db->setQuery('UPDATE #__nwm_user_operations SET updated_at='.time().' WHERE operation='.$this->db->quote($r['operation']))->execute();return ['status'=>'attention_required'];}
  }return ['status'=>'idle'];
 }
}
