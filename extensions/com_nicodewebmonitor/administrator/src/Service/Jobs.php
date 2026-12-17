<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\CMS\User\User;use Joomla\Database\DatabaseInterface;
/** Fixed tasks, actor permissions rechecked at execution, per-server lock and durable uncertainty. */
final class Jobs
{
    private const MAP=['inventory'=>'nwm.monitor','cache'=>'nwm.actions','backup'=>'nwm.backup','update'=>'nwm.update','automatic_update'=>'nwm.autoupdate','lifecycle'=>'nwm.lifecycle'];
    public function __construct(private DatabaseInterface $db,private CredentialVault $vault,private User $user,private ?\Closure $execute=null,private ?ControlClient $control=null,private ?\Closure $backupRequest=null,private ?\Closure $updateFactory=null,private ?\Closure $lifecycleFactory=null){}
    public function enqueue(array $sites,string $kind,array $payload,int $when,bool $confirmed):array{
        $acl=self::MAP[$kind]??throw new \InvalidArgumentException();if(!$confirmed||!$sites||count($sites)>20||$when<time()-60||$when>time()+604800)throw new \InvalidArgumentException('Invalid job confirmation');
        $sites=array_values(array_unique(array_map('intval',$sites)));foreach($sites as $site)SiteAccess::permit($this->user,$site,$acl);
        if(count($this->db->setQuery('SELECT id FROM #__nwm_sites WHERE id IN ('.implode(',',$sites).')')->loadColumn())!==count($sites))throw new \InvalidArgumentException('Site missing');
        if($kind==='backup'&&(!is_int($payload['profile']??null)||$payload['profile']<1)||in_array($kind,['update','automatic_update'],true)&&(!preg_match('/^[a-z0-9-]{8,64}$/D',$payload['operation']??'')||!preg_match('/^[a-f0-9]{64}$/D',$payload['review_hash']??'')))throw new \InvalidArgumentException('Invalid job payload');
        $payload=match($kind){'inventory','cache'=>[],'backup'=>['profile'=>$payload['profile']],'update'=>array_intersect_key($payload,array_flip(['operation','review_hash'])),'automatic_update'=>array_intersect_key($payload,array_flip(['operation','review_hash','automatic_revision','policy_epoch'])),'lifecycle'=>array_intersect_key($payload,array_flip(['operation','review_hash']))};
        if(in_array($kind,['update','automatic_update'],true)){
            if(count($sites)!==1)throw new \InvalidArgumentException('Each update needs its own plan');
            $op=$this->db->setQuery('SELECT site,status,receipt FROM #__nwm_update_operations WHERE operation='.$this->db->quote($payload['operation']))->loadAssoc();$review=json_decode($op['receipt']??'{}',true);
            if(!$op||(int)$op['site']!==$sites[0]||$op['status']!=='prepared'||!hash_equals((new UpdateCoordinator($this->db,$this->vault,$this->user))->approvalHash($payload['operation']),$payload['review_hash']))throw new \InvalidArgumentException('Update plan differs');
            (new ProtectedUpdate($this->db,$this->vault,$this->user,'update'))->preflight($payload['operation'],$payload['review_hash']);
        }
        if($kind==='automatic_update'){SiteAccess::permit($this->user,$sites[0],'nwm.update');if(!preg_match('/^[a-f0-9]{32}$/D',$payload['automatic_revision']??'')||!is_int($payload['policy_epoch']??null))throw new \InvalidArgumentException('Invalid automatic approval');}
        if($kind==='lifecycle'){if(count($sites)!==1||!preg_match('/^lifecycle-[a-f0-9]{32}$/D',$payload['operation']??'')||!preg_match('/^[a-f0-9]{64}$/D',$payload['review_hash']??''))throw new \InvalidArgumentException('Invalid lifecycle job');$service=new LifecycleCoordinator($this->db,$this->vault,$this->user);if((int)$service->view($payload['operation'])['operation']['site']!==$sites[0])throw new \RuntimeException('Lifecycle site differs');$service->preflight($payload['operation'],$payload['review_hash']);}
        $ids=[];$this->db->transactionStart(true);try{
            foreach($sites as $site){$row=(object)['site'=>$site,'actor'=>(int)$this->user->id,'kind'=>$kind,'payload'=>json_encode($payload,JSON_THROW_ON_ERROR),'state'=>'pending','scheduled_at'=>$when,'updated_at'=>time()];$this->db->insertObject('#__nwm_jobs',$row,'id');$ids[]=(int)$row->id;}
            $this->db->transactionCommit(true);return $ids;
        }catch(\Throwable $e){$this->db->transactionRollback(true);throw $e;}
    }
    public function change(int $job,string $state):void{
        if(!in_array($state,['cancelled','paused','pending'],true))throw new \InvalidArgumentException();$row=$this->db->setQuery('SELECT * FROM #__nwm_jobs WHERE id='.$job)->loadAssoc();if(!$row)throw new \RuntimeException('Job missing');
        SiteAccess::permit($this->user,(int)$row['site'],self::MAP[$row['kind']]);if((int)$row['actor']!==(int)$this->user->id&&!$this->user->authorise('core.admin','com_nicodewebmonitor'))throw new \RuntimeException('Access denied',403);
        $this->db->setQuery('UPDATE #__nwm_jobs SET state='.$this->db->quote($state).',updated_at='.time().' WHERE id='.$job." AND state IN ('pending','paused')")->execute();if(!$this->db->getAffectedRows())throw new \RuntimeException('Job already started');
    }
    public function recent(?string $apiKey=null):array{
        if($this->user->guest||!$this->user->authorise('core.manage','com_nicodewebmonitor'))throw new \RuntimeException('Access denied',403);
        $filter='';if($apiKey!==null){ManagementApi::id($apiKey);if(!$this->user->authorise('core.admin'))throw new \RuntimeException('Access denied',403);$filter=' JOIN #__nwm_api_jobs a ON a.job=j.id WHERE a.key_id='.$this->db->quote($apiKey);}
        $rows=$this->db->setQuery('SELECT j.id,j.site,j.actor,j.kind,j.state,j.scheduled_at,j.updated_at,j.payload,s.label FROM #__nwm_jobs j JOIN #__nwm_sites s ON s.id=j.site'.$filter.' ORDER BY j.id DESC')->loadAssocList();
        $rows=array_slice(array_values(array_filter($rows,fn($r)=>SiteAccess::allows($this->user,(int)$r['site']))),0,100);
        foreach($rows as &$row){$payload=json_decode($row['payload'],true);unset($row['payload']);if(in_array($row['kind'],['update','automatic_update','lifecycle'],true)&&preg_match('/^[a-z0-9-]{8,64}$/D',$payload['operation']??''))$row['operation']=$payload['operation'];}unset($row);return $rows;
    }
    /** Explicit read reconciliation releases a server reservation only on authoritative evidence. */
    public function reconcileUpdate(int $id,bool $confirmed):string{
        if(!$confirmed)throw new \RuntimeException('Confirmation required');
        $job=$this->db->setQuery('SELECT * FROM #__nwm_jobs WHERE id='.$id)->loadAssoc();
        if(!$job||!in_array($job['kind'],['update','automatic_update','lifecycle'],true)||!in_array($job['state'],['uncertain','postchecking'],true))throw new \RuntimeException('Read the existing update first');
        SiteAccess::permit($this->user,(int)$job['site'],self::MAP[$job['kind']]);if($job['kind']!=='lifecycle')SiteAccess::permit($this->user,(int)$job['site'],'nwm.update');
        if((int)$job['actor']!==(int)$this->user->id&&!$this->user->authorise('core.admin','com_nicodewebmonitor'))throw new \RuntimeException('Access denied',403);
        $payload=json_decode($job['payload'],true,16,JSON_THROW_ON_ERROR);$updater=$this->updateFactory?($this->updateFactory)($this->user):new UpdateCoordinator($this->db,$this->vault,$this->user);
        $lifecycle=$this->lifecycleFactory?($this->lifecycleFactory)($this->user):new LifecycleCoordinator($this->db,$this->vault,$this->user);
        $result=$job['kind']==='lifecycle'?$lifecycle->dispatch($payload['operation']):$updater->run($payload['operation']);if(!($result['ok']??false))throw new \RuntimeException('Result not yet verified');
        $state=match($result['receipt']['status']??''){
            'updated','complete'=>($result['post_checks']??'')==='passed'?'complete':'postchecking',
            'queued','verifying'=>'postchecking','cancelled'=>'cancelled',default=>'uncertain'};
        $this->db->setQuery('UPDATE #__nwm_jobs SET state='.$this->db->quote($state).',updated_at='.time().' WHERE id='.$id.' AND state='.$this->db->quote($job['state']))->execute();
        if($this->db->getAffectedRows())(new Audit($this->db))->record((int)$job['site'],$this->user,'job_reconciled',in_array($state,['complete','cancelled'],true)?'complete':'uncertain');
        return $state;
    }
    public function run():array{
        if($this->user->guest||$this->user->block||!$this->user->authorise('core.admin','com_nicodewebmonitor')||!DurableDispatch::ready($this->db))throw new \RuntimeException('Task owner unavailable');
        $rows=$this->db->setQuery("SELECT j.*,m.server_group FROM #__nwm_jobs j JOIN #__nwm_sites s ON s.id=j.site LEFT JOIN #__nwm_site_metadata m ON m.site=j.site WHERE (j.state IN ('pending','provider_started') OR (j.state='postchecking' AND j.kind IN ('update','automatic_update','lifecycle')) OR (j.state='uncertain' AND j.kind='backup' AND j.updated_at<".(time()-60).')) AND j.scheduled_at<='.time().' ORDER BY j.updated_at,j.scheduled_at,j.id',0,100)->loadAssocList();
        foreach($rows as $job){
            $site=(int)$job['site'];$actor=new User((int)$job['actor']);$kind=$job['kind'];
            if(!isset(self::MAP[$kind])||!SiteAccess::allows($actor,$site,self::MAP[$kind])||!SiteAccess::allows($this->user,$site)){
                // Revocation prevents new dispatch; it cannot erase an outstanding
                // installer/backup reservation whose outcome still needs a read.
                if($job['state']==='pending')$this->save((int)$job['id'],'revoked');
                continue;
            }
            if($job['state']!=='postchecking'&&!ApiKeys::queued($this->db,$job)){if($job['state']==='pending')$this->save((int)$job['id'],'revoked');continue;}
            $group=($job['server_group']??'')!==''?'server:'.$job['server_group']:'site:'.$site;$lock=$this->db->quote('nwm-job:'.substr(hash('sha256',$this->db->getPrefix().JPATH_ROOT.$group),0,40));
            if(!(int)$this->db->setQuery('SELECT GET_LOCK('.$lock.',0)')->loadResult())continue;
            try{
                if($job['state']==='pending'){
                    $sameGroup=($job['server_group']??'')!==''?'BINARY m.server_group=BINARY '.$this->db->quote($job['server_group']):'j.site='.$site;
                    if($this->db->setQuery("SELECT j.id FROM #__nwm_jobs j JOIN #__nwm_sites s ON s.id=j.site LEFT JOIN #__nwm_site_metadata m ON m.site=j.site WHERE j.id<>".(int)$job['id']." AND j.kind IN ('update','automatic_update','lifecycle','backup') AND j.state IN ('uncertain','postchecking','provider_started') AND ".$sameGroup,0,1)->loadResult())continue;
                }
                if($kind==='lifecycle'&&$job['state']==='pending'){try{(new LifecycleCoordinator($this->db,$this->vault,$actor))->preflight(json_decode($job['payload'],true)['operation'],json_decode($job['payload'],true)['review_hash']);}catch(\Throwable){$this->save((int)$job['id'],'paused');return ['status'=>'paused','processed'=>0];}}
                if($kind==='automatic_update'&&$job['state']!=='postchecking'){
                    try{AutomaticPolicies::assertJob($this->db,$actor,$job,json_decode($job['payload'],true,16,JSON_THROW_ON_ERROR));}
                    catch(\Throwable){$this->save((int)$job['id'],'paused');return ['status'=>'paused','processed'=>0];}
                }
                $this->db->setQuery("UPDATE #__nwm_jobs SET state='uncertain',updated_at=".time().' WHERE id='.(int)$job['id'].' AND state='.$this->db->quote($job['state']))->execute();if(!$this->db->getAffectedRows())continue;
                (new Audit($this->db))->record($site,$actor,'job_'.$kind,'requested');$payload=json_decode($job['payload'],true,16,JSON_THROW_ON_ERROR);$state='uncertain';
                try{
                    if($this->execute)$ok=($this->execute)($job,$actor)===true;
                    elseif($kind==='inventory')$ok=(new SiteRegistry($this->db,$this->vault,$actor))->inspect($site)['ok']??false;
                    elseif($kind==='cache')$ok=((new GuidedMaintenance($this->db,$this->vault,$actor,$this->control))->call($site,'actions','cache_clear',['groups'=>['com_content','com_modules','com_plugins','mod_menu','page']],true,true)['status']??'')==='complete';
                    elseif($kind==='lifecycle'){$service=$this->lifecycleFactory?($this->lifecycleFactory)($actor):new LifecycleCoordinator($this->db,$this->vault,$actor);$r=$service->dispatch($payload['operation'],$job['state']!=='postchecking',$job['state']==='postchecking'?null:$payload['review_hash']);$ok=$r['status']==='complete';$state=match($r['status']){'queued','verifying','postchecking'=>'postchecking','cancelled'=>'cancelled',default=>'uncertain'};}
                    elseif($kind==='backup'){
                        $provider=new ProviderBackups($this->db,$actor,new GuidedMaintenance($this->db,$this->vault,$actor,$this->control),$this->backupRequest);$op=$payload['provider_operation']??null;
                        if($job['state']==='uncertain'){
                            if(!is_string($op))throw new \RuntimeException('Read existing backup before any new effect');
                            $prior=$this->db->setQuery('SELECT status FROM #__nwm_provider_backups WHERE operation='.$this->db->quote($op).' AND site='.$site)->loadResult();
                            if($prior==='reserved')$provider->start($op,true);else $provider->step($op,false,false,-1);
                        }
                        elseif($op===null){
                            $this->db->transactionStart(true);try{$op=$provider->reserve($site,$payload['profile'],true);$payload['provider_operation']=$op;$this->db->setQuery('UPDATE #__nwm_jobs SET payload='.$this->db->quote(json_encode($payload)).' WHERE id='.(int)$job['id'])->execute();$this->db->transactionCommit(true);}catch(\Throwable $e){$this->db->transactionRollback(true);throw $e;}
                            $provider->start($op,true);
                        }
                        else{
                            $prior=$this->db->setQuery('SELECT status,step FROM #__nwm_provider_backups WHERE operation='.$this->db->quote($op).' AND site='.$site)->loadAssoc();if(!$prior)throw new \RuntimeException('Backup missing');
                            $provider->step($op,$prior['status']==='running',true,(int)$prior['step']);
                        }
                        $status=$this->db->setQuery('SELECT status FROM #__nwm_provider_backups WHERE operation='.$this->db->quote($op).' AND site='.$site)->loadResult();$ok=$status==='complete';$state=$status==='running'?'provider_started':($status==='failed'?'failed':'uncertain');
                    }else{
                        $updater=$this->updateFactory?($this->updateFactory)($actor):new UpdateCoordinator($this->db,$this->vault,$actor);
                        $readOnly=$job['state']==='postchecking';$r=$updater->run($payload['operation'],!$readOnly,!$readOnly,false,$readOnly?null:$payload['review_hash'],$kind==='automatic_update'&&!$readOnly?$payload['automatic_revision']:null);
                        $ok=($r['ok']??false)&&($r['receipt']['status']??'')==='updated'&&($r['post_checks']??'')==='passed';
                        if(!$ok&&$readOnly)$state='postchecking';
                        elseif(!$ok&&($r['ok']??false)&&in_array($r['receipt']['status']??'',['updated','queued'],true))$state='postchecking';
                        elseif(!$ok&&in_array($r['error']??'',['protection_required','review_expired_or_changed','review_required','credential_unavailable','identity_mismatch'],true))$state='paused';
                        if(($r['ok']??false)&&($r['receipt']['status']??'')==='cancelled')$state='cancelled';
                        if(($r['ok']??false)&&($r['receipt']['status']??'')==='uncertain')$state='uncertain';
                    }
                    if($ok)$state='complete';elseif($kind==='inventory')$state='failed';
                }catch(\Throwable $e){if($kind==='backup'&&($payload['provider_operation']??null)===null&&$e->getMessage()==='backup_busy')$state='pending';}
                $this->save((int)$job['id'],$state);(new Audit($this->db))->record($site,$actor,'job_'.$kind,$state==='complete'?'complete':'uncertain');return ['status'=>$state,'processed'=>1];
            }finally{$this->db->setQuery('SELECT RELEASE_LOCK('.$lock.')')->loadResult();}
        }return ['status'=>'idle','processed'=>0];
    }
    private function save(int $id,string $state):void{$this->db->setQuery('UPDATE #__nwm_jobs SET state='.$this->db->quote($state).',updated_at='.time().' WHERE id='.$id." AND state NOT IN ('complete','cancelled')")->execute();}
}
