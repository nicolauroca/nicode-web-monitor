<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Nicode\Component\NicodeWebMonitor\Administrator\Connection\PublicAddress;

/** CLI only: one provider step per invocation, durable submission, never replays a lost test POST. */
final class QualityWorker
{
    public function __construct(private DatabaseInterface $db,private CredentialVault $vault,private ?QualityProviders $providers=null,private ?\Closure $consentReader=null,private ?\Closure $resolve=null){}
    private function update(string $id,array $changes):void
    {
        $allowed=['state','resume_state','stop_requested','remote_id','remote_report','report_id','reason','updated_at','next_poll','attempts','credits_used'];$set=[];
        foreach($changes as $key=>$v){if(!in_array($key,$allowed,true))throw new \LogicException('Invalid quality update');$set[]=$this->db->quoteName($key).'='.($v===null?'NULL':$this->db->quote((string)$v));}
        $this->db->setQuery('UPDATE #__nwm_quality_jobs SET '.implode(',',$set).' WHERE id='.$this->db->quote($id))->execute();
    }
    /** A late network reply must not undo an operator's pause or archive. */
    private function transition(string $id,array $changes):string
    {
        $this->db->transactionStart(true);try{
            $current=$this->db->setQuery('SELECT state,stop_requested FROM #__nwm_quality_jobs WHERE id='.$this->db->quote($id).' FOR UPDATE')->loadAssoc();
            if(!$current||in_array($current['state'],['paused','cancelled','blocked','complete'],true)){$this->db->transactionCommit(true);return $current['state']??'stopped';}
            if((int)$current['stop_requested']&&in_array($changes['state']??'',['polling','fetching'],true)){$changes['resume_state']=$changes['state'];$changes['state']='paused';}
            $this->update($id,$changes);$this->db->transactionCommit(true);return $changes['state']??$current['state'];
        }catch(\Throwable $e){$this->db->transactionRollback(true);throw $e;}
    }
    private function authority(array $row):array
    {
        $actor=new User((int)$row['actor']);$service=new QualityCoordinator($this->db,$this->vault,$actor);$site=$service->site((int)$row['site']);$job=json_decode($row['snapshot'],true,24,JSON_THROW_ON_ERROR);
        if($site['site_id']!==$row['site_identity']||($job['site_identity']??'')!==$site['site_id']||($job['provider']??'')!==$row['provider']||($job['device']??'')!==$row['device']||!isset(QualityContract::CONSENTS[$row['provider']]))throw new \RuntimeException('quality_site_changed');
        if(QualityContract::target($site['base_url'],$job['path'])!==($job['target']??''))throw new \RuntimeException('quality_site_changed');
        QualityContract::selection([$row['provider']],[$row['device']]);
        if(($job['options']['scope']??'url')==='url'){
            $pages=(new QualityPages($this->db,$actor))->all((int)$row['site']);$matching=array_values(array_filter($pages,static fn($p)=>$p['id']===$job['page_id']&&$p['path']===$job['path']&&$p['enabled']));if(count($matching)!==1)throw new \RuntimeException('quality_page_changed');
        }
        $observed=$this->consentReader?($this->consentReader)((int)$row['site'],$actor)
            :(new SiteRegistry($this->db,$this->vault,$actor))->inspect((int)$row['site']);
        $at=strtotime($observed['inventory']['collected_at']??'');$caps=$observed['inventory']['capabilities']??[];
        if(($observed['ok']??false)!==true||!$at||$at<time()-900||$at>time()+60||($caps[QualityContract::CONSENTS[$row['provider']]]??false)!==true
            ||(($job['options']['scope']??'url')==='origin'&&($caps['quality_crux_origin']??false)!==true))throw new \RuntimeException('quality_consent_unconfirmed');
        if($this->resolve)($this->resolve)(QualityContract::origin($job['target']));else (new PublicAddress())->resolve(QualityContract::origin($job['target']));
        $config=(new QualitySettings($this->db,$this->vault,$actor))->forWorker($row['provider']);
        if(!$config['enabled'])throw new \RuntimeException('quality_provider_disabled');if($row['provider']!=='pagespeed'&&$config['key']==='')throw new \RuntimeException('quality_key_required');
        if($row['state']==='queued'){
            if($config['revision']!==$job['provider_revision'])throw new \RuntimeException('quality_settings_changed');
            $current=QualityCatalog::options($row['provider'],$row['device'],$config['options'],$config['catalog'])+['scope'=>$job['options']['scope']??'url'];
            if($current!==$job['options'])throw new \RuntimeException('quality_settings_changed');
        }
        return ['actor'=>$actor,'job'=>$job,'config'=>$config];
    }
    private function reserveBudget(string $provider,int $limit):void
    {
        if($provider==='crux_history')$provider='crux';$day=gmdate('Y-m-d');$this->db->setQuery('INSERT IGNORE INTO #__nwm_quality_budget (provider,day,started) VALUES ('.$this->db->quote($provider).','.$this->db->quote($day).',0)')->execute();
        $this->db->setQuery('UPDATE #__nwm_quality_budget SET started=started+1 WHERE provider='.$this->db->quote($provider).' AND day='.$this->db->quote($day).' AND started<'.$limit)->execute();
        if(!$this->db->getAffectedRows())throw new \RuntimeException('quality_daily_budget');
    }
    private function pausePolicy(int $site,string $reason):void
    {
        $this->db->setQuery("UPDATE #__nwm_quality_policies SET enabled=0,state='paused',reason=".$this->db->quote($reason).',updated_at='.time().' WHERE site='.$site)->execute();
    }
    private function begin(array $row,int $limit):bool
    {
        $this->db->transactionStart(true);try{
            $current=$this->db->setQuery('SELECT state,stop_requested FROM #__nwm_quality_jobs WHERE id='.$this->db->quote($row['id']).' FOR UPDATE')->loadAssoc();
            if(!$current||$current['state']!=='queued'||(int)$current['stop_requested']){$this->db->transactionRollback(true);return false;}
            $this->reserveBudget($row['provider'],$limit);$this->update($row['id'],['state'=>'starting','reason'=>'','updated_at'=>time()]);$this->db->transactionCommit(true);return true;
        }catch(\Throwable $e){$this->db->transactionRollback(true);throw $e;}
    }
    public function tick():array
    {
        if(PHP_SAPI!=='cli')throw new \RuntimeException('Independent quality CLI required');if(!DurableDispatch::ready($this->db))throw new \RuntimeException('Autocommit required');
        $key=$this->db->quote('nwm-quality-worker:'.substr(hash('sha256',$this->db->getPrefix().JPATH_ROOT),0,40));if(!(int)$this->db->setQuery('SELECT GET_LOCK('.$key.',0)')->loadResult())return ['state'=>'busy'];
        try{
            // Owning the same global lock proves a previous submitter is no longer active.
            $abandoned=$this->db->setQuery("SELECT id,site FROM #__nwm_quality_jobs WHERE state='starting' AND provider<>'lighthouse_import'",0,100)->loadAssocList();
            $this->db->setQuery("UPDATE #__nwm_quality_jobs SET state='failed',reason='quality_import_failed' WHERE state='starting' AND provider='lighthouse_import' AND created_at<".(time()-600))->execute();
            foreach($abandoned as $a){
                $known=$this->db->setQuery('SELECT id FROM #__nwm_quality_reports WHERE job='.$this->db->quote($a['id']))->loadResult();
                if($known)$this->update($a['id'],['state'=>'complete','report_id'=>(int)$known,'reason'=>'quality_alerts_pending','updated_at'=>time()]);
                else{$this->update($a['id'],['state'=>'uncertain','reason'=>'quality_request_unconfirmed','updated_at'=>time()]);$this->pausePolicy((int)$a['site'],'quality_request_unconfirmed');}
            }
            $notification=$this->db->setQuery("SELECT id,site,actor FROM #__nwm_quality_jobs WHERE state='complete' AND reason='quality_alerts_pending' ORDER BY updated_at",0,1)->loadAssoc();
            if($notification){try{(new QualityAlerts($this->db,new User((int)$notification['actor'])))->evaluate((int)$notification['site']);$reason='';}catch(\Throwable){$reason='quality_authority_changed';}$this->update($notification['id'],['reason'=>$reason,'updated_at'=>time()]);}
            $row=$this->db->setQuery("SELECT * FROM #__nwm_quality_jobs WHERE state IN ('queued','polling','fetching') AND next_poll<=".time().' ORDER BY updated_at,created_at,id',0,1)->loadAssoc();
            if(!$row)return ['state'=>'idle'];$id=$row['id'];$step=$row['state'];
            try{$auth=$this->authority($row);}catch(\Throwable $e){$reason=$this->reason($e,'quality_authority_changed');$state=$this->transition($id,['state'=>'blocked','reason'=>$reason,'updated_at'=>time()]);$this->pausePolicy((int)$row['site'],$reason);return ['state'=>$state,'job'=>$id,'reason'=>$reason];}
            $job=$auth['job']+['remote_id'=>$row['remote_id'],'report_id'=>$row['remote_report']];$client=$this->providers??new QualityProviders();
            try{
                if($step==='queued'){
                    if(!$this->begin($row,(int)$auth['config']['options']['daily_limit']))return ['state'=>'stopped','job'=>$id];
                    $result=$client->start($job,$auth['config']['key']);
                }elseif($step==='polling'){
                    if($this->db->setQuery('SELECT state FROM #__nwm_quality_jobs WHERE id='.$this->db->quote($id))->loadResult()!==$step)return ['state'=>'stopped','job'=>$id];
                    if((int)($job['poll_until']??((int)$row['created_at']+86400))<time())throw new \RuntimeException('quality_remote_wait_expired');$result=$client->poll($job,$auth['config']['key']);
                }else{
                    if($this->db->setQuery('SELECT state FROM #__nwm_quality_jobs WHERE id='.$this->db->quote($id))->loadResult()!==$step)return ['state'=>'stopped','job'=>$id];
                    $result=$client->result($job,$auth['config']['key']);
                }
                $current=$this->db->setQuery('SELECT * FROM #__nwm_quality_jobs WHERE id='.$this->db->quote($id))->loadAssoc();
                if(!$current||in_array($current['state'],['cancelled','paused','blocked'],true))return ['state'=>'stopped','job'=>$id];
                if($result['state']==='complete'){
                    $reportId=$this->store($row,$auth['job'],$result['report']);
                    if($reportId){try{(new QualityAlerts($this->db,$auth['actor']))->evaluate((int)$row['site']);$this->update($id,['reason'=>'']);}catch(\Throwable){/* A notification failure cannot invalidate a persisted audit result. */}}
                    return ['state'=>'complete','job'=>$id,'report'=>$reportId];
                }
                $state=$result['state'];if(!in_array($state,['polling','fetching'],true))throw new \RuntimeException('quality_invalid_provider_response');
                $changes=['state'=>(int)$current['stop_requested']?'paused':$state,'resume_state'=>(int)$current['stop_requested']?$state:'','updated_at'=>time(),'next_poll'=>time()+30,'attempts'=>0,'reason'=>''];
                if(isset($result['remote_id']))$changes['remote_id']=$result['remote_id'];if(isset($result['report_id']))$changes['remote_report']=$result['report_id'];if(isset($result['credits_used']))$changes['credits_used']=$result['credits_used'];$state=$this->transition($id,$changes);
                return ['state'=>$state,'job'=>$id];
            }catch(\Throwable $e){
                $reason=$this->reason($e,'quality_request_unconfirmed');
                $certain=in_array($reason,['quality_provider_access_denied','quality_provider_quota','quality_daily_budget','quality_key_required','quality_provider_disabled'],true);
                if($step==='queued'){
                    $state=$this->transition($id,['state'=>$certain?'failed':'uncertain','reason'=>$reason,'updated_at'=>time()]);$this->pausePolicy((int)$row['site'],$reason);
                }else{
                    $attempts=(int)$row['attempts']+1;$retry=in_array($reason,['timeout','connection_failed','quality_provider_quota','quality_provider_unavailable'],true)&&$attempts<10;
                    $state=$this->transition($id,['state'=>$retry?$step:'failed','reason'=>$reason,'attempts'=>$attempts,'next_poll'=>time()+min(900,60*$attempts),'updated_at'=>time()]);
                }
                return ['state'=>$state,'job'=>$id,'reason'=>$reason];
            }
        }finally{$this->db->setQuery('SELECT RELEASE_LOCK('.$key.')')->loadResult();}
    }
    private function reason(\Throwable $e,string $fallback):string
    {
        $reason=$e->getMessage();return preg_match('/^quality_[a-z_]{1,60}$/D',$reason)||in_array($reason,['timeout','tls_verification_failed','connection_failed','dns_failed','public_address_required','response_too_large'],true)?$reason:$fallback;
    }
    private function store(array $row,array $job,array $report):int
    {
        if(($report['provider']??'')!==$row['provider']||($report['device']??'')!==$row['device']||($report['requested_url']??'')!==$job['target'])throw new \RuntimeException('quality_target_mismatch');
        $report=QualityContract::seal($report);$this->db->transactionStart(true);
        try{
            $current=$this->db->setQuery('SELECT state FROM #__nwm_quality_jobs WHERE id='.$this->db->quote($row['id']).' FOR UPDATE')->loadResult();
            $identity=$this->db->setQuery('SELECT site_id FROM #__nwm_sites WHERE id='.(int)$row['site'])->loadResult();
            if(!in_array($current,['starting','uncertain','polling','fetching'],true)||$identity!==$row['site_identity']){$this->db->transactionRollback(true);return 0;}
            $record=(object)['job'=>$row['id'],'site'=>(int)$row['site'],'site_identity'=>$row['site_identity'],'provider'=>$report['provider'],'kind'=>$report['kind'],'device'=>$report['device'],
                'page_label'=>$job['page_label'],'observed_at'=>$report['observed_at'],'created_at'=>time(),'status'=>$report['status'],'profile_key'=>$report['profile_key'],
                'scores'=>json_encode($report['scores'],JSON_THROW_ON_ERROR),'metrics'=>json_encode($report['metrics'],JSON_THROW_ON_ERROR),'data'=>json_encode($report,JSON_THROW_ON_ERROR)];
            $old=$this->db->setQuery('SELECT id FROM #__nwm_quality_reports WHERE job='.$this->db->quote($row['id']))->loadResult();
            if($old){$record->id=(int)$old;$this->db->updateObject('#__nwm_quality_reports',$record,'id');}else{$this->db->insertObject('#__nwm_quality_reports',$record,'id');}
            $id=(int)$record->id;$this->update($row['id'],['state'=>'complete','report_id'=>$id,'reason'=>'quality_alerts_pending','updated_at'=>time()]);$this->db->transactionCommit(true);
            try{$this->db->setQuery('DELETE FROM #__nwm_quality_reports WHERE site='.(int)$row['site'].' AND created_at<'.(time()-90*86400))->execute();
            $cutoff=$this->db->setQuery('SELECT id FROM #__nwm_quality_reports WHERE site='.(int)$row['site'].' ORDER BY id DESC',999,1)->loadResult();if($cutoff)$this->db->setQuery('DELETE FROM #__nwm_quality_reports WHERE site='.(int)$row['site'].' AND id<'.(int)$cutoff)->execute();
            $this->db->setQuery("DELETE FROM #__nwm_quality_jobs WHERE site=".(int)$row['site']." AND state IN ('complete','cancelled','failed') AND updated_at<".(time()-90*86400))->execute();}catch(\Throwable){/* Retention is retried after another result; preserve this committed proof. */}
            return $id;
        }catch(\Throwable $e){$this->db->transactionRollback(true);throw $e;}
    }
    public function import(int $site,User $actor,string $path,string $device,string $json,bool $confirmed):int
    {
        if(!$confirmed||strlen($json)>8388608)throw new \RuntimeException('quality_confirmation_required');$service=new QualityCoordinator($this->db,$this->vault,$actor);$s=$service->site($site);
        $observed=$this->consentReader?($this->consentReader)($site,$actor):(new SiteRegistry($this->db,$this->vault,$actor))->inspect($site);$at=strtotime($observed['inventory']['collected_at']??'');
        if(($observed['ok']??false)!==true||($observed['inventory']['capabilities']['quality_imports']??false)!==true||!$at||$at<time()-900||$at>time()+60)throw new \RuntimeException('quality_consent_unconfirmed');
        $target=QualityContract::target($s['base_url'],$path);$pages=(new QualityPages($this->db,$actor))->all($site);$found=array_values(array_filter($pages,static fn($p)=>$p['path']===$path&&$p['enabled']));if(count($found)!==1)throw new \RuntimeException('quality_page_changed');
        $data=json_decode($json,true,96,JSON_THROW_ON_ERROR);$lhr=$data['lighthouseResult']??$data;if($device==='auto')$device=$lhr['configSettings']['formFactor']??$lhr['configSettings']['emulatedFormFactor']??'';$report=LighthouseReport::parse($lhr,$target,$device,'lighthouse_import');
        $previous=$this->db->setQuery("SELECT id,data FROM #__nwm_quality_reports WHERE site=".$site." AND provider='lighthouse_import' AND profile_key=".$this->db->quote($report['profile_key']).' AND observed_at='.$this->db->quote($report['observed_at']),0,10)->loadAssocList();
        foreach($previous as $r)if(hash_equals(QualityContract::hash(json_decode($r['data'],true,64,JSON_THROW_ON_ERROR)),QualityContract::hash($report)))return (int)$r['id'];
        $job=['site'=>$site,'site_identity'=>$s['site_id'],'page_label'=>$found[0]['label'],'target'=>$target,'provider'=>'lighthouse_import','device'=>$device,'path'=>$path];$id=bin2hex(random_bytes(16));
        $row=(object)['id'=>$id,'batch'=>bin2hex(random_bytes(16)),'site'=>$site,'site_identity'=>$s['site_id'],'actor'=>(int)$actor->id,'provider'=>'lighthouse_import','device'=>$device,'state'=>'starting','resume_state'=>'','stop_requested'=>0,
            'snapshot'=>json_encode($job,JSON_THROW_ON_ERROR),'remote_id'=>'','remote_report'=>'','report_id'=>0,'reason'=>'','created_at'=>time(),'updated_at'=>time(),'next_poll'=>0,'attempts'=>0,'credits_used'=>null];$this->db->insertObject('#__nwm_quality_jobs',$row);
        try{$reportId=$this->store((array)$row,$job,$report);$this->update($id,['state'=>'complete','report_id'=>$reportId,'updated_at'=>time()]);return $reportId;}
        catch(\Throwable $e){$this->update($id,['state'=>'failed','reason'=>'quality_import_failed','updated_at'=>time()]);throw $e;}
    }
}
