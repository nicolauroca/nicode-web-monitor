<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;

/** Future offers need two standing approvals. Each period owns one immutable operation. */
final class AutomaticPolicies
{
    public function __construct(private DatabaseInterface $db,private CredentialVault $vault,private User $user,private ?\Closure $request=null,private ?\Closure $updaterFactory=null,private ?MaintenanceProtection $guard=null,private int $deadline=0){}
    private function protection():MaintenanceProtection{
        $budget=$this->deadline?max(1000,(int)(($this->deadline-hrtime(true))/1000000)):15000;
        return $this->guard??new MaintenanceProtection($this->db,$this->vault,$this->user,client:new ControlClient(timeoutMs:min(15000,$budget)),kind:'update');
    }
    private function updater():UpdateCoordinator{return $this->updaterFactory?($this->updaterFactory)($this->user):new UpdateCoordinator($this->db,$this->vault,$this->user);}
    private function permit(int $site,bool $owner=true):array{
        foreach(['nwm.autoupdate','nwm.update','nwm.monitor','nwm.backup'] as $action)SiteAccess::permit($this->user,$site,$action);
        $row=$this->db->setQuery('SELECT * FROM #__nwm_sites WHERE id='.$site)->loadAssoc();if(!$row)throw new \RuntimeException('Site missing');
        $p=$this->db->setQuery('SELECT actor FROM #__nwm_automatic_policies WHERE site='.$site)->loadResult();
        if($owner&&$p&&(int)$p!==(int)$this->user->id&&!$this->user->authorise('core.admin','com_nicodewebmonitor'))throw new \RuntimeException('Access denied',403);
        return $row;
    }
    private function locked(\Closure $f):mixed{
        if(!DurableDispatch::ready($this->db))throw new \RuntimeException('Autocommit required');
        $key=$this->db->quote('nwm-automatic:'.substr(hash('sha256',$this->db->getPrefix().JPATH_ROOT),0,40));if(!(int)$this->db->setQuery('SELECT GET_LOCK('.$key.',0)')->loadResult())throw new \RuntimeException('Automatic policies busy');
        try{return $f();}finally{$this->db->setQuery('SELECT RELEASE_LOCK('.$key.')')->loadResult();}
    }
    private function call(int $site,string $action,array $fields=[],bool $write=false):array{
        $budget=$this->deadline?(int)(($this->deadline-hrtime(true))/1000000):15000;if($budget<1000)throw new \RuntimeException('Automatic turn budget exhausted');
        return $this->request?($this->request)($site,$action,$fields,$write):(new GuidedMaintenance($this->db,$this->vault,$this->user,new ControlClient(timeoutMs:min(15000,$budget)),providerBudgetMs:min(15000,$budget)))->call($site,'autoupdates',$action,$fields,$write,$write);
    }
    public function get(int $site):array{
        $this->permit($site);$p=$this->db->setQuery('SELECT * FROM #__nwm_automatic_policies WHERE site='.$site)->loadAssoc();if(!$p)return [];
        $p['consent']=AutomaticUpdatePolicy::validateSummary(json_decode($p['consent'],true,16,JSON_THROW_ON_ERROR));$p['selection']=json_decode($p['selection'],true,16,JSON_THROW_ON_ERROR);
        $p['runs']=$this->db->setQuery('SELECT * FROM #__nwm_automatic_runs WHERE site='.$site.' ORDER BY created_at DESC,id',0,30)->loadAssocList();
        foreach($p['runs'] as &$run)$run['offer']=json_decode($run['offer'],true,16,JSON_THROW_ON_ERROR);unset($run);
        $p['revision']=DeploymentPlan::hash(array_intersect_key($p,array_flip(['site','actor','enabled','epoch','consent','selection','protection_hash','state'])));return $p;
    }
    private function liveRun(int $site):?array{
        return $this->db->setQuery("SELECT * FROM #__nwm_automatic_runs WHERE site=".$site." AND state NOT IN ('complete','empty','cancelled') ORDER BY created_at,id",0,1)->loadAssoc()?:null;
    }
    public function sync(int $site,bool $confirmed):void{
        $this->locked(function()use($site,$confirmed){
            $row=$this->permit($site);if(!$confirmed||$this->liveRun($site))throw new \RuntimeException('Resolve the existing period first');
            $reply=$this->call($site,'automatic_status');if(($reply['allowed']??false)!==true)throw new \RuntimeException('Local automatic consent required');
            $consent=AutomaticUpdatePolicy::validateSummary($reply['consent']??[]);if($consent['expires_at']<=time())throw new \RuntimeException('Local automatic consent expired');
            $names=[];foreach($consent['extensions'] as $item){$name=$reply['names'][$item['id']]??$item['element'];if(!is_string($name)||mb_strlen($name)>160||preg_match('/[\x00-\x1f\x7f]/',$name))throw new \RuntimeException('Invalid extension label');$names[$item['id']]=$name;}
            $record=(object)['site'=>$site,'site_identity'=>$row['site_id'],'actor'=>(int)$this->user->id,'enabled'=>0,'epoch'=>(int)($this->get($site)['epoch']??0)+1,'consent'=>json_encode($consent,JSON_THROW_ON_ERROR),'selection'=>json_encode(['labels'=>$names],JSON_THROW_ON_ERROR),'protection_hash'=>'','state'=>'draft','next_check'=>0,'updated_at'=>time()];
            if($this->get($site))$this->db->updateObject('#__nwm_automatic_policies',$record,'site');else $this->db->insertObject('#__nwm_automatic_policies',$record);
        });
    }
    private function safeguards(int $site):string{
        $policy=$this->protection()->policy($site);
        if($policy['backup_mode']==='manual'||!$policy['page_checks'])throw new \RuntimeException('Automatic backup and page protections required');
        if(!(new PageChecks($this->db,$this->user))->allowed($site))throw new \RuntimeException('Fresh page consent required');
        return $this->protection()->configurationHash($site);
    }
    public function save(int $site,array $ids,string $level,string $revision,bool $confirmed):void{
        $this->locked(function()use($site,$ids,$level,$revision,$confirmed){
            $p=$this->get($site);if(!$p||!$confirmed||!hash_equals($p['revision'],$revision)||$this->liveRun($site)||$p['consent']['expires_at']<=time())throw new \RuntimeException('Automatic policy changed');
            if(!is_array($ids)||!array_is_list($ids)||!$ids||count($ids)>25||count(array_unique($ids,SORT_REGULAR))!==count($ids)||!in_array($level,['patch','minor'],true)||($level==='minor'&&$p['consent']['level']!=='minor'))throw new \InvalidArgumentException('Invalid automatic selection');
            $known=array_column($p['consent']['extensions'],'id');$chosen=[];foreach($ids as $id){if(!is_scalar($id)||!ctype_digit((string)$id)||!in_array((int)$id,$known,true))throw new \InvalidArgumentException('Extension not allowed');$chosen[]=(int)$id;}
            sort($chosen);$hash=$this->safeguards($site);
            $this->db->setQuery("UPDATE #__nwm_automatic_policies SET enabled=1,state='waiting',actor=".(int)$this->user->id.',epoch=epoch+1,selection='.$this->db->quote(json_encode(['extensions'=>$chosen,'level'=>$level,'labels'=>$p['selection']['labels']??[]])).',protection_hash='.$this->db->quote($hash).',next_check=0,updated_at='.time().' WHERE site='.$site)->execute();
            (new Audit($this->db))->record($site,$this->user,'automatic_policy_approved','requested');
        });
    }
    public function pause(int $site,string $revision,bool $confirmed):void{
        $this->locked(function()use($site,$revision,$confirmed){$p=$this->get($site);if(!$p||!$confirmed||!hash_equals($p['revision'],$revision))throw new \RuntimeException('Automatic policy changed');$this->stop($site,'paused');
            foreach($p['runs'] as $run)if((int)$run['job']){try{(new Jobs($this->db,$this->vault,$this->user))->change((int)$run['job'],'paused');}catch(\Throwable){}}
        });
    }
    private function stop(int $site,string $state='attention'):void{$this->db->setQuery('UPDATE #__nwm_automatic_policies SET enabled=0,epoch=epoch+1,state='.$this->db->quote($state).',updated_at='.time().' WHERE site='.$site)->execute();}
    public function resume(int $site,string $revision,bool $confirmed):void{
        $this->locked(function()use($site,$revision,$confirmed){
            $p=$this->get($site);$run=$this->liveRun($site);if(!$p||!$confirmed||!hash_equals($p['revision'],$revision)||(int)$p['enabled'])throw new \RuntimeException('Automatic policy changed');
            $this->unchanged($p);
            if($run&&$run['state']==='queued'){
                $job=$this->db->setQuery('SELECT state FROM #__nwm_jobs WHERE id='.(int)$run['job'])->loadResult();$op=$this->db->setQuery('SELECT status FROM #__nwm_update_operations WHERE operation='.$this->db->quote($run['operation']))->loadResult();
                if($job==='paused'&&$op==='prepared'){(new Jobs($this->db,$this->vault,$this->user))->change((int)$run['job'],'cancelled');$this->runSave($run['id'],['state'=>'prepared','job'=>0]);$run['state']='prepared';}
            }
            if($run&&!in_array($run['state'],['offers','begin','opening','ready_to_prepare','prepared','protecting'],true))throw new \RuntimeException('Reconcile the existing period first');
            $this->db->setQuery("UPDATE #__nwm_automatic_policies SET enabled=1,state='waiting',epoch=epoch+1,next_check=0,updated_at=".time().' WHERE site='.$site)->execute();
        });
    }
    public function cancelUnsent(int $site,string $runId,bool $confirmed):void{
        $this->locked(function()use($site,$runId,$confirmed){$this->get($site);$run=$this->liveRun($site);
            if(!$confirmed||!$run||$run['id']!==$runId||!in_array($run['state'],['offers','begin'],true)||$run['operation']!==''||(int)$run['job'])throw new \RuntimeException('Review the local window first');
            $this->runSave($run['id'],['state'=>'cancelled']);$this->stop($site,'paused');
        });
    }
    private function runSave(string $id,array $changes):void{
        $sets=[];foreach($changes as $key=>$v){if(!in_array($key,['state','offer','operation','approval_hash','detail','job'],true))throw new \LogicException('Invalid run field');$sets[]=$this->db->quoteName($key).'='.$this->db->quote((string)$v);}
        $this->db->setQuery('UPDATE #__nwm_automatic_runs SET '.implode(',',$sets).',updated_at='.time().' WHERE id='.$this->db->quote($id))->execute();
    }
    public static function assertJob(DatabaseInterface $db,User $actor,array $job,array $payload):void{
        $p=$db->setQuery('SELECT * FROM #__nwm_automatic_policies WHERE site='.(int)$job['site'])->loadAssoc();
        $run=$db->setQuery('SELECT * FROM #__nwm_automatic_runs WHERE job='.(int)$job['id'].' AND site='.(int)$job['site'])->loadAssoc();
        if(!$p||!(int)$p['enabled']||(int)$p['actor']!==(int)$actor->id||(int)$p['epoch']!==($payload['policy_epoch']??null)||!$run||$run['state']!=='queued'||$run['operation']!==$payload['operation']||$run['consent_revision']!==$payload['automatic_revision'])throw new \RuntimeException('Automatic authority changed');
        SiteAccess::permit($actor,(int)$job['site'],'nwm.autoupdate');SiteAccess::permit($actor,(int)$job['site'],'nwm.update');
        $service=new self($db,new CredentialVault(\Joomla\CMS\Factory::getApplication()->get('secret')),$actor);
        if(!hash_equals($p['protection_hash'],$service->safeguards((int)$job['site'])))throw new \RuntimeException('Automatic protection changed');
    }
    private function unchanged(array $p):void{
        $row=$this->permit((int)$p['site']);if($row['site_id']!==$p['site_identity']||$p['consent']['expires_at']<=time()||!hash_equals($p['protection_hash'],$this->safeguards((int)$p['site'])))throw new \RuntimeException('Automatic authority changed');
    }
    /** One bounded action per site and turn. Jobs retains the server reservation and uncertain marker. */
    public function tick():array{
        if($this->user->guest||$this->user->block||!$this->user->authorise('core.admin','com_nicodewebmonitor'))throw new \RuntimeException('Task owner unavailable');
        return $this->locked(function(){
            $this->deadline=hrtime(true)+15000000000;$processed=0;$paused=0;
            $rows=$this->db->setQuery('SELECT site,actor FROM #__nwm_automatic_policies WHERE enabled=1 AND next_check<='.time().' ORDER BY next_check,site',0,1000)->loadAssocList();
            foreach($rows as $row){
                if($processed>=25||$this->deadline-hrtime(true)<1000000000)break;
                $site=(int)$row['site'];$actor=new User((int)$row['actor']);$service=new self($this->db,$this->vault,$actor,$this->request,$this->updaterFactory,$this->guard,$this->deadline);
                $this->db->setQuery('UPDATE #__nwm_automatic_policies SET next_check='.(time()+30).' WHERE site='.$site)->execute();
                try{
                    $p=$service->get($site);$service->unchanged($p);
                    if(!$service->liveRun($site)&&!AutomaticUpdatePolicy::summaryWindow($p['consent'],time())){
                        $this->db->setQuery('UPDATE #__nwm_automatic_policies SET next_check='.AutomaticUpdatePolicy::nextStart($p['consent'],time()).' WHERE site='.$site)->execute();continue;
                    }
                    $service->step($p);$processed++;
                }catch(\Throwable){$this->stop($site);$paused++;$processed++;}
            }
            return ['status'=>$paused?'attention_required':($processed?'progress':'idle'),'processed'=>$processed,'paused'=>$paused];
        });
    }
    private function step(array $p):void{
        $site=(int)$p['site'];$run=$this->liveRun($site);$updater=$this->updater();
        if(!$run){
            $status=$this->call($site,'automatic_status');if(($status['allowed']??false)!==true||AutomaticUpdatePolicy::validateSummary($status['consent']??[])!==$p['consent'])throw new \RuntimeException('Automatic consent changed');
            if(!($status['active']??false)||($status['operation']??'')!==''||!preg_match('/^[a-f0-9]{64}$/D',$status['window']['id']??''))return;
            $period=$status['window']['id'];if($this->db->setQuery('SELECT id FROM #__nwm_automatic_runs WHERE site='.$site.' AND period='.$this->db->quote($period))->loadResult())return;
            if($this->db->setQuery("SELECT operation FROM #__nwm_update_operations WHERE site=".$site." AND status IN ('queued','uncertain')",0,1)->loadResult())throw new \RuntimeException('Resolve existing effects first');
            $record=(object)['id'=>bin2hex(random_bytes(16)),'site'=>$site,'period'=>$period,'consent_revision'=>$p['consent']['revision'],'state'=>'offers','offer'=>'{"cursor":0}','created_at'=>time(),'updated_at'=>time()];$this->db->insertObject('#__nwm_automatic_runs',$record);return;
        }
        $offer=json_decode($run['offer'],true,16,JSON_THROW_ON_ERROR);$fields=['revision'=>$run['consent_revision'],'period'=>$run['period']];
        if($run['state']==='offers'){
            $index=$offer['cursor'];$id=$p['selection']['extensions'][$index]??null;if(!$id){$this->runSave($run['id'],['state'=>'empty']);return;}
            try{$reply=$this->call($site,'automatic_offers',['revision'=>$run['consent_revision'],'extension_id'=>$id]);}catch(\Throwable $e){if($e->getMessage()!=='compatible_offer_unavailable')throw $e;$reply=['items'=>[]];}
            $items=$reply['items']??null;if(!is_array($items)||!array_is_list($items)||count($items)>1000)throw new \RuntimeException('Invalid automatic offers');
            $items=array_values(array_filter($items,static fn($item)=>is_array($item)&&($item['extension_id']??null)===$id&&is_string($item['from']??null)&&is_string($item['to']??null)&&AutomaticUpdatePolicy::version($item['from'],$item['to'],$p['selection']['level'])&&in_array($item['hash_algorithm']??'',['sha256','sha384','sha512'],true)));
            if(!$items){$this->runSave($run['id'],['offer'=>json_encode(['cursor'=>$index+1])]);return;}
            usort($items,static fn($a,$b)=>version_compare($b['to'],$a['to']));if(count(array_filter($items,static fn($r)=>$r['to']===$items[0]['to']))!==1)throw new \RuntimeException('Ambiguous automatic offer');
            $this->runSave($run['id'],['offer'=>json_encode(array_intersect_key($items[0],array_flip(['extension_id','from','to']))),'state'=>'begin']);return;
        }
        if($run['state']==='begin'){
            $this->runSave($run['id'],['state'=>'opening']);$reply=$this->call($site,'automatic_begin',$fields+$offer,true);
            if(!preg_match('/^automatic-[a-f0-9]{32}$/D',$reply['operation']??''))throw new \RuntimeException('Automatic opening not confirmed');
            $this->runSave($run['id'],['operation'=>$reply['operation']]);return;
        }
        if($run['state']==='opening'){
            $status=$this->call($site,'automatic_status');if(($status['consent']['revision']??'')!==$run['consent_revision']||($status['window']['id']??'')!==$run['period']||!preg_match('/^automatic-[a-f0-9]{32}$/D',$status['operation']??''))throw new \RuntimeException('Automatic opening not confirmed');
            if($run['operation']!==''&&$run['operation']!==$status['operation'])throw new \RuntimeException('Automatic operation changed');
            if(($status['state']??'')==='active')$this->runSave($run['id'],['operation'=>$status['operation'],'state'=>'ready_to_prepare']);return;
        }
        if($run['state']==='ready_to_prepare'){
            $this->runSave($run['id'],['state'=>'preparing']);$reply=$this->call($site,'automatic_prepare',$fields+$offer,true);
            if(($reply['operation']??'')!==$run['operation'])throw new \RuntimeException('Automatic operation changed');
            $this->ingest($p,$run,$reply);return;
        }
        if($run['state']==='preparing')throw new \RuntimeException('Read the existing preparation; never repeat its POST');
        if(in_array($run['state'],['prepared','protecting'],true)){
            $state=$this->protection()->before($run['operation']);$this->runSave($run['id'],['state'=>'protecting']);
            if($state!=='ready'){if(!in_array($state,['backup_reserved','backup_waiting'],true))throw new \RuntimeException('Automatic backup requires review');return;}
            $approval=$updater->approvalHash($run['operation']);$this->db->transactionStart(true);
            try{$ids=(new Jobs($this->db,$this->vault,$this->user))->enqueue([$site],'automatic_update',['operation'=>$run['operation'],'review_hash'=>$approval,'automatic_revision'=>$run['consent_revision'],'policy_epoch'=>(int)$p['epoch']],time(),true);$this->runSave($run['id'],['state'=>'queued','approval_hash'=>$approval,'job'=>$ids[0]]);$this->db->transactionCommit(true);}catch(\Throwable $e){$this->db->transactionRollback(true);throw $e;}return;
        }
        if($run['state']==='queued'){
            $state=$this->db->setQuery('SELECT state FROM #__nwm_jobs WHERE id='.(int)$run['job'])->loadResult();
            if($state==='complete'){$this->runSave($run['id'],['state'=>'complete']);return;}
            if(!in_array($state,['pending','postchecking'],true))throw new \RuntimeException('Automatic job requires review');
            $op=$this->db->setQuery('SELECT status FROM #__nwm_update_operations WHERE operation='.$this->db->quote($run['operation']))->loadResult();
            if($state==='postchecking'&&$op==='updated'){
                $budget=$this->deadline?max(100,(int)(($this->deadline-hrtime(true))/1000000)):10000;
                $result=$this->protection()->after($run['operation'],true,false,min(10000,$budget));
                if($result!=='passed'&&time()>(int)$run['created_at']+14400)throw new \RuntimeException('Automatic pages require review');
            }return;
        }throw new \RuntimeException('Automatic period requires review');
    }
    private function ingest(array $p,array $run,array $reply):void{
        $review=UpdateReview::validate($reply);$offer=json_decode($run['offer'],true);$expected=null;
        foreach($p['consent']['extensions'] as $item)if($item['id']===$offer['extension_id'])$expected=$item;
        if(!$expected||$review['plan']['extension_id']!==$offer['extension_id']||$review['plan']['from']!==$offer['from']||$review['plan']['to']!==$offer['to']
            ||$review['review']['identity']!==array_intersect_key($expected,array_flip(['type','element','folder','client_id'])))throw new \RuntimeException('Automatic plan differs');
        $updater=$this->updater();$existing=$updater->recent((int)$p['site'],$run['operation']);
        if(!$existing){$updater->begin((int)$p['site'],$run['operation'],true);$existing=[['status'=>'ready']];}
        if($existing[0]['status']==='ready'){
            if(!($updater->preparedResponse($run['operation'],$review)['ok']??false))throw new \RuntimeException('Automatic review unavailable');
        }elseif($existing[0]['status']!=='prepared'||UpdateReview::validate($existing[0])!==$review)throw new \RuntimeException('Automatic review differs');
        $this->runSave($run['id'],['state'=>'prepared']);
    }
    /** An explicit review only reads the same operation. It never repeats begin/prepare/install. */
    public function reconcile(int $site,string $runId,bool $confirmed):void{
        $this->locked(function()use($site,$runId,$confirmed){
            $p=$this->get($site);$run=$this->liveRun($site);if(!$confirmed||!$run||$run['id']!==$runId)throw new \RuntimeException('Period changed');
            if(!(int)$run['job']){
                try{$status=$this->call($site,'automatic_status');$last=$status['last']??null;
                    if(is_array($last)&&($last['period']??'')===$run['period']&&($last['outcome']??'')==='cancelled'){$this->runSave($run['id'],['state'=>'cancelled']);return;}
                }catch(\Throwable){}
            }
            if($run['state']==='preparing'){
                $updater=$this->updater();if(!$updater->recent($site,$run['operation']))$updater->begin($site,$run['operation'],true);
                $reply=$updater->run($run['operation'],false,false,true);if(!($reply['ok']??false))throw new \RuntimeException('Preparation unavailable');
                if(($reply['receipt']['status']??'')==='cancelled'){$this->runSave($run['id'],['state'=>'cancelled']);return;}$this->ingest($p,$run,$reply['receipt']);return;
            }
            if($run['operation']==='')throw new \RuntimeException('Inspect the local window first');
            $result=$this->updater()->run($run['operation']);$state=$result['receipt']['status']??'';
            if(($result['ok']??false)&&$state==='updated'&&($result['post_checks']??'')!=='passed'){$this->protection()->after($run['operation'],true);return;}
            if(($result['ok']??false)&&($state==='cancelled'||($state==='updated'&&($result['post_checks']??'')==='passed'))){
                $terminal=$state==='cancelled'?'cancelled':'complete';$this->runSave($run['id'],['state'=>$terminal]);
                if((int)$run['job'])$this->db->setQuery('UPDATE #__nwm_jobs SET state='.$this->db->quote($terminal).',updated_at='.time().' WHERE id='.(int)$run['job']." AND state IN ('uncertain','postchecking','paused')")->execute();return;
            }throw new \RuntimeException('Result not yet verified');
        });
    }
}
