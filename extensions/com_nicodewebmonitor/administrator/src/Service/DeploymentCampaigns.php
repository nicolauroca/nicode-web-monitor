<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;

/** Snapshot selected targets, review individually, approve exact plans, pilot before rollout. */
final class DeploymentCampaigns
{
    public function __construct(private DatabaseInterface $db,private CredentialVault $vault,private User $user,private ArtifactStore $artifacts,private ?\Closure $transport=null,private ?ControlClient $client=null,private ?\Closure $protectionFactory=null) {}
    private function protection():MaintenanceProtection{return $this->protectionFactory?($this->protectionFactory)($this->user):new MaintenanceProtection($this->db,$this->vault,$this->user,client:$this->client);}
    private function locked(\Closure $action): void
    {
        $lock=$this->db->quote('nwm-deploy:'.substr(hash('sha256',JPATH_ROOT.$this->db->getPrefix()),0,40));
        if(!(int)$this->db->setQuery('SELECT GET_LOCK('.$lock.',0)')->loadResult())throw new \RuntimeException('Campaign busy');
        try{$action();}finally{$this->db->setQuery('SELECT RELEASE_LOCK('.$lock.')')->loadResult();}
    }
    private function permit(): void { if($this->user->guest||$this->user->block||!$this->user->authorise('core.manage','com_nicodewebmonitor')||!$this->user->authorise('nwm.deploy','com_nicodewebmonitor'))throw new \RuntimeException('Access denied',403); }
    public function create(string $artifact,array $sites,int $pilot,bool $confirmed,string $centralUrl=''): string
    {
        $this->permit();$this->artifacts->get($artifact);
        $centralUrl=\Nicode\Component\NicodeWebMonitor\Administrator\Connection\PublicAddress::url($centralUrl!==''?$centralUrl:rtrim(\Joomla\CMS\Uri\Uri::root(),'/'));
        if(!$confirmed||!$sites||!array_is_list($sites)||count($sites)>1000)throw new \InvalidArgumentException('Select and confirm targets');
        $sites=array_values(array_unique(array_map('intval',$sites)));if(!in_array($pilot,$sites,true))throw new \InvalidArgumentException('Select pilot');
        $records=[];foreach($sites as $site){SiteAccess::permit($this->user,$site,'nwm.deploy');$row=$this->db->setQuery('SELECT site_id FROM #__nwm_sites WHERE id='.$site)->loadResult();if(!$row)throw new \RuntimeException('Site missing');$records[$site]=$row;}
        $id=bin2hex(random_bytes(16));$this->db->transactionStart(true);
        try{
            $row=(object)['id'=>$id,'artifact'=>$artifact,'actor'=>(int)$this->user->id,'central_url'=>$centralUrl,'state'=>'reviewing','created_at'=>time(),'pilot'=>$pilot];$this->db->insertObject('#__nwm_deployments',$row);
            foreach($records as $site=>$identity){$row=(object)['operation'=>'deploy-'.bin2hex(random_bytes(16)),'deployment'=>$id,'site'=>$site,'site_identity'=>$identity,'state'=>'selected','receipt'=>'{}','updated_at'=>time()];$this->db->insertObject('#__nwm_deployment_targets',$row);$this->protection()->capture($row->operation,$site);(new Audit($this->db))->record($site,$this->user,'deployment_selected','requested');}
            $this->db->transactionCommit(true);
        }catch(\Throwable $e){$this->db->transactionRollback(true);throw $e;}
        return $id;
    }
    public function get(string $id): array
    {
        $this->permit();if(!preg_match('/^[a-f0-9]{32}$/D',$id))throw new \InvalidArgumentException('Invalid campaign');
        $row=$this->db->setQuery('SELECT d.*,a.label,a.sha256 FROM #__nwm_deployments d JOIN #__nwm_artifacts a ON a.id=d.artifact WHERE d.id='.$this->db->quote($id))->loadAssoc();if(!$row)throw new \RuntimeException('Campaign missing');
        $targets=$this->db->setQuery('SELECT t.*,s.label,s.connection_type FROM #__nwm_deployment_targets t JOIN #__nwm_sites s ON s.id=t.site WHERE t.deployment='.$this->db->quote($id).' ORDER BY (t.site='.(int)$row['pilot'].') DESC,t.site')->loadAssocList();
        foreach($targets as $target)SiteAccess::permit($this->user,(int)$target['site'],'nwm.deploy');
        $row['targets']=$targets;return $row;
    }
    public function recent(): array
    {
        $this->permit();$rows=$this->db->setQuery('SELECT id FROM #__nwm_deployments ORDER BY created_at DESC',0,100)->loadColumn();$result=[];
        foreach($rows as $id){try{$r=$this->get($id);$result[]=['id'=>$r['id'],'label'=>$r['label'],'state'=>$r['state'],'created_at'=>$r['created_at']];}catch(\Throwable){}}
        return $result;
    }
    public function fingerprint(array $campaign): string
    {
        return DeploymentPlan::hash(array_map(fn($r)=>['operation'=>$r['operation'],'site'=>(int)$r['site'],'state'=>$r['state'],'review_hash'=>$r['review_hash'],'expires_at'=>json_decode($r['receipt'],true)['expires_at']??0,'protection'=>$this->protection()->review($r['operation'])['snapshot']],$campaign['targets']));
    }
    public function approve(string $id,string $review,bool $confirmed): void { $this->locked(fn()=>$this->approveUnlocked($id,$review,$confirmed)); }
    private function approveUnlocked(string $id,string $review,bool $confirmed): void
    {
        $campaign=$this->get($id);if(!$confirmed||$campaign['state']!=='reviewing'||!hash_equals($this->fingerprint($campaign),$review))throw new \RuntimeException('Campaign review changed');
        $ready=array_values(array_filter($campaign['targets'],static fn($r)=>$r['state']==='ready'));
        if(!$ready||!in_array((int)$campaign['pilot'],array_map(static fn($r)=>(int)$r['site'],$ready),true))throw new \RuntimeException('Pilot must be ready');
        foreach($ready as $target){if((json_decode($target['receipt'],true)['expires_at']??0)<time())throw new \RuntimeException('Preparation expired');$this->protection()->unchanged($target['operation']);}
        $this->db->transactionStart(true);try{
            // Compare row states under lock; another review cannot silently replace an approval.
            $this->db->setQuery('SELECT id FROM #__nwm_deployments WHERE id='.$this->db->quote($id).' FOR UPDATE')->loadResult();
            if(!hash_equals($this->fingerprint($this->get($id)),$review))throw new \RuntimeException('Campaign review changed');
            $this->db->setQuery("UPDATE #__nwm_deployment_targets SET state='excluded',lease_until=0 WHERE deployment=".$this->db->quote($id)." AND state<>'ready'")->execute();
            $this->db->setQuery("UPDATE #__nwm_deployment_targets SET state='approved',approved_hash=review_hash WHERE deployment=".$this->db->quote($id)." AND state='ready'")->execute();
            foreach($ready as $target)(new Audit($this->db))->record((int)$target['site'],$this->user,'deployment_approved','requested');
            $this->db->setQuery("UPDATE #__nwm_deployments SET state='pilot' WHERE id=".$this->db->quote($id))->execute();$this->db->transactionCommit(true);
        }catch(\Throwable $e){$this->db->transactionRollback(true);throw $e;}
    }
    public function continue(string $id,bool $confirmed): void { $this->locked(fn()=>$this->continueUnlocked($id,$confirmed)); }
    private function continueUnlocked(string $id,bool $confirmed): void
    {
        $campaign=$this->get($id);$pilot=array_values(array_filter($campaign['targets'],static fn($r)=>(int)$r['site']===(int)$campaign['pilot']));
        if(!$confirmed||$campaign['state']!=='pilot_review'||count($pilot)!==1||$pilot[0]['state']!=='verified')throw new \RuntimeException('Pilot review required');
        if($this->protection()->after($pilot[0]['operation'],false,true)!=='passed')throw new \RuntimeException('Pilot page checks required');
        $this->db->setQuery("UPDATE #__nwm_deployments SET state='rolling' WHERE id=".$this->db->quote($id)." AND state='pilot_review'")->execute();
    }
    public function recheck(string $id,bool $confirmed): void { $this->locked(fn()=>$this->recheckUnlocked($id,$confirmed)); }
    private function recheckUnlocked(string $id,bool $confirmed): void
    {
        $campaign=$this->get($id);if(!$confirmed||$campaign['state']!=='reviewing')throw new \RuntimeException('Review must remain unapproved');
        foreach($campaign['targets'] as $target)if(in_array($target['state'],['ready','blocked','uncertain'],true)&&$target['approved_hash']===''){
            $op='deploy-'.bin2hex(random_bytes(16));$this->db->transactionStart(true);try{$this->protection()->capture($op,(int)$target['site']);$this->db->setQuery("UPDATE #__nwm_deployment_targets SET state='selected',operation=".$this->db->quote($op).",receipt='{}',review_hash='',lease='',lease_hash='',lease_until=0,updated_at=".time().' WHERE operation='.$this->db->quote($target['operation'])." AND approved_hash=''")->execute();$this->db->setQuery("DELETE FROM #__nwm_operation_protection WHERE kind='deployment' AND operation=".$this->db->quote($target['operation']))->execute();$this->db->transactionCommit(true);}catch(\Throwable $e){$this->db->transactionRollback(true);throw $e;}
        }
    }
    public function cancel(string $id,bool $confirmed): void { $this->locked(fn()=>$this->cancelUnlocked($id,$confirmed)); }
    private function cancelUnlocked(string $id,bool $confirmed): void
    {
        $campaign=$this->get($id);if(!$confirmed)throw new \RuntimeException('Confirmation required');
        $this->db->setQuery("UPDATE #__nwm_deployments SET state='cancelled' WHERE id=".$this->db->quote($id))->execute();
        foreach($campaign['targets'] as $target){
            try{$this->protection()->cancel($target['operation']);}catch(\Throwable){/* A running or unauthorised backup is retained for explicit review. */}
            if($target['state']==='verified')continue;
            if(in_array($target['state'],['queued','queueing','uncertain','blocked','failed'],true)&&$target['approved_hash']!==''){
                try{$receipt=$this->call($target,'deploy_cancel',['operation'=>$target['operation'],'review_hash'=>$target['approved_hash']],true);$this->save($target,($receipt['status']??'')==='cancelled'?'cancelled':'uncertain',$receipt);}
                catch(\Throwable){$this->save($target,'uncertain',['operation'=>$target['operation'],'status'=>'uncertain']);}
            }else $this->db->setQuery("UPDATE #__nwm_deployment_targets SET state='cancelled',lease_until=0 WHERE operation=".$this->db->quote($target['operation']))->execute();
        }
    }
    private function call(array $target,string $action,array $fields,bool $write=false,?string $archive=null): array
    {
        $site=(int)$target['site'];SiteAccess::permit($this->user,$site,'nwm.deploy');
        $identity=$this->db->setQuery('SELECT site_id FROM #__nwm_sites WHERE id='.$site)->loadResult();if($identity!==$target['site_identity'])throw new \RuntimeException('Site enrollment changed');
        if($this->transport)return ($this->transport)($site,$action,$fields,$write,$archive);
        return (new GuidedMaintenance($this->db,$this->vault,$this->user,$this->client))->call($site,'deployments',$action,$fields,$write,$write,$archive);
    }
    private function save(array $target,string $state,array $receipt): void
    {
        if(($receipt['operation']??null)!==$target['operation']|| (in_array($state,['ready','approved','queued','verified'],true)&&!isset($receipt['plan'])))throw new \RuntimeException('Invalid operation receipt');
        $hash='';
        if(isset($receipt['plan'])){
            if(!is_array($receipt['plan'])||strlen(json_encode($receipt))>65536||!is_string($receipt['review_hash']??null)||!hash_equals(DeploymentPlan::hash($receipt['plan']),$receipt['review_hash']))throw new \RuntimeException('Invalid review receipt');
            $artifact=$this->db->setQuery('SELECT a.sha256,a.profile FROM #__nwm_artifacts a JOIN #__nwm_deployments d ON d.artifact=a.id WHERE d.id='.$this->db->quote($target['deployment']))->loadAssoc();
            if(!$artifact||($receipt['plan']['package_sha256']??'')!==$artifact['sha256']||($receipt['plan']['profile_sha256']??'')!==DeploymentPlan::hash(json_decode($artifact['profile'],true)))throw new \RuntimeException('Preparation differs from approved artifact');
            $hash=$receipt['review_hash'];
            if($target['approved_hash']!==''&&!hash_equals($target['approved_hash'],$hash))throw new \RuntimeException('Approved plan changed');
        }
        $closeLease=in_array($state,['ready','blocked','approved','queued','verified','cancelled'],true)?',lease_until=0':'';
        $this->db->transactionStart(true);
        try{
            $this->db->setQuery('UPDATE #__nwm_deployment_targets SET state='.$this->db->quote($state).',receipt='.$this->db->quote(json_encode($receipt,JSON_THROW_ON_ERROR)).',review_hash='.$this->db->quote($hash).',updated_at='.time().$closeLease.' WHERE operation='.$this->db->quote($target['operation']))->execute();
            if($state==='verified')$this->protection()->verified($target['operation']);
            if($target['state']!==$state)(new Audit($this->db))->record((int)$target['site'],$this->user,'deployment_'.$state,match($state){'verified'=>'complete','uncertain'=>'uncertain','blocked'=>'denied',default=>'requested'});
            $this->db->transactionCommit(true);
        }catch(\Throwable $e){$this->db->transactionRollback(true);throw $e;}
    }
    public function tick(?string $only=null,string $centralUrl=''): array
    {
        $this->permit();if(!DurableDispatch::ready($this->db))throw new \RuntimeException('Autocommit required');
        $lock=$this->db->quote('nwm-deploy:'.substr(hash('sha256',JPATH_ROOT.$this->db->getPrefix()),0,40));if(!(int)$this->db->setQuery('SELECT GET_LOCK('.$lock.',0)')->loadResult())return ['status'=>'busy'];
        try{
            if($only!==null){$campaign=$this->get($only);$actor=new User((int)$campaign['actor']);}
            else{
                $candidates=$this->db->setQuery("SELECT d.id,d.actor FROM #__nwm_deployments d LEFT JOIN #__nwm_deployment_turns r ON r.deployment=d.id WHERE d.state IN ('pilot','rolling') OR (d.state='reviewing' AND EXISTS (SELECT 1 FROM #__nwm_deployment_targets t WHERE t.deployment=d.id AND t.state IN ('selected','preparing','uncertain'))) OR (d.state='cancelled' AND EXISTS (SELECT 1 FROM #__nwm_deployment_targets t WHERE t.deployment=d.id AND t.state='uncertain' AND t.approved_hash<>'')) ORDER BY COALESCE(r.last_run,0),d.created_at,d.id",0,20)->loadAssocList();
                $campaign=null;
                foreach($candidates as $candidate){
                    // Also rotate revoked/invalid actors; they cannot starve later valid campaigns.
                    $this->served($candidate['id']);
                    $actor=new User((int)$candidate['actor']);
                    try{(new self($this->db,$this->vault,$actor,$this->artifacts,$this->transport,$this->client,$this->protectionFactory))->get($candidate['id']);$campaign=$this->get($candidate['id']);break;}catch(\Throwable){}
                }
                if(!$campaign)return ['status'=>'idle'];
            }
            if($actor->guest||$actor->block||!$actor->authorise('nwm.deploy','com_nicodewebmonitor'))throw new \RuntimeException('Campaign actor revoked');
            $this->served($campaign['id']);
            $runner=new self($this->db,$this->vault,$actor,$this->artifacts,$this->transport,$this->client,$this->protectionFactory);
            $pollTargets=$campaign['targets'];
            usort($pollTargets,static fn($a,$b)=>[(int)$a['updated_at'],(int)$a['site']]<=>[(int)$b['updated_at'],(int)$b['site']]);
            foreach($pollTargets as $target)if(in_array($target['state'],['queued','queueing','uncertain','preparing'],true)&&!($campaign['state']==='reviewing'&&array_filter($campaign['targets'],static fn($r)=>$r['state']==='selected'))){
                try{
                    $receipt=$runner->call($target,'deploy_status',['operation'=>$target['operation']]);
                    $state=['prepared'=>$target['approved_hash']!==''?'approved':'ready','queued'=>'queued','verified'=>'verified','cancelled'=>'cancelled','blocked'=>'blocked'][$receipt['status']??'']??'uncertain';
                    $runner->save($target,$state,$receipt);
                }catch(\Throwable){$this->db->setQuery('UPDATE #__nwm_deployment_targets SET updated_at='.time().' WHERE operation='.$this->db->quote($target['operation']))->execute();}
                return ['status'=>'reconciled','processed'=>1];
            }
            if($campaign['state']==='reviewing'){
                foreach($campaign['targets'] as $target)if($target['state']==='selected'){
                    $token=bin2hex(random_bytes(32));$lease=bin2hex(random_bytes(16));$artifact=$this->artifacts->get($campaign['artifact']);
                    $this->db->setQuery("UPDATE #__nwm_deployment_targets SET state='preparing',lease=".$this->db->quote($lease).',lease_hash='.$this->db->quote(hash('sha256',$token)).',lease_until='.(time()+900).',updated_at='.time().' WHERE operation='.$this->db->quote($target['operation']))->execute();
                    try{
                        $base=$campaign['central_url'];
                        $fields=['operation'=>$target['operation'],'url'=>$base.'/index.php?option=com_nicodewebmonitor&task=deployment.artifact&lease='.$lease,'download_token'=>$token,'sha256'=>$artifact['sha256'],'profile'=>json_decode($artifact['profile'],true)];
                        $receipt=$runner->call($target,'deploy_prepare',$fields,true,$target['connection_type']==='local'?$this->artifacts->path($campaign['artifact']):null);
                        $state=($receipt['status']??'')==='prepared'?'ready':(($receipt['status']??'')==='blocked'?'blocked':'uncertain');$runner->save($target,$state,$receipt);
                    }catch(\Throwable $e){
                        $known=['local_maintenance_window_required','capability_not_accepted','action_not_permitted','private_storage_limit','artifact_origin_denied','unknown_dependency_contract','package_integrity_failed'];
                        $reason=in_array($e->getMessage(),$known,true)?$e->getMessage():null;
                        $runner->save($target,$reason?'blocked':'uncertain',['operation'=>$target['operation'],'status'=>$reason?'blocked':'uncertain']+($reason?['reason'=>$reason]:[]));
                    }
                    return ['status'=>'prepared','processed'=>1];
                }
                return ['status'=>'review_ready','processed'=>0];
            }
            if(array_filter($campaign['targets'],static fn($r)=>$r['approved_hash']!==''&&in_array($r['state'],['blocked','failed','cancelled'],true)))return ['status'=>'attention_required'];
            if($campaign['state']==='cancelled')return ['status'=>'waiting'];
            foreach($campaign['targets'] as $target)if($target['state']==='verified'&&$runner->protection()->after($target['operation'],true)!=='passed')return ['status'=>'page_checks_required','processed'=>1];
            $pilot=array_values(array_filter($campaign['targets'],static fn($r)=>(int)$r['site']===(int)$campaign['pilot']));
            if($campaign['state']==='pilot'&&($pilot[0]['state']??'')==='verified'){$this->db->setQuery("UPDATE #__nwm_deployments SET state='pilot_review' WHERE id=".$this->db->quote($campaign['id']))->execute();return ['status'=>'pilot_review'];}
            if(!in_array($campaign['state'],['pilot','rolling'],true))return ['status'=>'waiting'];
            foreach($campaign['targets'] as $target){
                if($target['state']!=='approved'||($campaign['state']==='pilot'&&(int)$target['site']!==(int)$campaign['pilot']))continue;
                // One active deployment at a time across campaigns, including uncertain effects.
                if((int)$this->db->setQuery("SELECT COUNT(*) FROM #__nwm_deployment_targets WHERE state IN ('queueing','queued','uncertain') AND approved_hash<>''")->loadResult())return ['status'=>'waiting'];
                $review=json_decode($target['receipt'],true);if((int)($review['expires_at']??0)<time()){$runner->save($target,'blocked',[...$review,'status'=>'blocked','reason'=>'preparation_expired']);return ['status'=>'attention_required'];}
                $protection=$runner->protection()->before($target['operation']);if($protection!=='ready')return ['status'=>$protection,'processed'=>1];
                $this->db->setQuery("UPDATE #__nwm_deployment_targets SET state='queueing',updated_at=".time().' WHERE operation='.$this->db->quote($target['operation']))->execute();
                try{$receipt=$runner->call($target,'deploy_queue',['operation'=>$target['operation'],'review_hash'=>$target['approved_hash']],true);$runner->save($target,($receipt['status']??'')==='queued'?'queued':'uncertain',$receipt);}catch(\Throwable){$runner->save($target,'uncertain',['operation'=>$target['operation'],'status'=>'uncertain']);}
                return ['status'=>'queued','processed'=>1];
            }
            if($campaign['state']==='rolling'&&!array_filter($campaign['targets'],static fn($r)=>in_array($r['state'],['approved','queueing','queued','uncertain'],true)))$this->db->setQuery("UPDATE #__nwm_deployments SET state='complete' WHERE id=".$this->db->quote($campaign['id']))->execute();
            return ['status'=>'idle','processed'=>0];
        }finally{$this->db->setQuery('SELECT RELEASE_LOCK('.$lock.')')->loadResult();}
    }
    private function served(string $id):void{$this->db->setQuery('INSERT INTO #__nwm_deployment_turns (deployment,last_run) VALUES ('.$this->db->quote($id).','.(int)(microtime(true)*1000000).') ON DUPLICATE KEY UPDATE last_run=VALUES(last_run)')->execute();}
}
