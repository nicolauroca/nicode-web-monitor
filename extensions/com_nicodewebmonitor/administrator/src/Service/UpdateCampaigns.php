<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;

/** Fixed offers, separate reviewed plans and one in-flight job. Never a blanket version approval. */
final class UpdateCampaigns
{
    public function __construct(private DatabaseInterface $db,private CredentialVault $vault,private User $user,private ?\Closure $request=null,private ?\Closure $updaterFactory=null,private ?ControlClient $client=null){}
    private function permit():void{
        if($this->user->guest||$this->user->block||!$this->user->authorise('core.manage','com_nicodewebmonitor')||!$this->user->authorise('nwm.update','com_nicodewebmonitor'))throw new \RuntimeException('Access denied',403);
    }
    private function updater():UpdateCoordinator{return $this->updaterFactory?($this->updaterFactory)($this->user):new UpdateCoordinator($this->db,$this->vault,$this->user);}
    private function lock(\Closure $action):mixed{
        $this->permit();if(!DurableDispatch::ready($this->db))throw new \RuntimeException('Autocommit required');
        $key=$this->db->quote('nwm-update-campaigns:'.substr(hash('sha256',$this->db->getPrefix().JPATH_ROOT),0,36));
        if(!(int)$this->db->setQuery('SELECT GET_LOCK('.$key.',0)')->loadResult())throw new \RuntimeException('Campaign busy');
        try{return $action();}finally{$this->db->setQuery('SELECT RELEASE_LOCK('.$key.')')->loadResult();}
    }
    public function candidates():array{
        $this->permit();$registry=new SiteRegistry($this->db,$this->vault,$this->user);$result=[];
        foreach($registry->all() as $site){
            if(!SiteAccess::allows($this->user,(int)$site['id'],'nwm.update'))continue;
            $observation=$registry->latest((int)$site['id']);$catalog=UpdateCatalog::read($observation);
            if(!in_array($catalog['state'],['observed','stale'],true))continue;
            foreach([$catalog['observed_at'],$observation['received_at']??null] as $at){$stamp=is_string($at)?strtotime($at):false;if($stamp===false||$stamp<time()-86400||$stamp>time()+60)continue 2;}
            foreach($catalog['items'] as $offer){
                if($offer['core']||$offer['state']!=='detected')continue;
                $item=['site'=>(int)$site['id'],'site_identity'=>$site['site_id'],'extension_id'=>$offer['id'],'type'=>$offer['type'],'element'=>$offer['element'],'from'=>$offer['from'],'to'=>$offer['to']];
                $item['key']=DeploymentPlan::hash($item);$item['label']=$site['label'];$item['name']=$offer['name'];$result[]=$item;
                if(count($result)>=1000)return $result;
            }
        }return $result;
    }
    public function create(array $keys,bool $confirmed):string{
        return $this->lock(function()use($keys,$confirmed){
            if(!$confirmed||!array_is_list($keys)||!$keys||count($keys)>100||count(array_unique($keys,SORT_REGULAR))!==count($keys))throw new \InvalidArgumentException('Choose one to one hundred offers');
            foreach($keys as $key)if(!is_string($key)||!preg_match('/^[a-f0-9]{64}$/D',$key))throw new \InvalidArgumentException('Invalid selection');
            $candidates=array_column($this->candidates(),null,'key');$selection=[];
            foreach($keys as $key){if(!isset($candidates[$key]))throw new \RuntimeException('Selection changed');$selection[]=$candidates[$key];}
            if((int)$this->db->setQuery('SELECT COUNT(*) FROM #__nwm_update_campaigns WHERE actor='.(int)$this->user->id." AND state NOT IN ('complete','cancelled')")->loadResult()>=10)throw new \RuntimeException('Active campaign limit');
            $ids=array_unique(array_column($selection,'site'));
            if($this->db->setQuery("SELECT t.id FROM #__nwm_update_targets t JOIN #__nwm_update_campaigns c ON c.id=t.campaign LEFT JOIN #__nwm_jobs j ON j.id=t.job LEFT JOIN #__nwm_update_operations o ON o.operation=t.operation LEFT JOIN #__nwm_operation_protection p ON p.kind='update' AND p.operation=t.operation WHERE t.site IN (".implode(',',$ids).") AND ((c.state NOT IN ('complete','cancelled') AND t.state<>'excluded') OR o.status IN ('uncertain','queued') OR j.state IN ('uncertain','postchecking','provider_started') OR (o.status='updated' AND p.state<>'passed'))",0,1)->loadResult())throw new \RuntimeException('Site already in an active campaign');
            $id=bin2hex(random_bytes(16));$this->db->transactionStart(true);
            try{
                $record=(object)['id'=>$id,'actor'=>(int)$this->user->id,'state'=>'preparing','created_at'=>time(),'updated_at'=>time()];$this->db->insertObject('#__nwm_update_campaigns',$record);
                foreach($selection as $item){$row=(object)['campaign'=>$id,'site'=>$item['site'],'site_identity'=>$item['site_identity'],'selection'=>json_encode($item,JSON_THROW_ON_ERROR),'state'=>'pending'];$this->db->insertObject('#__nwm_update_targets',$row);}
                $this->db->transactionCommit(true);
            }catch(\Throwable $error){$this->db->transactionRollback(true);throw $error;}return $id;
        });
    }
    public function createAll(string $query,bool $confirmed):string{
        $query=mb_substr($query,0,120);$offers=array_filter($this->candidates(),static fn($offer)=>$query===''||mb_stripos($offer['label'].' '.$offer['name'].' '.$offer['element'],$query)!==false);
        return $this->create(array_column($offers,'key'),$confirmed);
    }
    public function recent():array{
        $this->permit();$rows=$this->db->setQuery('SELECT id,actor,state,created_at,updated_at FROM #__nwm_update_campaigns ORDER BY updated_at DESC,id',0,100)->loadAssocList();$visible=[];
        foreach($rows as $row){try{$this->get($row['id']);$visible[]=$row;}catch(\Throwable){}}return $visible;
    }
    public function get(string $id):array{
        $this->permit();if(!preg_match('/^[a-f0-9]{32}$/D',$id))throw new \RuntimeException('Campaign unavailable',403);
        $row=$this->db->setQuery('SELECT * FROM #__nwm_update_campaigns WHERE id='.$this->db->quote($id))->loadAssoc();
        if(!$row||((int)$row['actor']!==(int)$this->user->id&&!$this->user->authorise('core.admin','com_nicodewebmonitor')))throw new \RuntimeException('Campaign unavailable',403);
        $row['targets']=$this->db->setQuery('SELECT * FROM #__nwm_update_targets WHERE campaign='.$this->db->quote($id).' ORDER BY id',0,100)->loadAssocList();
        foreach($row['targets'] as &$target){SiteAccess::permit($this->user,(int)$target['site'],'nwm.update');$target['offer']=json_decode($target['selection'],true,16,JSON_THROW_ON_ERROR);unset($target['selection']);}unset($target);
        $row['revision']=DeploymentPlan::hash(['id'=>$id,'state'=>$row['state'],'epoch'=>$row['epoch'],'targets'=>array_map(static fn($target)=>array_intersect_key($target,array_flip(['id','state','operation','approval_hash','job'])),$row['targets'])]);
        return $row;
    }
    private function target(string $campaign,int $id):array{
        $batch=$this->get($campaign);foreach($batch['targets'] as $target)if((int)$target['id']===$id)return [$batch,$target];throw new \RuntimeException('Target unavailable',403);
    }
    private function saveTarget(int $id,array $fields):void{
        if(array_diff(array_keys($fields),['state','operation','approval_hash','job','detail','selection']))throw new \LogicException('Invalid fields');
        $sets=[];foreach($fields as $key=>$value)$sets[]=$this->db->quoteName($key).'='.$this->db->quote((string)$value);
        $this->db->setQuery('UPDATE #__nwm_update_targets SET '.implode(',',$sets).' WHERE id='.$id)->execute();
    }
    private function state(string $id,string $state):void{$this->db->setQuery('UPDATE #__nwm_update_campaigns SET state='.$this->db->quote($state).',epoch=epoch+1,updated_at='.time().' WHERE id='.$this->db->quote($id))->execute();}
    private function identity(array $target,bool $write=true):void{
        if($this->db->setQuery('SELECT site_id FROM #__nwm_sites WHERE id='.(int)$target['site'])->loadResult()!==$target['site_identity'])throw new \RuntimeException('Site enrollment changed');
        if($write)(new GuidedMaintenance($this->db,$this->vault,$this->user))->ready((int)$target['site'],'updates');
    }
    private function unresolved(int $site):void{
        if($this->db->setQuery("SELECT o.operation FROM #__nwm_update_operations o LEFT JOIN #__nwm_operation_protection p ON p.kind='update' AND p.operation=o.operation WHERE o.site=".$site." AND (o.status IN ('uncertain','queued') OR (o.status='updated' AND p.state<>'passed'))",0,1)->loadResult())throw new \RuntimeException('Resolve the current result first');
    }
    private function releaseReservation(array $target):void{
        if($target['operation']==='')return;
        $status=$this->db->setQuery('SELECT status FROM #__nwm_update_operations WHERE operation='.$this->db->quote($target['operation']))->loadResult();
        if(in_array($status,['ready','prepared'],true))(new ProtectedUpdate($this->db,$this->vault,$this->user,'update'))->cancelReservation($target['operation']);
    }
    /** One preparation or one read of a previously unconfirmed preparation; never installation. */
    public function prepare(string $id,int $targetId,bool $confirmed):void{
        $this->lock(function()use($id,$targetId,$confirmed){
            [$batch,$target]=$this->target($id,$targetId);
            if(!$confirmed||!in_array($batch['state'],['preparing','preparing_auto'],true)||!in_array($target['state'],['pending','preparing','prepared'],true))throw new \RuntimeException('Preparation confirmation required');
            $this->identity($target);$updater=$this->updater();$operation=$target['operation'];$preparedReply=null;
            try{
                if($operation===''){
                    if($target['state']==='preparing'){
                        $found=$updater->discover((int)$target['site']);if(!($found['ok']??false)||($found['truncated']??false))throw new \RuntimeException('Preparation discovery incomplete');
                        $offer=['id'=>(int)$target['offer']['extension_id'],'core'=>false,'state'=>'detected']+$target['offer'];
                        $matches=array_values(array_filter($found['items'],static fn($item)=>UpdateCatalog::matches($offer,$item)));
                        if(count($matches)!==1)throw new \RuntimeException('Preparation requires local review');$operation=$matches[0]['operation'];
                    }else{
                        $this->saveTarget((int)$target['id'],['state'=>'preparing','detail'=>'']);
                        $fields=['extension_id'=>(int)$target['offer']['extension_id'],'from'=>$target['offer']['from'],'to'=>$target['offer']['to']];
                        $reply=$this->request?($this->request)((int)$target['site'],'prepare_update',$fields,true):(new GuidedMaintenance($this->db,$this->vault,$this->user,$this->client,providerBudgetMs:15000))->call((int)$target['site'],'updates','prepare_update',$fields,true,true);
                        $operation=$reply['operation']??'';if(!is_string($operation)||!preg_match('/^[a-z0-9-]{8,64}$/D',$operation))throw new \RuntimeException('Preparation not confirmed');
                        $preparedReply=UpdateReview::validate($reply);
                    }
                    if($this->db->setQuery('SELECT id FROM #__nwm_update_targets WHERE operation='.$this->db->quote($operation).' AND id<>'.(int)$target['id'],0,1)->loadResult())throw new \RuntimeException('Preparation already selected');
                    $this->saveTarget((int)$target['id'],['operation'=>$operation]);
                }
                if(!$updater->recent((int)$target['site'],$operation))$updater->begin((int)$target['site'],$operation,true);
                $result=$preparedReply!==null?$updater->preparedResponse($operation,$preparedReply):$updater->run($operation,false,false,true);if(!($result['ok']??false))throw new \RuntimeException('Prepared review unavailable');
                $review=UpdateReview::validate($result['receipt']);
                if(!UpdateCatalog::matches(['id'=>(int)$target['offer']['extension_id'],'core'=>false,'state'=>'detected']+$target['offer'],$review))throw new \RuntimeException('Prepared offer differs');
                $this->saveTarget((int)$target['id'],['state'=>'prepared','approval_hash'=>$updater->approvalHash($operation),'detail'=>'']);
            }catch(\Throwable $error){$this->saveTarget((int)$target['id'],['detail'=>'preparation_requires_review']);throw $error;}
        });
    }
    public function exclude(string $id,int $targetId,string $revision,bool $confirmed):void{
        $this->lock(function()use($id,$targetId,$revision,$confirmed){[$batch,$target]=$this->target($id,$targetId);if(!$confirmed||$batch['state']!=='preparing'||!hash_equals($batch['revision'],$revision))throw new \RuntimeException('Selection changed');$this->releaseReservation($target);$this->saveTarget($targetId,['state'=>'excluded']);$this->state($id,'preparing');});
    }
    public function reset(string $id,int $targetId,string $revision,bool $confirmed):void{
        $this->lock(function()use($id,$targetId,$revision,$confirmed){
            [$batch,$target]=$this->target($id,$targetId);
            if(!$confirmed||$batch['state']!=='preparing'||!hash_equals($batch['revision'],$revision)||(int)$target['job']||!in_array($target['state'],['preparing','prepared'],true))throw new \RuntimeException('Fresh preparation unavailable');
            if($target['operation']!==''){
                $status=$this->db->setQuery('SELECT status FROM #__nwm_update_operations WHERE operation='.$this->db->quote($target['operation']))->loadResult();
                if(!in_array($status,['ready','prepared'],true))throw new \RuntimeException('Reconcile existing effects first');
                (new ProtectedUpdate($this->db,$this->vault,$this->user,'update'))->cancelReservation($target['operation']);
            }else{
                $found=$this->updater()->discover((int)$target['site']);if(!($found['ok']??false)||($found['truncated']??false))throw new \RuntimeException('Preparation discovery incomplete');
                $offer=['id'=>(int)$target['offer']['extension_id'],'core'=>false,'state'=>'detected']+$target['offer'];
                if(array_filter($found['items'],static fn($item)=>UpdateCatalog::matches($offer,$item)))throw new \RuntimeException('Review the discovered preparation first');
            }
            $this->saveTarget($targetId,['state'=>'pending','operation'=>'','approval_hash'=>'','detail'=>'']);$this->state($id,'preparing');
        });
    }
    /** Explicitly replace an unsent selection with the unique live provider offer. Approval is invalidated. */
    public function refresh(string $id,int $targetId,string $revision,bool $confirmed):void{
        $this->lock(function()use($id,$targetId,$revision,$confirmed){
            [$batch,$target]=$this->target($id,$targetId);
            if(!$confirmed||$batch['state']!=='preparing'||!hash_equals($batch['revision'],$revision)||(int)$target['job']||!in_array($target['state'],['pending','preparing','prepared'],true))throw new \RuntimeException('Selection changed');
            $this->identity($target);$this->unresolved((int)$target['site']);
            if($target['operation']!==''){
                $status=$this->db->setQuery('SELECT status FROM #__nwm_update_operations WHERE operation='.$this->db->quote($target['operation']))->loadResult();if(!in_array($status,['ready','prepared'],true))throw new \RuntimeException('Resolve the current result first');
            }
            $fields=['extension_id'=>(int)$target['offer']['extension_id']];
            // A failed fresh lookup must not leave the old batch approval reusable.
            $this->saveTarget($targetId,['state'=>'pending','approval_hash'=>'']);$this->state($id,'preparing');
            $reply=$this->request?($this->request)((int)$target['site'],'offers',$fields,false):(new GuidedMaintenance($this->db,$this->vault,$this->user,$this->client,providerBudgetMs:15000))->call((int)$target['site'],'updates','offers',$fields);
            $items=$reply['items']??null;if(!is_array($items)||!array_is_list($items)||count($items)>1000)throw new \RuntimeException('Invalid provider offers');
            $valid=[];foreach($items as $item){if(!is_array($item)||($item['extension_id']??null)!==$fields['extension_id']||!is_string($item['from']??null)||!is_string($item['to']??null)||!preg_match('/^[0-9][a-zA-Z0-9.+_-]{0,79}$/D',$item['from'])||!preg_match('/^[0-9]+(?:\.[0-9]+){1,3}$/D',$item['to'])||strlen($item['to'])>64||!version_compare($item['to'],$item['from'],'>')||!in_array($item['hash_algorithm']??'',['sha256','sha384','sha512'],true))continue;$valid[]=$item;}
            if(!$valid)throw new \RuntimeException('Compatible provider offer required');usort($valid,static fn($a,$b)=>version_compare($b['to'],$a['to']));
            if(count(array_filter($valid,static fn($item)=>$item['to']===$valid[0]['to']))!==1)throw new \RuntimeException('Provider offer ambiguous');
            $this->releaseReservation($target);$offer=$target['offer'];$offer['from']=$valid[0]['from'];$offer['to']=$valid[0]['to'];
            $offer['key']=DeploymentPlan::hash(array_intersect_key($offer,array_flip(['site','site_identity','extension_id','type','element','from','to'])));
            $this->saveTarget($targetId,['selection'=>json_encode($offer,JSON_THROW_ON_ERROR),'state'=>'pending','operation'=>'','approval_hash'=>'','detail'=>'']);$this->state($id,'preparing');
        });
    }
    public function approve(string $id,string $revision,bool $confirmed):void{
        $this->lock(function()use($id,$revision,$confirmed){
            $batch=$this->get($id);if(!$confirmed||$batch['state']!=='preparing'||!hash_equals($batch['revision'],$revision))throw new \RuntimeException('Review confirmation required');
            $seen=[];$count=0;
            foreach($batch['targets'] as $target){
                if(in_array($target['state'],['excluded','complete'],true))continue;if($target['state']!=='prepared')throw new \RuntimeException('All selected offers require review');
                $this->identity($target);$this->unresolved((int)$target['site']);$updater=$this->updater();if(!hash_equals($target['approval_hash'],$updater->approvalHash($target['operation'])))throw new \RuntimeException('Approved plan changed');
                (new ProtectedUpdate($this->db,$this->vault,$this->user,'update'))->preflight($target['operation'],$target['approval_hash']);
                $review=$updater->recent((int)$target['site'],$target['operation'])[0];
                foreach([$review['review']['identity'],...array_column($review['review']['targets'],'identity')] as $identity){$key=$target['site'].':'.json_encode($identity,JSON_THROW_ON_ERROR);if(isset($seen[$key]))throw new \RuntimeException('Overlapping packages require separate campaigns');$seen[$key]=true;}$count++;
            }
            if(!$count)throw new \RuntimeException('No selected offers');$this->state($id,'pilot');
        });
    }
    public function change(string $id,string $revision,string $action,bool $confirmed):void{
        $this->lock(function()use($id,$revision,$action,$confirmed){
            $batch=$this->get($id);if(!$confirmed||!hash_equals($batch['revision'],$revision))throw new \RuntimeException('Campaign changed');
            if($action==='prepare'&&$batch['state']==='preparing')$this->state($id,'preparing_auto');
            elseif($action==='pause'&&in_array($batch['state'],['pilot','running','preparing_auto'],true)){
                foreach($batch['targets'] as $target)if((int)$target['job']>0){try{(new Jobs($this->db,$this->vault,$this->user))->change((int)$target['job'],'paused');}catch(\Throwable){}}
                $this->state($id,$batch['state']==='preparing_auto'?'preparing':'paused');
            }
            elseif($action==='continue'&&in_array($batch['state'],['pilot_review','paused'],true)){
                foreach($batch['targets'] as $target){
                    if(in_array($target['state'],['complete','excluded','prepared'],true))continue;
                    $job=$this->db->setQuery('SELECT state FROM #__nwm_jobs WHERE id='.(int)$target['job'])->loadResult();
                    if($target['state']!=='queued'||$job!=='paused')throw new \RuntimeException('Resolve the current result first');
                    (new ProtectedUpdate($this->db,$this->vault,$this->user,'update'))->preflight($target['operation'],$target['approval_hash']);
                }
                foreach($batch['targets'] as $target)if($target['state']==='queued')(new Jobs($this->db,$this->vault,$this->user))->change((int)$target['job'],'pending');
                $hasPilot=(bool)array_filter($batch['targets'],static fn($t)=>$t['state']==='complete');$this->state($id,$hasPilot?'running':'pilot');
            }elseif($action==='review'&&$batch['state']==='paused'){
                foreach($batch['targets'] as $target){
                    if(in_array($target['state'],['complete','excluded'],true))continue;
                    if((int)$target['job']){
                        $job=$this->db->setQuery('SELECT state FROM #__nwm_jobs WHERE id='.(int)$target['job'])->loadResult();
                        $status=$this->db->setQuery('SELECT status FROM #__nwm_update_operations WHERE operation='.$this->db->quote($target['operation']))->loadResult();
                        if(!in_array($job,['pending','paused','cancelled'],true)||!in_array($status,['ready','prepared','cancelled'],true))throw new \RuntimeException('Reconcile the dispatched operation first');
                    }
                }
                foreach($batch['targets'] as $target){
                    if(in_array($target['state'],['complete','excluded'],true))continue;
                    if((int)$target['job']){try{(new Jobs($this->db,$this->vault,$this->user))->change((int)$target['job'],'cancelled');}catch(\Throwable){if($this->db->setQuery('SELECT state FROM #__nwm_jobs WHERE id='.(int)$target['job'])->loadResult()!=='cancelled')throw new \RuntimeException('Job started during review');}}
                    $status=$target['operation']===''?'':$this->db->setQuery('SELECT status FROM #__nwm_update_operations WHERE operation='.$this->db->quote($target['operation']))->loadResult();
                    $this->saveTarget((int)$target['id'],['job'=>0,'state'=>$target['operation']===''||$status==='cancelled'?'pending':'prepared',...($status==='cancelled'?['operation'=>'','approval_hash'=>'']:[])]);
                }$this->state($id,'preparing');
            }elseif($action==='cancel'&&!in_array($batch['state'],['complete','cancelled'],true)){
                foreach($batch['targets'] as $target)if((int)$target['job']>0){
                    try{(new Jobs($this->db,$this->vault,$this->user))->change((int)$target['job'],'cancelled');$this->saveTarget((int)$target['id'],['state'=>'cancelled']);}
                    catch(\Throwable){
                        try{if($this->db->setQuery('SELECT status FROM #__nwm_update_operations WHERE operation='.$this->db->quote($target['operation']))->loadResult()==='queued'){$this->updater()->cancelLocal($target['operation'],true);$this->saveTarget((int)$target['id'],['state'=>'cancelled']);}}catch(\Throwable){}
                    }
                }
                foreach($batch['targets'] as $target){try{$this->releaseReservation($target);}catch(\Throwable){$this->saveTarget((int)$target['id'],['detail'=>'backup_requires_review']);}}
                $this->state($id,'cancelled');
            }else throw new \RuntimeException('Action unavailable');
        });
    }
    /** Explicit read reconciliation; never calls run(..., advance=true). */
    public function reconcile(string $id,int $targetId,bool $confirmed):void{
        $this->lock(function()use($id,$targetId,$confirmed){
            [$batch,$target]=$this->target($id,$targetId);if(!$confirmed||!(int)$target['job']||!in_array($target['state'],['queued','uncertain'],true))throw new \RuntimeException('Reconciliation unavailable');
            $this->identity($target,false);$result=$this->updater()->run($target['operation']);
            if(($result['ok']??false)&&($result['receipt']['status']??'')==='updated'&&($result['post_checks']??'')==='passed'){
                $this->db->setQuery("UPDATE #__nwm_jobs SET state='complete',updated_at=".time().' WHERE id='.(int)$target['job']." AND kind='update' AND state IN ('uncertain','postchecking')")->execute();$this->saveTarget($targetId,['state'=>'complete','detail'=>'']);
            }elseif(($result['ok']??false)&&($result['receipt']['status']??'')==='cancelled'){
                $this->db->setQuery("UPDATE #__nwm_jobs SET state='cancelled',updated_at=".time().' WHERE id='.(int)$target['job']." AND kind='update' AND state IN ('uncertain','postchecking')")->execute();$this->saveTarget($targetId,['state'=>'cancelled','detail'=>'']);
            }else throw new \RuntimeException('Result not yet verified');
        });
    }
    /** Scheduling only. Jobs owns installation and its server lock; one item per tick. */
    public function tick():array{
        return $this->lock(function(){
            if(!$this->user->authorise('core.admin','com_nicodewebmonitor'))throw new \RuntimeException('Task owner unavailable');
            $rows=$this->db->setQuery("SELECT id,actor FROM #__nwm_update_campaigns WHERE state IN ('preparing_auto','pilot','running') ORDER BY updated_at,id",0,100)->loadAssocList();
            foreach($rows as $row){
                $actor=new User((int)$row['actor']);$service=new self($this->db,$this->vault,$actor,$this->request,$this->updaterFactory,$this->client);
                try{$batch=$service->get($row['id']);}catch(\Throwable){$this->state($row['id'],'paused');continue;}
                $this->db->setQuery('UPDATE #__nwm_update_campaigns SET updated_at='.time().' WHERE id='.$this->db->quote($row['id']))->execute();
                $targets=array_values(array_filter($batch['targets'],static fn($t)=>$t['state']!=='excluded'));
                if($batch['state']==='preparing_auto'){
                    foreach($targets as $target){
                        if(in_array($target['state'],['prepared','complete'],true))continue;
                        if($target['state']!=='pending'){$this->state($row['id'],'preparing');return ['status'=>'preparation_requires_review','processed'=>0];}
                        try{$service->prepare($row['id'],(int)$target['id'],true);return ['status'=>'prepared','processed'=>1];}
                        catch(\Throwable){$this->state($row['id'],'preparing');return ['status'=>'preparation_requires_review','processed'=>0];}
                    }$this->state($row['id'],'preparing');return ['status'=>'ready_for_review','processed'=>1];
                }
                foreach($targets as $target){
                    if($target['state']==='complete')continue;
                    if((int)$target['job']>0){
                        $job=$this->db->setQuery('SELECT state FROM #__nwm_jobs WHERE id='.(int)$target['job'])->loadResult();
                        if($job==='complete'){$this->saveTarget((int)$target['id'],['state'=>'complete']);if($batch['state']==='pilot'){$this->state($row['id'],'pilot_review');return ['status'=>'progress','processed'=>1];}continue;}
                        if(!in_array($job,['pending','postchecking'],true)){$this->saveTarget((int)$target['id'],['state'=>$job==='uncertain'?'uncertain':'blocked','detail'=>'job_requires_review']);$this->state($row['id'],'paused');}
                        return ['status'=>'waiting','processed'=>0];
                    }
                    try{
                        if($target['state']!=='prepared')throw new \RuntimeException('Target not prepared');$service->identity($target);$service->unresolved((int)$target['site']);
                        $this->db->transactionStart(true);
                        try{$ids=(new Jobs($this->db,$this->vault,$actor))->enqueue([(int)$target['site']],'update',['operation'=>$target['operation'],'review_hash'=>$target['approval_hash']],time(),true);$this->saveTarget((int)$target['id'],['job'=>$ids[0],'state'=>'queued']);$this->db->transactionCommit(true);}catch(\Throwable $error){$this->db->transactionRollback(true);throw $error;}
                    }catch(\Throwable){$this->state($row['id'],'paused');return ['status'=>'blocked','processed'=>0];}
                    return ['status'=>'queued','processed'=>1];
                }$this->state($row['id'],'complete');return ['status'=>'complete','processed'=>1];
            }return ['status'=>'idle','processed'=>0];
        });
    }
}
