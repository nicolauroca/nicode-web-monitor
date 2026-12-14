<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;

/** Fixed selection, exact reviews, shared protections and existing durable Jobs. */
final class LifecycleCoordinator
{
    public function __construct(private DatabaseInterface $db,private CredentialVault $vault,private User $user,private ?\Closure $request=null,private ?MaintenanceProtection $guard=null){}
    private function protection():MaintenanceProtection{return $this->guard??new MaintenanceProtection($this->db,$this->vault,$this->user,kind:'lifecycle');}
    private function permit(int $site):array{SiteAccess::permit($this->user,$site,'nwm.lifecycle');$r=$this->db->setQuery('SELECT * FROM #__nwm_sites WHERE id='.$site)->loadAssoc();if(!$r)throw new \RuntimeException('Site missing');return $r;}
    private function call(int $site,string $action,array $fields=[],bool $write=false):array{
        $row=$this->permit($site);
        if($this->request)return ($this->request)($site,$action,$fields,$write);
        // Local root can read an existing receipt after remote credentials were revoked.
        if($action==='lifecycle_status'&&$row['connection_type']==='local'&&$this->user->authorise('core.admin')){
            $p=json_decode((string)$this->db->setQuery("SELECT params FROM #__extensions WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor'")->loadResult(),true);
            if(($p['site_id']??'')!==$row['site_id'])throw new \RuntimeException('Site changed');return (new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeLifecycle($this->db,$p))->status($fields['operation']);
        }
        return (new GuidedMaintenance($this->db,$this->vault,$this->user,new ControlClient(timeoutMs:15000)))->call($site,'lifecycle',$action,$fields,$write,$write);
    }
    private function locked(\Closure $f):mixed{
        if(!DurableDispatch::ready($this->db))throw new \RuntimeException('Autocommit required');$key=$this->db->quote('nwm-lifecycle:'.substr(hash('sha256',$this->db->getPrefix().JPATH_ROOT),0,40));if(!(int)$this->db->setQuery('SELECT GET_LOCK('.$key.',0)')->loadResult())throw new \RuntimeException('Lifecycle busy');try{return $f();}finally{$this->db->setQuery('SELECT RELEASE_LOCK('.$key.')')->loadResult();}
    }
    public function refresh(int $site):void{
        $this->permit($site);$this->db->setQuery('DELETE FROM #__nwm_lifecycle_catalog WHERE site='.$site)->execute();$reply=$this->call($site,'lifecycle_catalog');$items=$reply['items']??null;
        if(!preg_match('/^[a-f0-9]{32}$/D',$reply['revision']??'')||!is_array($items)||!array_is_list($items)||count($items)>100)throw new \RuntimeException('Invalid lifecycle catalog');
        foreach($items as $item)if(!is_int($item['id']??null)||$item['id']<1||!is_string($item['name']??null)||mb_strlen($item['name'])>160||!is_array($item['actions']??null)||array_diff($item['actions'],['enable','disable','uninstall']))throw new \RuntimeException('Invalid lifecycle catalog');
        $record=(object)['site'=>$site,'data'=>json_encode($reply,JSON_THROW_ON_ERROR),'updated_at'=>time()];if($this->db->setQuery('SELECT site FROM #__nwm_lifecycle_catalog WHERE site='.$site)->loadResult())$this->db->updateObject('#__nwm_lifecycle_catalog',$record,'site');else $this->db->insertObject('#__nwm_lifecycle_catalog',$record);
    }
    public function catalog(int $site):array{
        $this->permit($site);$r=$this->db->setQuery('SELECT * FROM #__nwm_lifecycle_catalog WHERE site='.$site)->loadAssoc();return $r?['at'=>(int)$r['updated_at'],'items'=>json_decode($r['data'],true,16,JSON_THROW_ON_ERROR)['items']]:['at'=>0,'items'=>[]];
    }
    public function create(array $selection,string $intent,bool $confirmed):string{
        return $this->locked(function()use($selection,$intent,$confirmed){
            if(!$confirmed||!array_is_list($selection)||!$selection||count($selection)>20||!in_array($intent,['enable','disable','uninstall'],true))throw new \InvalidArgumentException('Choose lifecycle targets');$seen=[];$rows=[];$batch=bin2hex(random_bytes(16));
            foreach($selection as $key){if(!is_string($key)||!preg_match('/^([1-9][0-9]*):([1-9][0-9]*)$/D',$key,$m))throw new \InvalidArgumentException('Invalid selection');$site=(int)$m[1];$id=(int)$m[2];if(isset($seen[$site]))throw new \RuntimeException('One lifecycle target per site');$seen[$site]=true;$siteRow=$this->permit($site);$catalog=$this->catalog($site);$item=array_values(array_filter($catalog['items'],static fn($r)=>$r['id']===$id))[0]??null;
                if(!$item||$catalog['at']<time()-900||!in_array($intent,$item['actions'],true))throw new \RuntimeException('Refresh lifecycle catalog');
                if($this->db->setQuery("SELECT operation FROM #__nwm_lifecycle_operations WHERE site=".$site." AND status NOT IN ('complete','cancelled')",0,1)->loadResult())throw new \RuntimeException('Resolve lifecycle operation first');
                $rows[]=(object)['operation'=>'lifecycle-'.bin2hex(random_bytes(16)),'batch'=>$batch,'site'=>$site,'site_identity'=>$siteRow['site_id'],'actor'=>(int)$this->user->id,'extension_id'=>$id,'intent'=>$intent,'status'=>'reserved','receipt'=>'{}','updated_at'=>time()];
            }
            $this->db->transactionStart(true);try{foreach($rows as $row)$this->db->insertObject('#__nwm_lifecycle_operations',$row);$this->db->transactionCommit(true);}catch(\Throwable $e){$this->db->transactionRollback(true);throw $e;}return $batch;
        });
    }
    public function matching(string $q,string $intent):array{
        if(!in_array($intent,['enable','disable','uninstall'],true)||mb_strlen($q)>256)throw new \InvalidArgumentException('Invalid lifecycle search');$out=[];
        $rows=$this->db->setQuery('SELECT c.*,s.label FROM #__nwm_lifecycle_catalog c JOIN #__nwm_sites s ON s.id=c.site ORDER BY s.label,c.site',0,1000)->loadAssocList();
        foreach($rows as $r){if(!SiteAccess::allows($this->user,(int)$r['site'],'nwm.lifecycle')||(int)$r['updated_at']<time()-900)continue;
            foreach(json_decode($r['data'],true,16,JSON_THROW_ON_ERROR)['items'] as $item)if(in_array($intent,$item['actions'],true)&&($q===''||mb_stripos($item['name'].' '.$item['element'].' '.$r['label'],$q)!==false))$out[]=$item+['site'=>(int)$r['site'],'label'=>$r['label'],'key'=>$r['site'].':'.$item['id']];
        }return $out;
    }
    public function createAll(string $q,string $intent,bool $confirmed):string{return $this->create(array_column($this->matching($q,$intent),'key'),$intent,$confirmed);}
    public function rows(?string $batch=null):array{
        if($batch!==null&&!preg_match('/^[a-f0-9]{32}$/D',$batch))throw new \InvalidArgumentException('Invalid batch');
        $rows=$this->db->setQuery('SELECT l.*,s.label FROM #__nwm_lifecycle_operations l JOIN #__nwm_sites s ON s.id=l.site'.($batch!==null?' WHERE batch='.$this->db->quote($batch):'').' ORDER BY updated_at DESC,operation',0,200)->loadAssocList();$out=[];
        foreach($rows as $r)if(SiteAccess::allows($this->user,(int)$r['site'],'nwm.lifecycle')&&((int)$r['actor']===(int)$this->user->id||$this->user->authorise('core.admin','com_nicodewebmonitor'))){$r['receipt']=json_decode($r['receipt'],true,32,JSON_THROW_ON_ERROR);$out[]=$r;}if($batch!==null&&count($rows)!==count($out))throw new \RuntimeException('Access denied',403);return $out;
    }
    private function row(string $op):array{
        if(!preg_match('/^lifecycle-[a-f0-9]{32}$/D',$op))throw new \InvalidArgumentException('Invalid lifecycle operation');$r=$this->db->setQuery('SELECT * FROM #__nwm_lifecycle_operations WHERE operation='.$this->db->quote($op))->loadAssoc();if(!$r)throw new \RuntimeException('Operation missing');$site=$this->permit((int)$r['site']);if($site['site_id']!==$r['site_identity'])throw new \RuntimeException('Site changed');if((int)$r['actor']!==(int)$this->user->id&&!$this->user->authorise('core.admin','com_nicodewebmonitor'))throw new \RuntimeException('Access denied',403);$r['receipt']=json_decode($r['receipt'],true,32,JSON_THROW_ON_ERROR);return $r;
    }
    private function save(string $op,string $state,?array $reply=null):void{
        $sql='UPDATE #__nwm_lifecycle_operations SET status='.$this->db->quote($state).',updated_at='.time();if($reply!==null)$sql.=',receipt='.$this->db->quote(json_encode($reply,JSON_THROW_ON_ERROR));$this->db->setQuery($sql.' WHERE operation='.$this->db->quote($op)." AND status NOT IN ('complete','cancelled')")->execute();
    }
    private function validate(array $r,array $reply):array{
        if(!$r['receipt']&&$reply===['operation'=>$r['operation'],'status'=>'cancelled','plan'=>null,'review_hash'=>'','until'=>0])return $reply;
        if(array_keys($reply)!==['operation','status','plan','review_hash','until']||$reply['operation']!==$r['operation']||!in_array($reply['status'],['prepared','queued','verifying','uncertain','complete','cancelled'],true)||!preg_match('/^[a-f0-9]{64}$/D',$reply['review_hash']??'')||!is_int($reply['until']??null))throw new \RuntimeException('Invalid lifecycle receipt');
        $p=$reply['plan'];if(!is_array($p)||array_keys($p)!==['intent','targets','baseline','references','manifests','environment']||$p['intent']!==$r['intent']||!is_array($p['targets'])||!array_is_list($p['targets'])||!$p['targets']||count($p['targets'])>50||($p['targets'][0]['identity']['id']??null)!==(int)$r['extension_id'])throw new \RuntimeException('Lifecycle plan differs');
        foreach(['baseline','references','manifests'] as $key)if(!preg_match('/^[a-f0-9]{64}$/D',$p[$key]??''))throw new \RuntimeException('Invalid lifecycle baseline');
        if(!is_array($p['environment'])||array_keys($p['environment'])!==['joomla','php','database_type','database_version'])throw new \RuntimeException('Invalid lifecycle environment');foreach($p['environment'] as $value)if(!is_string($value)||strlen($value)>80)throw new \RuntimeException('Invalid lifecycle environment');
        foreach($p['targets'] as $target){$id=$target['identity']??[];if(array_keys($id)!==['id','type','element','folder','client_id','package_id']||!is_int($id['id'])||$id['id']<1||!is_int($id['package_id'])||!is_string($target['name']??null)||mb_strlen($target['name'])>160||!is_string($target['version']??null)||strlen($target['version'])>80||!in_array($target['enabled']??null,[0,1],true))throw new \RuntimeException('Invalid lifecycle target');DeploymentPlan::identity(array_intersect_key($id,array_flip(['type','element','folder','client_id'])));}
        if($r['receipt']&&($r['receipt']['plan']!==$p||$r['receipt']['review_hash']!==$reply['review_hash']))throw new \RuntimeException('Lifecycle plan changed');return $reply;
    }
    private function ingest(array $r,array $reply):array{
        $reply=$this->validate($r,$reply);$guard=$this->protection();
        if($reply['status']==='cancelled'&&$reply['plan']===null){$this->save($r['operation'],'cancelled',$reply);$this->finalizeJobs($r['operation'],(int)$r['site'],'cancelled');return $reply;}
        if(!$this->db->setQuery("SELECT operation FROM #__nwm_operation_protection WHERE kind='lifecycle' AND operation=".$this->db->quote($r['operation']))->loadResult())$guard->capture($r['operation'],(int)$r['site'],$reply['until']);
        if($reply['status']==='complete'){$guard->verified($r['operation']);$state=$guard->after($r['operation'])==='passed'?'complete':'postchecking';}
        else $state=$reply['status'];$this->save($r['operation'],$state,$reply);if(in_array($state,['cancelled','complete'],true))$this->finalizeJobs($r['operation'],(int)$r['site'],$state);return $reply;
    }
    private function finalizeJobs(string $op,int $site,string $state):void{
        foreach($this->db->setQuery("SELECT id,payload FROM #__nwm_jobs WHERE kind='lifecycle' AND site=".$site." AND state NOT IN ('complete','cancelled')",0,200)->loadAssocList() as $job)if((json_decode($job['payload'],true)['operation']??'')===$op)$this->db->setQuery('UPDATE #__nwm_jobs SET state='.$this->db->quote($state).',updated_at='.time().' WHERE id='.(int)$job['id']." AND state NOT IN ('complete','cancelled')")->execute();
    }
    public function prepareNext(string $batch):void{
        $this->locked(function()use($batch){foreach($this->rows($batch) as $r)if($r['status']==='reserved'){
            $this->row($r['operation']);$this->save($r['operation'],'preparing');
            try{$reply=$this->call((int)$r['site'],'lifecycle_prepare',['operation'=>$r['operation'],'extension_id'=>(int)$r['extension_id'],'intent'=>$r['intent']],true);$this->ingest($r,$reply);}catch(\Throwable $e){if(isset(CapabilityPolicy::LIFECYCLE_ERRORS[$e->getMessage()]))$this->save($r['operation'],$e->getMessage());throw $e;}return;
        }});
    }
    public function approvalHash(string $op):string{$r=$this->row($op);return DeploymentPlan::hash(['operation'=>$op,'site_identity'=>$r['site_identity'],'provider'=>$r['receipt']['review_hash']??'','protection'=>$this->protection()->review($op)['hash']]);}
    public function view(string $op):array{$r=$this->row($op);$hasPlan=is_array($r['receipt']['plan']??null);return ['operation'=>$r,'protection'=>$hasPlan?$this->protection()->review($op):null,'approval_hash'=>$hasPlan?$this->approvalHash($op):''];}
    public function batchHash(string $batch):string{$all=[];foreach($this->rows($batch) as $r)$all[]=['operation'=>$r['operation'],'state'=>$r['status'],'review'=>is_array($r['receipt']['plan']??null)?$this->approvalHash($r['operation']):''];return DeploymentPlan::hash($all);}
    public function preflight(string $op,string $hash):void{
        $r=$this->row($op);if(!in_array($r['status'],['prepared','approved'],true)||($r['receipt']['until']??0)<=time()||!hash_equals($this->approvalHash($op),$hash))throw new \RuntimeException('Lifecycle approval changed');$this->protection()->unchanged($op);if($this->protection()->readiness($op)!=='ready')throw new \RuntimeException('Backup protection required');
    }
    public function approve(string $batch,string $revision,bool $confirmed):void{
        $this->locked(function()use($batch,$revision,$confirmed){$all=$this->rows($batch);$rows=array_values(array_filter($all,static fn($r)=>$r['status']!=='cancelled'));if(!$rows||!$confirmed||!hash_equals($this->batchHash($batch),$revision))throw new \RuntimeException('Lifecycle approval changed');foreach($rows as $r){if($r['status']!=='prepared')throw new \RuntimeException('Prepare all lifecycle targets');$this->preflight($r['operation'],$this->approvalHash($r['operation']));}
            $this->db->transactionStart(true);try{foreach($rows as $r){(new Jobs($this->db,$this->vault,$this->user))->enqueue([(int)$r['site']],'lifecycle',['operation'=>$r['operation'],'review_hash'=>$this->approvalHash($r['operation'])],time(),true);$this->save($r['operation'],'approved');}(new Audit($this->db))->record((int)$rows[0]['site'],$this->user,'lifecycle_approved','requested');$this->db->transactionCommit(true);}catch(\Throwable $e){$this->db->transactionRollback(true);throw $e;}
        });
    }
    public function progress(string $op,string $hash,bool $confirmed,bool $post=false):string{
        return $this->locked(function()use($op,$hash,$confirmed,$post){$r=$this->row($op);if(!$confirmed)throw new \RuntimeException('Confirmation required');if($post){if(($r['receipt']['status']??'')!=='complete'||!hash_equals($this->protection()->review($op)['hash'],$hash))throw new \RuntimeException('Verification required');$result=$this->protection()->after($op,true,true);if($result==='passed')$this->save($op,'complete');return $result;}if($r['status']!=='prepared'||!hash_equals($this->approvalHash($op),$hash)||$r['receipt']['until']<=time())throw new \RuntimeException('Lifecycle approval changed');return $this->protection()->before($op);});
    }
    public function dispatch(string $op,bool $advance=false,?string $hash=null):array{
        return $this->locked(function()use($op,$advance,$hash){$r=$this->row($op);
            if($r['status']==='cancelled')return ['ok'=>true,'status'=>'cancelled','receipt'=>$r['receipt'],'post_checks'=>'pending'];
            if($advance){if($r['status']!=='approved')throw new \RuntimeException('Lifecycle not approved');$this->preflight($op,$hash??'');$this->save($op,'uncertain');$reply=$this->call((int)$r['site'],'lifecycle_queue',['operation'=>$op,'review_hash'=>$r['receipt']['review_hash']],true);}
            else{$reply=$this->call((int)$r['site'],'lifecycle_status',['operation'=>$op]);}
            $reply=$this->ingest($r,$reply);$status=$this->row($op)['status'];return ['ok'=>true,'status'=>$status,'receipt'=>$reply,'post_checks'=>$status==='complete'?'passed':'pending'];
        });
    }
    public function cancel(string $op,bool $confirmed):void{
        $this->locked(function()use($op,$confirmed){$r=$this->row($op);if(!$confirmed)throw new \RuntimeException('Confirmation required');if(in_array($r['status'],['reserved','paused'],true)&&!$r['receipt']){$this->save($op,'cancelled');return;}if(!in_array($r['status'],['preparing','prepared','approved','queued',...array_keys(CapabilityPolicy::LIFECYCLE_ERRORS)],true))throw new \RuntimeException('Read existing lifecycle result');$this->save($op,'cancelling');$reply=$this->call((int)$r['site'],'lifecycle_cancel',['operation'=>$op,'review_hash'=>$r['receipt']['review_hash']??''],true);$this->ingest($r,$reply);if($r['receipt'])$this->protection()->cancel($op);});
    }
    public function tick():array{
        if($this->user->guest||$this->user->block||!$this->user->authorise('core.admin','com_nicodewebmonitor'))throw new \RuntimeException('Task owner unavailable');$rows=$this->db->setQuery("SELECT batch,site,actor FROM #__nwm_lifecycle_operations WHERE status='reserved' ORDER BY updated_at,operation",0,100)->loadAssocList();
        foreach($rows as $r){$actor=new User((int)$r['actor']);if(!SiteAccess::allows($actor,(int)$r['site'],'nwm.lifecycle')){$this->db->setQuery("UPDATE #__nwm_lifecycle_operations SET status='paused',updated_at=".time().' WHERE site='.(int)$r['site']." AND status='reserved'")->execute();continue;}try{(new self($this->db,$this->vault,$actor,$this->request,$this->guard))->prepareNext($r['batch']);return ['status'=>'progress'];}catch(\Throwable $e){if((int)$e->getCode()===403)continue;return ['status'=>'attention_required'];}}return ['status'=>'idle'];
    }
}
