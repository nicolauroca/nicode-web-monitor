<?php
declare(strict_types=1);
namespace Nicode\Plugin\System\NicodeWebMonitor\Maintenance;
use Joomla\CMS\Access\Access;use Joomla\CMS\Factory;use Joomla\CMS\User\User;use Joomla\CMS\User\UserHelper;use Joomla\Database\DatabaseInterface;

/** Native user events run only in CLI, once. Private plans are AEAD-encrypted at rest. */
final class NativeRemoteUsers
{
 public function __construct(private DatabaseInterface $db,private string $secret,private ?string $capability=null,private ?string $authenticatedHash=null){}
 private function params():array{return json_decode($this->db->setQuery("SELECT params FROM #__extensions WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor' AND enabled=1")->loadResult()??'{}',true,32,JSON_THROW_ON_ERROR);}
 private function authority(array $params):void{if($this->authenticatedHash!==null){if(!in_array($this->capability,['users','usermanage'],true))throw new \RuntimeException('users_not_allowed');$field=CapabilityPolicy::get($this->capability)['hash'];if(!preg_match('/^[a-f0-9]{64}$/D',$this->authenticatedHash)||!hash_equals($this->authenticatedHash,(string)($params[$field]??'')))throw new \RuntimeException('users_not_allowed');}}
 public function groupAllowed(int $id):bool{if($id<1||in_array($id,[1,(int)\Joomla\CMS\Component\ComponentHelper::getParams('com_users')->get('guest_usergroup',9)],true))return false;foreach([['core.admin',null],['core.login.admin',null],['core.login.api',null],['core.manage','com_users'],['core.manage','com_nicodewebmonitor'],['core.manage','com_nicodeconnector']] as [$a,$asset])if(Access::checkGroup($id,$a,$asset))return false;return (bool)$this->db->setQuery('SELECT id FROM #__usergroups WHERE id='.$id)->loadResult();}
 public function policy(bool $write=false):array{
  Access::clearStatics();$p=$this->params();$this->authority($p);if($write&&$this->authenticatedHash!==null&&$this->capability!=='usermanage')throw new \RuntimeException('users_not_allowed');$c=$p['users_policy']??[];$owner=new User((int)($c['actor']??0));
  if($owner->guest||$owner->block||$owner->requireReset||!$owner->authorise('core.admin')||!preg_match('/^[a-f0-9]{32}$/D',$c['revision']??'')||!is_array($c['groups']??null)||!$c['groups']||($c['share']??false)!==true)throw new \RuntimeException('users_not_allowed');
  foreach($c['groups'] as $g)if(!is_int($g)||!$this->groupAllowed($g))throw new \RuntimeException('users_protected');
  if($write&&(!preg_match('/^[a-f0-9]{64}$/D',$p['user_manage_token_hash']??'')||empty($c['actions'])))throw new \RuntimeException('users_not_allowed');
  if($write&&!Factory::getApplication()->get('session_metadata',true))throw new \RuntimeException('users_not_allowed');
  return $c;
 }
 private function target(int $id,array $c):User{
  $u=new User($id);$u->clearAccessRights();if($u->guest||!$u->id||!$u->groups||array_diff(array_map('intval',$u->groups),$c['groups']))throw new \RuntimeException('users_protected');
  foreach(['core.admin','core.login.admin','core.login.api'] as $a)if($u->authorise($a))throw new \RuntimeException('users_protected');
  foreach(['com_users','com_nicodewebmonitor','com_nicodeconnector'] as $asset)if($u->authorise('core.manage',$asset))throw new \RuntimeException('users_protected');return $u;
 }
 private function publicUser(User $u,array $c):array{$groups=array_map('intval',array_values($u->groups));sort($groups);return ['id'=>(int)$u->id,'username'=>$u->username,'name'=>($c['names']??false)?$u->name:null,'email'=>($c['emails']??false)?$u->email:null,'blocked'=>(bool)$u->block,'reset_required'=>(bool)$u->requireReset,'groups'=>$groups];}
 private function snapshot(User $u):string{$groups=array_map('intval',array_values($u->groups));sort($groups);return RemoteUsers::hash(['id'=>(int)$u->id,'name'=>$u->name,'username'=>$u->username,'email'=>$u->email,'block'=>(int)$u->block,'reset'=>(int)$u->requireReset,'groups'=>$groups,'password'=>$u->password,'activation'=>$u->activation,'params'=>$this->db->setQuery('SELECT params FROM #__users WHERE id='.(int)$u->id)->loadResult()]);}
 public function directory(int $page,string $search):array{
  $c=$this->policy();if($page<1||$page>10000||!mb_check_encoding($search,'UTF-8')||mb_strlen($search)>100)throw new \InvalidArgumentException('users_invalid');$ids=implode(',',$c['groups']);
  $query='SELECT u.id FROM #__users u WHERE EXISTS (SELECT 1 FROM #__user_usergroup_map m WHERE m.user_id=u.id AND m.group_id IN ('.$ids.')) AND NOT EXISTS (SELECT 1 FROM #__user_usergroup_map m WHERE m.user_id=u.id AND m.group_id NOT IN ('.$ids.'))';
  if($search!==''){$like=$this->db->quote('%'.$this->db->escape($search,true).'%',false);$query.=' AND (u.username LIKE '.$like.(($c['names']??false)?' OR u.name LIKE '.$like:'').(($c['emails']??false)?' OR u.email LIKE '.$like:'').')';}
  $rows=$this->db->setQuery($query.' ORDER BY u.id',0,1001)->loadColumn();if(count($rows)>1000)throw new \RuntimeException('users_directory_limit');$items=[];foreach($rows as $id)try{$items[]=$this->publicUser($this->target((int)$id,$c),$c);}catch(\RuntimeException $e){if($e->getMessage()!=='users_protected')throw $e;}
  return ['items'=>array_slice($items,($page-1)*25,25),'page'=>$page,'pages'=>max(1,(int)ceil(count($items)/25)),'total'=>count($items),'revision'=>$c['revision'],'at'=>time(),'options'=>$this->options()];
 }
 public function detail(int $id):array{$c=$this->policy();return ['user'=>$this->publicUser($this->target($id,$c),$c),'options'=>$this->options()];}
 public function options():array{$c=$this->policy();$items=[];foreach($c['groups'] as $id)$items[]=['id'=>$id,'title'=>$this->db->setQuery('SELECT title FROM #__usergroups WHERE id='.$id)->loadResult()];return ['groups'=>$items,'actions'=>$c['actions']??[],'names'=>(bool)($c['names']??false),'emails'=>(bool)($c['emails']??false),'revision'=>$c['revision']];}
 private function locked(\Closure $f):mixed{$k=$this->db->quote('nwm-users:'.substr(hash('sha256',$this->db->getPrefix().JPATH_ROOT),0,40));if(!(int)$this->db->setQuery('SELECT GET_LOCK('.$k.',0)')->loadResult())throw new \RuntimeException('users_busy');try{return $f();}finally{$this->db->setQuery('SELECT RELEASE_LOCK('.$k.')')->loadResult();}}
 private function row(string $op):?array{RemoteUsers::operation($op);return $this->db->setQuery('SELECT * FROM #__nwm_connector_user_operations WHERE operation='.$this->db->quote($op))->loadAssoc()?:null;}
 private function plan(array $r):?array{return $r['sealed_plan']===''?null:json_decode((new CredentialVault($this->secret))->open('users:'.$r['operation'],$r['sealed_plan']),true,24,JSON_THROW_ON_ERROR);}
 private function prune():void{$keep='';$params=$this->params();if(!empty($params['maintenance_storage'])){$owner=(new MaintenanceGate($params['maintenance_storage'],JPATH_ROOT))->currentOwner()??'';if(str_starts_with($owner,'users:'))$keep=' AND operation<>'.$this->db->quote(substr($owner,6));}$this->db->setQuery("DELETE FROM #__nwm_connector_user_operations WHERE updated_at<".(time()-2592000)." AND (state IN ('complete','cancelled','revoked','reviewed') OR (state='prepared' AND expires_at<".time().'))'.$keep)->execute();}
 private function state(string $op,string $state,int $result=0):void{$this->db->setQuery('UPDATE #__nwm_connector_user_operations SET state='.$this->db->quote($state).',result_id='.$result.',updated_at='.time().' WHERE operation='.$this->db->quote($op))->execute();}
 public function status(string $op):array{
  $this->authority($this->params());
  $r=$this->row($op);if(!$r)return ['operation'=>$op,'state'=>'unknown','plan'=>null,'review_hash'=>'','expires_at'=>0,'result_id'=>0];$plan=$this->plan($r);$visible=null;
  if($plan)try{$c=$this->policy();$p=$this->params();if(hash_equals($plan['policy'],RemoteUsers::hash($c))&&hash_equals($plan['grant'],(string)($p['user_manage_token_hash']??'')))$visible=array_intersect_key($plan,array_flip(['action','user','data','before','after','policy_revision','group_names']));}catch(\Throwable){}
  return ['operation'=>$op,'state'=>$r['state']==='prepared'&&(int)$r['expires_at']<time()?'expired':$r['state'],'plan'=>$visible,'review_hash'=>$visible?$r['review_hash']:'','expires_at'=>(int)$r['expires_at'],'result_id'=>(int)$r['result_id']];
 }
 private function build(array $intent,array $c):array{
  if(!in_array($intent['action'],$c['actions']??[],true))throw new \RuntimeException('users_not_allowed');$id=$intent['user'];$action=$intent['action'];$data=$intent['data'];
  if(in_array($action,['create','edit'],true)&&(!($c['names']??false)||!($c['emails']??false)))throw new \RuntimeException('users_not_allowed');
  if(isset($data['groups']))foreach($data['groups'] as $g)if(!in_array($g,$c['groups'],true)||!$this->groupAllowed($g))throw new \RuntimeException('users_protected');
  $u=$id?$this->target($id,$c):null;$before=$u?$this->publicUser($u,$c):null;
  if(isset($data['email'])){$sql='SELECT id FROM #__users WHERE id<>'.$id.' AND (email='.$this->db->quote($data['email']);if(isset($data['username']))$sql.=' OR username='.$this->db->quote($data['username']);if($this->db->setQuery($sql.')')->loadResult())throw new \RuntimeException('users_conflict');}
  if($action==='delete'){
   if(!(int)$u->block)throw new \RuntimeException('users_protected');foreach(['content'=>['created_by','modified_by'],'categories'=>['created_user_id','modified_user_id']] as $table=>$fields)if($this->db->setQuery('SELECT id FROM #__'.$table.' WHERE '.$fields[0].'='.$id.' OR '.$fields[1].'='.$id,0,1)->loadResult())throw new \RuntimeException('users_content_owner');
  }
  $after=$before;switch($action){case 'create':$after=['id'=>0,'username'=>$data['username'],'name'=>$data['name'],'email'=>$data['email'],'blocked'=>true,'reset_required'=>true,'groups'=>$data['groups']];break;case 'edit':$after['name']=$data['name'];$after['email']=$data['email'];break;case 'block':$after['blocked']=true;break;case 'unblock':if((string)$u->activation!=='')throw new \RuntimeException('users_protected');$after['blocked']=false;break;case 'groups':$after['groups']=$data['groups'];break;case 'reset_required':$after['reset_required']=true;break;case 'delete':$after=null;}
  if($u&&$after===$before)throw new \RuntimeException('users_already_desired');
  $expected=$after;if($u&&$expected){$expected['name']=$expected['name']??$u->name;$expected['email']=$expected['email']??$u->email;}
  $groupNames=[];foreach($c['groups'] as $g)$groupNames[$g]=(string)$this->db->setQuery('SELECT title FROM #__usergroups WHERE id='.$g)->loadResult();
  return $intent+['before'=>$before,'after'=>$after,'expected'=>$expected,'baseline'=>$u?$this->snapshot($u):'','policy'=>RemoteUsers::hash($c),'policy_revision'=>$c['revision'],'group_names'=>$groupNames,'grant'=>$this->params()['user_manage_token_hash']];
 }
 public function prepare(string $op,string $action,int $id,array $data):array{
  RemoteUsers::operation($op);$intent=RemoteUsers::intent($action,$id,$data);$inputHash=RemoteUsers::hash($intent);
  return $this->locked(function()use($op,$intent,$inputHash){$c=$this->policy(true);$old=$this->row($op);if($old){if($old['state']!=='cancelled'&&!hash_equals($old['request_hash'],$inputHash))throw new \RuntimeException('users_changed');return $this->status($op);}$this->prune();
   if((int)$this->db->setQuery('SELECT COUNT(*) FROM #__nwm_connector_user_operations')->loadResult()>=1000||(int)$this->db->setQuery('SELECT COUNT(*) FROM #__nwm_connector_user_operations WHERE created_at>'.(time()-3600))->loadResult()>=20)throw new \RuntimeException('users_busy');
   if($intent['user']&&(int)$this->db->setQuery('SELECT COUNT(*) FROM #__nwm_connector_user_operations WHERE target='.$intent['user']." AND state NOT IN ('complete','cancelled','revoked','reviewed') AND (state<>'prepared' OR expires_at>=".time().')')->loadResult())throw new \RuntimeException('users_busy');
   $plan=$this->build($intent,$c);$until=time()+600;$hash=RemoteUsers::hash(['operation'=>$op,'plan'=>$plan,'until'=>$until]);$r=(object)['operation'=>$op,'target'=>$intent['user'],'state'=>'prepared','request_hash'=>$inputHash,'review_hash'=>$hash,'sealed_plan'=>(new CredentialVault($this->secret))->seal('users:'.$op,json_encode($plan,JSON_THROW_ON_ERROR)),'expires_at'=>$until,'created_at'=>time(),'updated_at'=>time()];$this->db->insertObject('#__nwm_connector_user_operations',$r);return $this->status($op);
  });
 }
 private function preflight(array $r):array{$plan=$this->plan($r);$c=$this->policy(true);if(!$plan||!hash_equals($plan['policy'],RemoteUsers::hash($c))||!hash_equals($plan['grant'],(string)($this->params()['user_manage_token_hash']??''))||(int)$r['expires_at']<time())throw new \RuntimeException('users_changed');$fresh=$this->build(RemoteUsers::intent($plan['action'],$plan['user'],$plan['data']),$c);if($fresh!==$plan)throw new \RuntimeException('users_changed');return $plan;}
 public function queue(string $op,string $hash):array{return $this->locked(function()use($op,$hash){$r=$this->row($op);if(!$r||!hash_equals($r['review_hash'],$hash))throw new \RuntimeException('users_confirmation_required');if($r['state']!=='prepared')return $this->status($op);$this->preflight($r);$this->state($op,'queued');return $this->status($op);});}
 public function cancel(string $op):array{return $this->locked(function()use($op){$r=$this->row($op);if(!$r){$this->prune();if((int)$this->db->setQuery('SELECT COUNT(*) FROM #__nwm_connector_user_operations')->loadResult()>=1000)throw new \RuntimeException('users_busy');$row=(object)['operation'=>$op,'state'=>'cancelled','sealed_plan'=>'','created_at'=>time(),'updated_at'=>time()];$this->db->insertObject('#__nwm_connector_user_operations',$row);}elseif(in_array($r['state'],['prepared','queued'],true))$this->state($op,'cancelled');return $this->status($op);});}
 public function run():array{
  if(PHP_SAPI!=='cli')throw new \RuntimeException('CLI required');$k=$this->db->quote('nwm-connector:'.substr(hash('sha256',$this->db->getPrefix().JPATH_ROOT),0,40));if(!(int)$this->db->setQuery('SELECT GET_LOCK('.$k.',0)')->loadResult())return ['state'=>'waiting'];
  try{return $this->locked(function(){
   $this->prune();
   $p=$this->params();$gate=!empty($p['maintenance_storage'])?new MaintenanceGate($p['maintenance_storage'],JPATH_ROOT):null;
   if($gate&&str_starts_with($prior=$gate->currentOwner()??'','users:')){$finished=$this->row(substr($prior,6));if($finished&&in_array($finished['state'],['complete','reviewed','revoked','cancelled'],true))$gate->run($prior,fn()=>['status'=>'complete']);}
   $r=$this->db->setQuery("SELECT * FROM #__nwm_connector_user_operations WHERE state IN ('queued','verifying','executing') ORDER BY updated_at,operation",0,1)->loadAssoc();
   if(!$r){if($gate&&str_starts_with($owner=$gate->currentOwner()??'','users:')){$old=$this->row(substr($owner,6));if($old&&in_array($old['state'],['complete','reviewed','revoked','cancelled'],true))$gate->run($owner,fn()=>['status'=>'complete']);}return ['state'=>'idle'];}
   if(!$gate)return $this->runOne($r);$owner='users:'.$r['operation'];if($gate->currentOwner()!==null&&$gate->currentOwner()!==$owner)return ['state'=>'waiting'];
   $result=$gate->run($owner,function()use($r){$out=$this->runOne($r);return ['status'=>in_array($out['state'],['complete','revoked','cancelled'],true)?'complete':'pending']+$out;});unset($result['status']);return $result;
  });}finally{$this->db->setQuery('SELECT RELEASE_LOCK('.$k.')')->loadResult();}
 }
 private function runOne(array $r):array{
  $op=$r['operation'];
   if($r['state']==='executing'){$this->state($op,'uncertain',(int)$r['result_id']);return ['state'=>'uncertain'];}
   if($r['state']==='verifying')return $this->verify($r);
   try{$plan=$this->preflight($r);}catch(\Throwable){$this->state($op,'revoked');return ['state'=>'revoked'];}
   if($plan['user'])$this->guardAccount($plan['user']);
   $this->state($op,'executing');$app=Factory::getApplication();$old=$app->getIdentity()??new User();$account=new User((int)$this->policy(true)['actor']);$result=0;$transaction=false;
   try{
    $this->db->transactionStart(true);$transaction=true;
    if($plan['user'])$this->db->setQuery('SELECT id FROM #__users WHERE id='.$plan['user'].' FOR UPDATE')->loadResult();
    $this->db->setQuery("SELECT extension_id FROM #__extensions WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor' FOR UPDATE")->loadResult();
    $plan=$this->preflight($r);
    $app->loadIdentity($account);$u=$plan['user']?new User($plan['user']):new User();$data=$plan['data'];
    if($plan['action']==='delete'){$this->retireSessions((int)$u->id,$u->username);if(!$u->delete())throw new \RuntimeException('users_unavailable');$result=$plan['user'];}
    else{
     $values=['id'=>$plan['user'],'groups'=>$plan['after']['groups'],'name'=>$plan['after']['name']??$u->name,'email'=>$plan['after']['email']??$u->email,'username'=>$plan['after']['username'],'block'=>(int)$plan['after']['blocked'],'requireReset'=>(int)$plan['after']['reset_required']];
     if(!$u->bind($values))throw new \RuntimeException('users_unavailable');$ok=$u->save();$result=(int)$u->id;if($result)$this->guardAccount($result);if(!$ok)throw new \RuntimeException('users_unavailable');$u->password_clear='';$this->retireSessions($result,$u->username);
    }
    $this->db->transactionCommit(true);$transaction=false;$this->state($op,'verifying',$result);return ['state'=>'verifying','operation'=>$op];
   }catch(\Throwable){if($transaction)try{$this->db->transactionRollback(true);}catch(\Throwable){}$this->state($op,'uncertain',$result);return ['state'=>'uncertain','operation'=>$op];}finally{$app->loadIdentity($old);}
 }
 private function retireSessions(int $id,string $username):void{
  $ids=$this->db->setQuery('SELECT session_id FROM #__session WHERE userid='.$id,0,101)->loadColumn();if(count($ids)>100)throw new \RuntimeException('users_busy');
  if($ids&&!Factory::getContainer()->get('session.manager')->destroySessions($ids))throw new \RuntimeException('users_unavailable');
  $this->db->setQuery('DELETE FROM #__session WHERE userid='.$id)->execute();$this->db->setQuery('DELETE FROM #__user_keys WHERE user_id='.$this->db->quote($username))->execute();
 }
 private function guardAccount(int $id):void{$this->db->setQuery('INSERT INTO #__nwm_connector_user_guards (user_id,updated_at) VALUES ('.$id.','.time().') ON DUPLICATE KEY UPDATE updated_at=VALUES(updated_at)')->execute();}
 /** Refresh only accounts actually affected here; session copies cannot retain removed frontend permissions. */
 public function refreshSession($app):void{
  $u=$app->getIdentity();if(!$u||$u->guest||!$u->id)return;$id=(int)$u->id;
  if(!$this->db->setQuery('SELECT user_id FROM #__nwm_connector_user_guards WHERE user_id='.$id)->loadResult())return;
  $exists=$this->db->setQuery('SELECT id FROM #__users WHERE id='.$id)->loadResult();$fresh=$exists?new User($id):null;
  if(!$fresh||$fresh->block){if(!$app->logout($id))throw new \RuntimeException('users_unavailable');return;}
  // A later local elevation leaves this account under Joomla's own administrator/MFA flow.
  if($fresh->authorise('core.admin')||$fresh->authorise('core.login.admin')||$fresh->authorise('core.login.api'))return;
  $changed=(bool)$fresh->requireReset!==(bool)$u->requireReset;foreach(['name','username','email','password'] as $field)if($fresh->$field!==$u->$field)$changed=true;
  $oldGroups=array_map('intval',array_values($u->groups));$newGroups=array_map('intval',array_values($fresh->groups));sort($oldGroups);sort($newGroups);if($oldGroups!==$newGroups)$changed=true;
  if($changed){if(!$app->logout($id))throw new \RuntimeException('users_unavailable');return;}
  // Preserve native MFA/authentication markers; never manufacture a replacement authenticated session.
  $u->clearAccessRights();
 }
 public function localReview(string $op):array{
  $r=$this->row($op);if(!$r||$r['state']!=='uncertain')throw new \RuntimeException('users_changed');$p=$this->plan($r);$id=(int)($r['result_id']?:$r['target']);
  if(!$id&&$p&&$p['action']==='create')$id=(int)$this->db->setQuery('SELECT id FROM #__users WHERE username='.$this->db->quote($p['data']['username']))->loadResult();
  $exists=$id&&(bool)$this->db->setQuery('SELECT id FROM #__users WHERE id='.$id)->loadResult();$u=$exists?new User($id):null;
  return ['operation'=>$op,'intent'=>$p['action']??'unknown','account'=>$u?$this->publicUser($u,['names'=>true,'emails'=>true]):null,'hash'=>RemoteUsers::hash(['operation'=>$op,'state'=>$r['state'],'at'=>(int)$r['updated_at'],'current'=>$u?$this->snapshot($u):null])];
 }
 public function resolveLocal(string $op,string $expected):void{$this->locked(function()use($op,$expected){$review=$this->localReview($op);if(!hash_equals($review['hash'],$expected))throw new \RuntimeException('users_changed');$r=$this->row($op);$this->state($op,'reviewed',(int)$r['result_id']);});}
 private function verify(array $r):array{
  $p=$this->plan($r);$id=(int)$r['result_id'];$good=$p&&$id>0;
  if($good&&$p['action']==='delete')$good=!$this->db->setQuery('SELECT id FROM #__users WHERE id='.$id)->loadResult();
  elseif($good){try{$now=$this->publicUser($this->target($id,['groups'=>$p['expected']['groups']]),['names'=>true,'emails'=>true]);$desired=$p['expected'];$desired['id']=$id;$good=$now===$desired;}catch(\Throwable){$good=false;}}
  $state=$good?'complete':'uncertain';$this->state($r['operation'],$state,$id);return ['state'=>$state,'operation'=>$r['operation']];
 }
 public function handle(string $a,array $f):array{$this->authority($this->params());if($this->authenticatedHash!==null&&(CapabilityPolicy::ACTIONS[$a][0]??null)!==$this->capability)throw new \RuntimeException('users_not_allowed');return match($a){'users_list'=>$this->directory(filter_var($f['page'],FILTER_VALIDATE_INT)?:0,(string)$f['search']),'users_detail'=>$this->detail(filter_var($f['user'],FILTER_VALIDATE_INT)?:0),'users_options'=>$this->options(),'users_prepare'=>$this->prepare($f['operation'],$f['intent'],filter_var($f['user'],FILTER_VALIDATE_INT)?:0,$f['data']),'users_status'=>$this->status($f['operation']),'users_queue'=>$this->queue($f['operation'],$f['review_hash']),'users_cancel'=>$this->cancel($f['operation']),default=>throw new \InvalidArgumentException('users_invalid')};}
}
