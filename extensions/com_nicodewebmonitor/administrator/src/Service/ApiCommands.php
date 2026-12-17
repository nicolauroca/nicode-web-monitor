<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\Database\DatabaseInterface;

/** Local plans and atomic queue admission. HTTP never installs or repeats an uncertain effect. */
final class ApiCommands
{
    public function __construct(private DatabaseInterface $db,private CredentialVault $vault,private ApiKeys $keys){}
    private function preflight(array $key,array $plan):void
    {
        foreach($plan['sites'] as $site){$this->keys->permit($key,$site,$plan['scope']);
            if($plan['kind']!=='inventory')(new GuidedMaintenance($this->db,$this->vault,$key['user']))->ready($site,match($plan['kind']){'cache'=>'actions','backup'=>'backups','update'=>'updates','lifecycle'=>'lifecycle'});
        }
        if($plan['kind']==='update'){
            $op=$this->db->setQuery('SELECT site,receipt FROM #__nwm_update_operations WHERE operation='.$this->db->quote($plan['payload']['operation']))->loadAssoc();if(!$op||(int)$op['site']!==$plan['sites'][0])throw new \RuntimeException('api_not_found',404);
            (new ProtectedUpdate($this->db,$this->vault,$key['user'],'update'))->preflight($plan['payload']['operation'],$plan['payload']['review_hash']);
            $receipt=json_decode($op['receipt'],true,32,JSON_THROW_ON_ERROR);if($plan['scheduled_at']>=(int)($receipt['review']['expires_at']??0))throw new \RuntimeException('api_plan_expired',409);
        }
        if($plan['kind']==='lifecycle'){
            $s=new LifecycleCoordinator($this->db,$this->vault,$key['user']);if((int)$s->view($plan['payload']['operation'])['operation']['site']!==$plan['sites'][0])throw new \RuntimeException('api_not_found',404);$s->preflight($plan['payload']['operation'],$plan['payload']['review_hash']);if($plan['scheduled_at']>=(int)$s->view($plan['payload']['operation'])['operation']['receipt']['until'])throw new \RuntimeException('api_plan_expired',409);
        }
    }
    public function create(array $key,string $nonce,array $value,string $intent=''):array
    {
        if(!preg_match('/^[A-Za-z0-9_-]{16,80}$/D',$nonce))throw new \InvalidArgumentException('api_invalid_request');if($intent!==''&&!preg_match('/^[a-f0-9]{64}$/D',$intent))throw new \InvalidArgumentException('api_invalid_request');$plan=ManagementApi::command($value);$plan['intent_hash']=$intent;$request=ManagementApi::fingerprint($plan);
        return $this->keys->locked(function()use($key,$nonce,$plan,$request){
            $old=$this->db->setQuery('SELECT id,request_hash FROM #__nwm_api_commands WHERE key_id='.$this->db->quote($key['id']).' AND request_key='.$this->db->quote($nonce))->loadAssoc();
            if($old){if(!hash_equals($old['request_hash'],$request))throw new \RuntimeException('api_request_changed',409);return $this->view($key,$old['id']);}
            if($plan['scheduled_at']<time()-60||$plan['scheduled_at']>time()+604800)throw new \InvalidArgumentException('api_invalid_request');
            $this->preflight($key,$plan);$fresh=$this->keys->grant($key['id']);if($plan['scheduled_at']>(int)$fresh['expires_at'])throw new \RuntimeException('api_plan_expired',409);
            if((int)$this->db->setQuery('SELECT COUNT(*) FROM #__nwm_api_commands WHERE key_id='.$this->db->quote($key['id']).' AND issued_at>='.(time()-3600))->loadResult()>=100)throw new \RuntimeException('api_busy',409);
            $id=bin2hex(random_bytes(16));$until=min(time()+600,(int)$fresh['expires_at']);$review=ManagementApi::fingerprint(['id'=>$id,'key'=>$key['id'],'plan'=>$plan,'until'=>$until]);
            $row=(object)['id'=>$id,'key_id'=>$key['id'],'actor'=>(int)$key['actor'],'request_key'=>$nonce,'request_hash'=>$request,'plan'=>json_encode($plan,JSON_THROW_ON_ERROR),'review_hash'=>$review,'issued_at'=>time(),'expires_at'=>$until,'state'=>'prepared','jobs'=>'[]','updated_at'=>time()];$this->db->insertObject('#__nwm_api_commands',$row);return $this->view($key,$id);
        });
    }
    private function row(array $key,string $id):array
    {
        ManagementApi::id($id);$this->keys->grant($key['id']);$r=$this->db->setQuery('SELECT * FROM #__nwm_api_commands WHERE id='.$this->db->quote($id).' AND key_id='.$this->db->quote($key['id']))->loadAssoc();if(!$r)throw new \RuntimeException('api_not_found',404);
        $r['plan']=json_decode($r['plan'],true,16,JSON_THROW_ON_ERROR);$r['jobs']=json_decode($r['jobs'],true,16,JSON_THROW_ON_ERROR);foreach($r['plan']['sites'] as $site)$this->keys->permit($key,$site,$r['plan']['scope']);return $r;
    }
    public function lookup(array $key,string $nonce):array{if(!preg_match('/^[A-Za-z0-9_-]{16,80}$/D',$nonce))throw new \InvalidArgumentException('api_invalid_request');$this->keys->grant($key['id']);$id=$this->db->setQuery('SELECT id FROM #__nwm_api_commands WHERE key_id='.$this->db->quote($key['id']).' AND request_key='.$this->db->quote($nonce))->loadResult();if(!$id)throw new \RuntimeException('api_not_found',404);return $this->view($key,$id);}
    public function view(array $key,string $id):array
    {
        $r=$this->row($key,$id);$jobs=$r['jobs']?$this->db->setQuery('SELECT id,site,kind,state,scheduled_at,updated_at FROM #__nwm_jobs WHERE id IN ('.implode(',',array_map('intval',$r['jobs'])).') ORDER BY id')->loadAssocList():[];
        foreach($jobs as &$job)foreach(['id','site','scheduled_at','updated_at'] as $field)$job[$field]=(int)$job[$field];unset($job);
        $state=$r['state'];if($state==='prepared'&&(int)$r['expires_at']<time())$state='expired';
        if($jobs&&count($jobs)===count($r['jobs'])){if(!array_filter($jobs,fn($j)=>$j['state']!=='complete'))$state='complete';elseif(!array_filter($jobs,fn($j)=>$j['state']!=='cancelled'))$state='cancelled';}
        return ['id'=>$id,'state'=>$state,'plan'=>$r['plan'],'review_hash'=>$r['review_hash'],'expires_at'=>(int)$r['expires_at'],'issued_at'=>(int)$r['issued_at'],'jobs'=>$jobs];
    }
    public function confirm(array $key,string $id,array $value):array
    {
        ManagementApi::fields($value,['confirmed','review_hash']);if($value['confirmed']!==true||!is_string($value['review_hash']))throw new \RuntimeException('api_confirmation_required',400);
        return $this->keys->locked(function()use($key,$id,$value){$r=$this->row($key,$id);if(!hash_equals($r['review_hash'],$value['review_hash']))throw new \RuntimeException('api_request_changed',409);
            if($r['state']!=='prepared')return $this->view($key,$id);if((int)$r['expires_at']<time())throw new \RuntimeException('api_plan_expired',409);$this->preflight($key,$r['plan']);
            $active=" FROM #__nwm_api_jobs a JOIN #__nwm_jobs j ON j.id=a.job WHERE j.state NOT IN ('complete','cancelled','revoked','failed')";
            $mine=(int)$this->db->setQuery('SELECT COUNT(*)'.$active.' AND a.key_id='.$this->db->quote($key['id']))->loadResult();$all=(int)$this->db->setQuery('SELECT COUNT(*)'.$active)->loadResult();$adding=count($r['plan']['sites']);if($mine+$adding>40||$all+$adding>200)throw new \RuntimeException('api_busy',409);
            $this->db->transactionStart(true);try{
                $p=$r['plan'];$jobs=(new Jobs($this->db,$this->vault,$key['user']))->enqueue($p['sites'],$p['kind'],$p['payload'],max(time(),$p['scheduled_at']),true);
                foreach($jobs as $i=>$job){$link=(object)['job'=>$job,'key_id'=>$key['id'],'command_id'=>$id,'scope'=>$p['scope']];$this->db->insertObject('#__nwm_api_jobs',$link);}
                $this->db->setQuery("UPDATE #__nwm_api_commands SET state='queued',jobs=".$this->db->quote(json_encode($jobs,JSON_THROW_ON_ERROR)).',updated_at='.time().' WHERE id='.$this->db->quote($id))->execute();$this->db->transactionCommit(true);
            }catch(\Throwable $e){$this->db->transactionRollback(true);throw $e;}
            return $this->view($key,$id);
        });
    }
    public function cancel(array $key,string $id,array $value):array
    {
        ManagementApi::fields($value,['confirmed']);if($value['confirmed']!==true)throw new \RuntimeException('api_confirmation_required',400);
        return $this->keys->locked(function()use($key,$id){$r=$this->row($key,$id);
            $this->db->setQuery("UPDATE #__nwm_jobs j JOIN #__nwm_api_jobs a ON a.job=j.id SET j.state='cancelled',j.updated_at=".time().' WHERE a.key_id='.$this->db->quote($key['id']).' AND a.command_id='.$this->db->quote($id)." AND j.state IN ('pending','paused')")->execute();
            if(!in_array($r['state'],['cancelled'],true))$this->db->setQuery('UPDATE #__nwm_api_commands SET state='.$this->db->quote($r['state']==='prepared'?'cancelled':'cancel_requested').',updated_at='.time().' WHERE id='.$this->db->quote($id))->execute();return $this->view($key,$id);
        });
    }
}
