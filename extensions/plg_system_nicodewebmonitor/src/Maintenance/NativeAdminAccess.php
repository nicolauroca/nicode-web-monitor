<?php
declare(strict_types=1);
namespace Nicode\Plugin\System\NicodeWebMonitor\Maintenance;
use Joomla\CMS\Factory;use Joomla\CMS\User\User;use Joomla\Database\DatabaseInterface;
use Joomla\Component\Users\Administrator\Helper\Mfa;

/** Local owner chooses one existing non-root account. Ticket consumption is durable before native authentication. */
final class NativeAdminAccess
{
    public function __construct(private DatabaseInterface $db,private string $secret,private ?string $authenticatedHash=null){}
    public function settings():array{$r=$this->db->setQuery("SELECT params FROM #__extensions WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor' AND enabled=1")->loadResult();return $r?json_decode($r,true,32,JSON_THROW_ON_ERROR):[];}
    private function lock(\Closure $f):mixed{$k=$this->db->quote('nwm-connector:'.substr(hash('sha256',$this->db->getPrefix().JPATH_ROOT),0,40));if(!(int)$this->db->setQuery('SELECT GET_LOCK('.$k.',0)')->loadResult())throw new \RuntimeException('access_busy');try{return $f();}finally{$this->db->setQuery('SELECT RELEASE_LOCK('.$k.')')->loadResult();}}
    public function target(array $p,bool $credential=true):array{
        $owner=new User((int)($p['access_owner']??0));if(($p['access_enabled']??false)!==true||$owner->guest||$owner->block||!$owner->authorise('core.admin')||($credential&&!preg_match('/^[a-f0-9]{64}$/D',$p['access_token_hash']??'')))throw new \RuntimeException('access_not_prepared');
        if($credential&&$this->authenticatedHash!==null&&($p['access_token_hash']??'')!==$this->authenticatedHash)throw new \RuntimeException('access_permission_revoked');
        if(!(int)$this->db->setQuery("SELECT enabled FROM #__extensions WHERE type='plugin' AND folder='authentication' AND element='nicodewebmonitor'")->loadResult())throw new \RuntimeException('access_not_prepared');
        $u=new User((int)($p['access_user']??0));if($u->guest||$u->block||$u->requireReset||$u->authorise('core.admin')||!$u->authorise('core.login.admin'))throw new \RuntimeException('access_account_unavailable');
        $params=Factory::getContainer()->get('config');if((bool)$params->get('shared_session',false))throw new \RuntimeException('access_not_prepared');
        $never=\Joomla\CMS\Component\ComponentHelper::getParams('com_users')->get('neverMFAUserGroups',[]);if(is_array($never)&&array_intersect($never,$u->getAuthorisedGroups()))throw new \RuntimeException('access_mfa_required');
        $methods=Mfa::getMfaMethods();$available=false;foreach(Mfa::getUserMfaRecords((int)$u->id) as $record)if($record->method!=='backupcodes'&&isset($methods[$record->method]))$available=true;if(!$available)throw new \RuntimeException('access_mfa_required');
        $groups=$u->getAuthorisedGroups();sort($groups);$rules=$this->db->setQuery("SELECT name,rules FROM #__assets WHERE parent_id=1 OR name='root.1' ORDER BY name",0,1001)->loadAssocList();if(count($rules)>1000)throw new \RuntimeException('access_not_prepared');
        $duration=(int)($p['access_seconds']??0);if($duration<120||$duration>900)throw new \RuntimeException('access_not_prepared');AdminAccess::hex($p['access_revision']??'');
        return ['user'=>$u,'fingerprint'=>AdminAccess::hash([(int)$u->id,$u->username,$u->password,$groups,$rules]),'duration'=>$duration,'revision'=>$p['access_revision']];
    }
    public function options():array{$p=$this->settings();$t=$this->target($p);return ['revision'=>$t['revision'],'account'=>AdminAccess::text($t['user']->username),'seconds'=>$t['duration'],'ticket_seconds'=>120,'mfa_required'=>true,'fingerprint'=>$t['fingerprint']];}
    private function row(string $op):array{AdminAccess::operation($op);return $this->db->setQuery('SELECT * FROM #__nwm_connector_access WHERE operation='.$this->db->quote($op))->loadAssoc()?:throw new \RuntimeException('access_ticket_unavailable');}
    private function public(array $r):array{return AdminAccess::receipt(['operation'=>$r['operation'],'state'=>$r['state'],'issued_at'=>(int)$r['issued_at'],'expires_at'=>(int)$r['expires_at'],'session_expires_at'=>(int)$r['session_expires_at'],'account'=>$r['account'],'mfa_required'=>true,'reason'=>$r['reason']],$r['operation']);}
    private function fresh(array $r,bool $session=false):array{
        $p=$this->settings();$t=$this->target($p);if(($p['access_token_hash']??'')!==$r['credential_hash']||$t['revision']!==$r['revision']||$t['fingerprint']!==$r['fingerprint']||(int)$t['user']->id!==(int)$r['target'])throw new \RuntimeException('access_permission_revoked');
        if(($session?(int)$r['session_expires_at']:(int)$r['expires_at'])<time())throw new \RuntimeException('access_ticket_unavailable');return $t;
    }
    public function issue(string $op,string $challenge,string $actor,string $revision,string $fingerprint,int $issued):array{
        AdminAccess::operation($op);AdminAccess::hex($challenge);AdminAccess::hex($actor);AdminAccess::hex($revision);AdminAccess::hex($fingerprint);$request=AdminAccess::hash([$op,$challenge,$actor,$revision,$fingerprint,$issued]);
        return $this->lock(function()use($op,$challenge,$actor,$revision,$fingerprint,$issued,$request){$old=$this->db->setQuery('SELECT * FROM #__nwm_connector_access WHERE operation='.$this->db->quote($op))->loadAssoc();if($old){if($old['request_hash']!==$request)throw new \RuntimeException('access_request_changed');return $this->public($old);}
            $p=$this->settings();$t=$this->target($p);if($revision!==$t['revision']||$fingerprint!==$t['fingerprint']||$issued<time()-60||$issued>time()+60)throw new \RuntimeException('access_scope_changed');
            if((int)$this->db->setQuery('SELECT COUNT(*) FROM #__nwm_connector_access WHERE issued_at>='.(time()-3600))->loadResult()>=200||(int)$this->db->setQuery("SELECT COUNT(*) FROM #__nwm_connector_access WHERE state IN ('issued','consuming','mfa_pending','active') AND GREATEST(expires_at,session_expires_at)>=".time())->loadResult()>=50)throw new \RuntimeException('access_busy');
            $row=(object)['operation'=>$op,'request_hash'=>$request,'challenge'=>$challenge,'actor'=>$actor,'revision'=>$revision,'fingerprint'=>$fingerprint,'credential_hash'=>$p['access_token_hash'],'target'=>(int)$t['user']->id,'account'=>AdminAccess::text($t['user']->username),'issued_at'=>time(),'expires_at'=>min(time()+120,$issued+120),'session_expires_at'=>0,'state'=>'issued','reason'=>'','session_hash'=>'','session_credential'=>'','updated_at'=>time()];$this->db->insertObject('#__nwm_connector_access',$row);
            $this->prune();$this->log('sso_requested',(int)$t['user']->id);return $this->public((array)$row);
        });
    }
    public function status(string $op):array{return $this->lock(function()use($op){$this->target($this->settings());$r=$this->row($op);if((in_array($r['state'],['issued','consuming'],true)&&(int)$r['expires_at']<time())||(in_array($r['state'],['mfa_pending','active'],true)&&(int)$r['session_expires_at']<time())){$this->set($op,['state'=>'expired','reason'=>'access_ticket_unavailable']);$this->destroy($r);$this->set($op,['session_credential'=>'']);$r=$this->row($op);}return $this->public($r);});}
    private function set(string $op,array $values):void{$values['updated_at']=time();$parts=[];foreach($values as $k=>$v)$parts[]=$this->db->quoteName($k).'='.$this->db->quote((string)$v);$this->db->setQuery('UPDATE #__nwm_connector_access SET '.implode(',',$parts).' WHERE operation='.$this->db->quote($op))->execute();}
    public function consume(string $op,#[\SensitiveParameter] string $verifier):array{
        AdminAccess::hex($verifier);return $this->lock(function()use($op,$verifier){$r=$this->row($op);if($r['state']!=='issued'||!hash_equals($r['challenge'],hash('sha256',$verifier)))throw new \RuntimeException('access_ticket_unavailable');$this->fresh($r);$this->set($op,['state'=>'consuming']);return $r;});
    }
    public function authentication(string $op,int $user):User{$r=$this->row($op);if($r['state']!=='consuming'||(int)$r['target']!==$user)throw new \RuntimeException('access_ticket_unavailable');return $this->fresh($r)['user'];}
    public function bind(string $op,int $user,string $session):array{
        if(!preg_match('/^[A-Za-z0-9,-]{16,256}$/D',$session))throw new \RuntimeException('access_login_failed');return $this->lock(function()use($op,$user,$session){$r=$this->row($op);if($r['state']!=='consuming'||(int)$r['target']!==$user)throw new \RuntimeException('access_ticket_unavailable');$t=$this->fresh($r);$expires=time()+$t['duration'];
            $config=Factory::getContainer()->get('config');$handler=(string)$config->get('session_handler','filesystem');$path=in_array($handler,['filesystem','none'],true)?(string)$config->get('session_filesystem_path',ini_get('session.save_path')):'';if($path==='')$path=sys_get_temp_dir();if(in_array($handler,['filesystem','none'],true))$path=$this->filesystemPath($path);$storage=['id'=>$session,'handler'=>$handler,'path'=>$path,'fingerprint'=>$this->storageFingerprint()];
            $this->set($op,['state'=>'mfa_pending','session_expires_at'=>$expires,'session_hash'=>hash('sha256',$session),'session_credential'=>(new CredentialVault($this->secret))->seal('admin-access:'.$op,json_encode($storage,JSON_THROW_ON_ERROR))]);$this->log('sso_redeemed',$user);return ['operation'=>$op,'expires'=>$expires,'user'=>$user];});
    }
    public function guard(array $marker,int $user,string $session,bool $mfa):void{
        $this->lock(function()use($marker,$user,$session,$mfa){$r=$this->row($marker['operation']??'');if(!in_array($r['state'],['mfa_pending','active'],true)||(int)$r['target']!==$user||!hash_equals($r['session_hash'],hash('sha256',$session)))throw new \RuntimeException('access_permission_revoked');$this->fresh($r,true);if($mfa&&$r['state']==='mfa_pending')$this->set($r['operation'],['state'=>'active']);});
    }
    private function destroy(array $r):void{
        if($r['session_credential']==='')return;$storage=json_decode((new CredentialVault($this->secret))->open('admin-access:'.$r['operation'],$r['session_credential']),true,8,JSON_THROW_ON_ERROR);$id=$storage['id']??'';if(!is_string($id)||!preg_match('/^[A-Za-z0-9,-]{16,256}$/D',$id)||!is_string($storage['handler']??null)||!is_string($storage['path']??null)||strlen($storage['path'])>4096)throw new \RuntimeException('access_session_revoke_failed');
        $config=Factory::getContainer()->get('config');$originalHandler=$config->get('session_handler','filesystem');$originalPath=$config->get('session_filesystem_path',null);
        try{
            if(in_array($storage['handler'],['filesystem','none'],true)){
                // PHP's native SessionHandler cannot destroy another pool's file from an inactive CLI session.
                // Resolve only the recorded, AEAD protected save path and the exact native sess_<id> name.
                $parts=explode(';',$this->filesystemPath($storage['path']));$base=array_pop($parts);$depth=$parts?(int)$parts[0]:0;$file=$base;for($i=0;$i<$depth;$i++)$file.=DIRECTORY_SEPARATOR.$id[$i];$file.=DIRECTORY_SEPARATOR.'sess_'.$id;
                if(is_link($file)||(file_exists($file)&&(!is_file($file)||!unlink($file))))throw new \RuntimeException('access_session_revoke_failed');$this->db->setQuery('DELETE FROM #__session WHERE session_id='.$this->db->quote($id))->execute();return;
            }
            elseif($storage['handler']==='database')$config->set('session_handler','database');
            elseif(($storage['fingerprint']??'')!==$this->storageFingerprint())throw new \RuntimeException('access_session_revoke_failed');
            $handler=Factory::getContainer()->get(\Joomla\CMS\Session\SessionFactory::class)->createSessionHandler(['name'=>'nicode-access-revocation','expire'=>900,'force_ssl'=>true]);if(!(new \Joomla\CMS\Session\SessionManager($handler))->destroySession($id))throw new \RuntimeException('access_session_revoke_failed');$this->db->setQuery('DELETE FROM #__session WHERE session_id='.$this->db->quote($id))->execute();
        }finally{$config->set('session_handler',$originalHandler);if($originalPath===null)$config->remove('session_filesystem_path');else $config->set('session_filesystem_path',$originalPath);}
    }
    private function filesystemPath(string $path):string{
        $parts=explode(';',$path);if(count($parts)>3)throw new \RuntimeException('access_session_revoke_failed');$base=array_pop($parts);$depth=$parts?$parts[0]:'0';if(!ctype_digit($depth)||(int)$depth>6||($parts&&count($parts)>1&&!preg_match('/^[0-7]{3,4}$/D',$parts[1])))throw new \RuntimeException('access_session_revoke_failed');$real=realpath($base);if(!$real||!is_dir($real))throw new \RuntimeException('access_session_revoke_failed');return ($parts?implode(';',$parts).';':'').$real;
    }
    private function storageFingerprint():string{$p=array_filter(Factory::getContainer()->get('config')->toArray(),static fn($key)=>str_starts_with($key,'session_'),ARRAY_FILTER_USE_KEY);ksort($p);return AdminAccess::hash($p);}
    public function cancel(string $op):array{return $this->lock(function()use($op){$this->target($this->settings());try{$r=$this->row($op);}catch(\Throwable){$now=time();$r=(object)['operation'=>AdminAccess::operation($op),'request_hash'=>'','challenge'=>'','actor'=>'','revision'=>'','fingerprint'=>'','credential_hash'=>'','target'=>0,'account'=>'','issued_at'=>$now,'expires_at'=>$now,'session_expires_at'=>0,'state'=>'cancelled','reason'=>'','session_hash'=>'','session_credential'=>'','updated_at'=>$now];$this->db->insertObject('#__nwm_connector_access',$r);return $this->public((array)$r);}
            $this->set($op,['state'=>in_array($r['state'],['mfa_pending','active'],true)?'revoked':'cancelled','reason'=>'access_permission_revoked']);$this->destroy($r);$this->set($op,['session_credential'=>'']);$this->log('sso_revoked',(int)$r['target']);return $this->public($this->row($op));});}
    public function revokeAll(int $target=0):void{$this->lock(function()use($target){$where=$target>0?' AND target='.$target:'';$active=$this->db->setQuery("SELECT target FROM #__nwm_connector_access WHERE state IN ('issued','consuming','mfa_pending','active')".$where,0,50)->loadColumn();$this->db->setQuery("UPDATE #__nwm_connector_access SET state='revoked',reason='access_permission_revoked',updated_at=".time()." WHERE state IN ('issued','consuming','mfa_pending','active')".$where)->execute();foreach($active as $id)$this->log('sso_revoked',(int)$id);foreach($this->db->setQuery("SELECT * FROM #__nwm_connector_access WHERE session_credential<>''".$where,0,100)->loadAssocList() as $r){$this->destroy($r);$this->set($r['operation'],['session_credential'=>'']);}if((int)$this->db->setQuery("SELECT COUNT(*) FROM #__nwm_connector_access WHERE session_credential<>''".$where)->loadResult())throw new \RuntimeException('access_session_revoke_failed');});}
    public function fail(string $op):void{$this->set($op,['state'=>'failed','reason'=>'access_login_failed']);}
    public function sweep():void{$this->lock(function(){foreach($this->db->setQuery("SELECT * FROM #__nwm_connector_access WHERE (state='issued' AND expires_at<".time().") OR (state IN ('mfa_pending','active','consuming') AND GREATEST(expires_at,session_expires_at)<".time().')',0,50)->loadAssocList() as $r){$this->set($r['operation'],['state'=>'expired','reason'=>'access_ticket_unavailable']);$this->destroy($r);$this->set($r['operation'],['session_credential'=>'']);$this->log('sso_expired',(int)$r['target']);}$this->prune();});}
    private function prune():void{$this->db->setQuery("DELETE FROM #__nwm_connector_access WHERE state IN ('cancelled','expired','revoked','failed','existing_session') AND session_credential='' AND updated_at<".(time()-2592000))->execute();}
    private function log(string $event,int $user):void{try{(new NativeAdminActivity($this->db,$this->secret))->record($event,$user);}catch(\Throwable){}}
    public function handle(string $action,array $fields):array{return match($action){'access_options'=>$this->options(),'access_issue'=>$this->issue($fields['operation'],$fields['challenge'],$fields['actor'],$fields['revision'],$fields['fingerprint'],filter_var($fields['issued_at'],FILTER_VALIDATE_INT)?:0),'access_status'=>$this->status($fields['operation']),'access_cancel'=>$this->cancel($fields['operation']),default=>throw new \InvalidArgumentException()};}
}
