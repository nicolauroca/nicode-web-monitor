<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;

/** Independent, expiring delegated credentials. Only hashes persist; never load the API user into the browser session. */
final class ApiKeys
{
    public function __construct(private DatabaseInterface $db){}
    public function locked(\Closure $f):mixed
    {
        $k=$this->db->quote('nwm-api:'.substr(hash('sha256',$this->db->getPrefix().JPATH_ROOT),0,40));
        if(!(int)$this->db->setQuery('SELECT GET_LOCK('.$k.',0)')->loadResult())throw new \RuntimeException('api_busy',409);
        try{return $f();}finally{$this->db->setQuery('SELECT RELEASE_LOCK('.$k.')')->loadResult();}
    }
    private function admin(User $u):void{$u=new User((int)$u->id);if($u->guest||$u->block||$u->requireReset||!$u->authorise('core.admin')||!$u->authorise('core.manage','com_nicodewebmonitor'))throw new \RuntimeException('api_forbidden',403);}
    public function create(User $admin,int $owner,string $label,array $sites,array $scopes,int $expires,bool $confirmed,?string $requestId=null):array
    {
        $this->admin($admin);if(!$confirmed)throw new \RuntimeException('api_confirmation_required',400);
        $sites=ManagementApi::ids($sites);$scopes=ManagementApi::scopes($scopes);$label=trim($label);
        if($label===''||!mb_check_encoding($label,'UTF-8')||mb_strlen($label)>80||preg_match('/[\x00-\x1f\x7f]/',$label)||$expires<time()+300||$expires>time()+7776000)throw new \InvalidArgumentException('api_invalid_request');
        $u=new User($owner);self::owner($u);foreach($sites as $site){if(!$this->db->setQuery('SELECT id FROM #__nwm_sites WHERE id='.$site)->loadResult())throw new \RuntimeException('api_not_found',404);foreach($scopes as $s)SiteAccess::permit($u,$site,ManagementApi::SCOPES[$s]);}
        if($requestId!==null)ManagementApi::id($requestId);$id=$requestId===null?bin2hex(random_bytes(16)):substr(hash('sha256','api-create:'.$admin->id.':'.$requestId),0,32);
        return $this->locked(function()use($owner,$label,$sites,$scopes,$expires,$admin,$id){
            $old=$this->db->setQuery('SELECT actor,label,sites,scopes,expires_at FROM #__nwm_api_keys WHERE id='.$this->db->quote($id))->loadAssoc();
            if($old){if((int)$old['actor']!==$owner||$old['label']!==$label||$old['sites']!==json_encode($sites,JSON_THROW_ON_ERROR)||$old['scopes']!==json_encode($scopes,JSON_THROW_ON_ERROR)||(int)$old['expires_at']!==$expires)throw new \RuntimeException('api_request_changed',409);return ['id'=>$id,'token'=>null];}

            if((int)$this->db->setQuery('SELECT COUNT(*) FROM #__nwm_api_keys WHERE revoked_at=0 AND expires_at>='.time())->loadResult()>=50)throw new \RuntimeException('api_busy',409);
            $secret=bin2hex(random_bytes(32));$row=(object)['id'=>$id,'actor'=>$owner,'label'=>$label,'token_hash'=>hash('sha256',$secret),'sites'=>json_encode($sites,JSON_THROW_ON_ERROR),'scopes'=>json_encode($scopes,JSON_THROW_ON_ERROR),'created_at'=>time(),'expires_at'=>$expires,'revoked_at'=>0,'last_at'=>0];$this->db->transactionStart(true);try{$this->db->insertObject('#__nwm_api_keys',$row);$this->audit($id,'key_created',200,(int)$admin->id);$this->db->transactionCommit(true);}catch(\Throwable $e){$this->db->transactionRollback(true);throw $e;}
            return ['id'=>$id,'token'=>'nwm_'.$id.'.'.$secret];
        });
    }
    public static function owner(User $u):void{if($u->guest||$u->block||$u->requireReset||!$u->authorise('core.manage','com_nicodewebmonitor')||!$u->authorise('nwm.api','com_nicodewebmonitor'))throw new \RuntimeException('api_forbidden',403);}
    public function grant(string $id):array
    {
        ManagementApi::id($id);$r=$this->db->setQuery('SELECT * FROM #__nwm_api_keys WHERE id='.$this->db->quote($id))->loadAssoc();
        if(!$r||(int)$r['revoked_at']!==0||(int)$r['expires_at']<time())throw new \RuntimeException('api_unauthorized',401);
        $r['sites']=ManagementApi::ids(json_decode($r['sites'],true,16,JSON_THROW_ON_ERROR));$r['scopes']=ManagementApi::scopes(json_decode($r['scopes'],true,16,JSON_THROW_ON_ERROR));$r['user']=new User((int)$r['actor']);self::owner($r['user']);return $r;
    }
    public function authenticate(#[\SensitiveParameter] string $header):array
    {
        if(!preg_match('/^Bearer nwm_([a-f0-9]{32})\.([a-f0-9]{64})$/D',$header,$m))throw new \RuntimeException('api_unauthorized',401);
        $stored=$this->db->setQuery('SELECT token_hash FROM #__nwm_api_keys WHERE id='.$this->db->quote($m[1]))->loadResult();if(!hash_equals((string)($stored?:str_repeat('0',64)),hash('sha256',$m[2])))throw new \RuntimeException('api_unauthorized',401);
        try{$r=$this->grant($m[1]);}catch(\Throwable $e){if((int)$e->getCode()===403)$this->audit($m[1],'authentication_denied',403);throw $e;}unset($r['token_hash']);return $r;
    }
    public function permit(array $key,int $site,string $scope):void
    {
        $fresh=$this->grant($key['id']);if(!in_array($scope,$fresh['scopes'],true)||!in_array($site,$fresh['sites'],true))throw new \RuntimeException('api_not_found',404);SiteAccess::permit($fresh['user'],$site,ManagementApi::SCOPES[$scope]);
        if(!$this->db->setQuery('SELECT id FROM #__nwm_sites WHERE id='.$site)->loadResult())throw new \RuntimeException('api_not_found',404);
    }
    public function revoke(User $admin,string $id,bool $confirmed):void
    {
        $this->admin($admin);ManagementApi::id($id);if(!$confirmed)throw new \RuntimeException('api_confirmation_required',400);
        $this->locked(function()use($id,$admin){$this->db->setQuery('UPDATE #__nwm_api_keys SET revoked_at='.time()." WHERE revoked_at=0 AND id=".$this->db->quote($id))->execute();$this->db->setQuery("UPDATE #__nwm_jobs j JOIN #__nwm_api_jobs a ON a.job=j.id SET j.state='revoked',j.updated_at=".time()." WHERE a.key_id=".$this->db->quote($id)." AND j.state IN ('pending','paused')")->execute();$this->audit($id,'key_revoked',200,(int)$admin->id);});
    }
    public function listing(User $admin,int $page=1):array
    {
        $this->admin($admin);$total=(int)$this->db->setQuery('SELECT COUNT(*) FROM #__nwm_api_keys')->loadResult();$pages=max(1,(int)ceil($total/20));$page=max(1,min($page,$pages));return ['items'=>$this->db->setQuery('SELECT k.id,k.actor,k.label,k.created_at,k.expires_at,k.revoked_at,k.last_at,u.username FROM #__nwm_api_keys k LEFT JOIN #__users u ON u.id=k.actor ORDER BY k.created_at DESC,k.id',($page-1)*20,20)->loadAssocList(),'page'=>$page,'pages'=>$pages,'total'=>$total];
    }
    public function audit(string $id,string $action,int $status,int $actor=0):void
    {
        if(!preg_match('/^[a-z_]{1,40}$/D',$action))$action='request';$row=(object)['key_id'=>$id,'action'=>$action,'status'=>$status,'actor'=>$actor,'created_at'=>time()];$this->db->insertObject('#__nwm_api_audit',$row);
        $cut=(int)$this->db->setQuery('SELECT id FROM #__nwm_api_audit ORDER BY id DESC',9999,1)->loadResult();$this->db->setQuery('DELETE FROM #__nwm_api_audit WHERE created_at<'.(time()-2592000).($cut?' OR id<'.$cut:''))->execute();
    }
    public function history(User $admin,string $id):array{$this->admin($admin);ManagementApi::id($id);return $this->db->setQuery('SELECT action,status,actor,created_at FROM #__nwm_api_audit WHERE key_id='.$this->db->quote($id).' ORDER BY id DESC',0,50)->loadAssocList();}
    public function state(array $row):string
    {
        if((int)$row['revoked_at'])return 'revoked';if((int)$row['expires_at']<time())return 'expired';
        try{$this->grant($row['id']);return 'active';}catch(\Throwable $e){return (int)$e->getCode()===403?'account_unavailable':'unavailable';}
    }
    /** Retain unresolved work and its delegation; resolved request identities have a documented 30-day lifetime. */
    public function prune():void
    {
        $this->locked(function(){
            $cut=time()-2592000;
            $ids=$this->db->setQuery("SELECT c.id FROM #__nwm_api_commands c WHERE c.issued_at<".$cut." AND NOT EXISTS (SELECT 1 FROM #__nwm_api_jobs a JOIN #__nwm_jobs j ON j.id=a.job WHERE a.command_id=c.id AND j.state NOT IN ('complete','cancelled','revoked','failed')) ORDER BY c.issued_at LIMIT 100")->loadColumn();
            if($ids){$list=implode(',',array_map([$this->db,'quote'],$ids));$this->db->transactionStart(true);try{$this->db->setQuery('DELETE FROM #__nwm_api_jobs WHERE command_id IN ('.$list.')')->execute();$this->db->setQuery('DELETE FROM #__nwm_api_commands WHERE id IN ('.$list.')')->execute();$this->db->transactionCommit(true);}catch(\Throwable $e){$this->db->transactionRollback(true);throw $e;}}
            $this->db->setQuery('DELETE FROM #__nwm_api_audit WHERE created_at<'.$cut)->execute();
            $this->db->setQuery('DELETE k FROM #__nwm_api_keys k WHERE (k.expires_at<'.$cut.' OR (k.revoked_at>0 AND k.revoked_at<'.$cut.')) AND NOT EXISTS (SELECT 1 FROM #__nwm_api_commands c WHERE c.key_id=k.id) AND NOT EXISTS (SELECT 1 FROM #__nwm_api_jobs a WHERE a.key_id=k.id)')->execute();
        });
    }
    public static function queued(DatabaseInterface $db,array $job):bool
    {
        $m=$db->setQuery('SELECT key_id,scope FROM #__nwm_api_jobs WHERE job='.(int)$job['id'])->loadAssoc();if(!$m)return true;
        try{$service=new self($db);$k=$service->grant($m['key_id']);if((int)$k['actor']!==(int)$job['actor'])return false;$service->permit($k,(int)$job['site'],$m['scope']);return true;}catch(\Throwable){return false;}
    }
}
