<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;

/** Fixed auditable selections; the browser never contacts an audit provider. */
final class QualityCoordinator
{
    public function __construct(private DatabaseInterface $db,private CredentialVault $vault,private User $user){}
    public function site(int $site):array
    {
        SiteAccess::permit($this->user,$site,'nwm.quality');$r=$this->db->setQuery('SELECT id,site_id,label,base_url,connection_type FROM #__nwm_sites WHERE id='.$site)->loadAssoc();if(!$r)throw new \RuntimeException('Site missing');return $r;
    }
    public function plan(array $sites,array $pages,array $providers,array $devices,array $scopes):array
    {
        foreach($pages as $p)if((!is_string($p)&&!is_int($p))||!ctype_digit((string)$p))throw new \InvalidArgumentException('quality_invalid_selection');
        foreach($scopes as $scope)if(!is_string($scope))throw new \InvalidArgumentException('quality_invalid_selection');
        if(!array_is_list($sites)||!$sites||count($sites)>20||!array_is_list($pages)||count($pages)>20||!array_is_list($scopes)||!$scopes||array_diff($scopes,['url','origin']))throw new \InvalidArgumentException('quality_invalid_selection');
        $selection=QualityContract::selection($providers,$devices);$settings=new QualitySettings($this->db,$this->vault,$this->user);$jobs=[];
        foreach(array_unique($sites) as $site){
            if(!is_scalar($site)||!ctype_digit((string)$site))throw new \InvalidArgumentException('quality_invalid_selection');$site=(int)$site;$row=$this->site($site);
            $known=(new InventoryStore($this->db))->latest($site);$caps=$known['inventory']['capabilities']??[];
            foreach($selection['providers'] as $name)if(($caps[QualityContract::CONSENTS[$name]]??false)!==true)throw new \RuntimeException('quality_consent_unconfirmed');
            if(array_intersect($selection['providers'],['crux','crux_history'])&&in_array('origin',$scopes,true)&&($caps['quality_crux_origin']??false)!==true)throw new \RuntimeException('quality_consent_unconfirmed');
            $definitions=array_values(array_filter((new QualityPages($this->db,$this->user))->all($site),static fn($r)=>$r['enabled']&&(!$pages||in_array((string)$r['id'],array_map('strval',$pages),true))));
            if(!$definitions)throw new \RuntimeException('quality_choose_pages');
            foreach($selection['providers'] as $provider){
                $config=$settings->forWorker($provider);if(!$config['enabled'])throw new \RuntimeException('quality_provider_disabled');
                if($provider!=='pagespeed'&&$config['key']==='')throw new \RuntimeException('quality_key_required');
                foreach($selection['devices'] as $device){
                    $options=QualityCatalog::options($provider,$device,$config['options'],$config['catalog']);
                    foreach($definitions as $def)foreach(in_array($provider,['crux','crux_history'],true)?$scopes:['url'] as $scope){
                        if($scope==='origin'&&$def['id']!==$definitions[0]['id'])continue;
                        $target=QualityContract::target($row['base_url'],$scope==='origin'?'/':$def['path']);$opts=$options+['scope'=>$scope];
                        $jobs[]=['site'=>$site,'site_identity'=>$row['site_id'],'label'=>$row['label'],'page_id'=>$scope==='origin'?0:$def['id'],'page_label'=>$scope==='origin'?'Origen completo':$def['label'],
                            'path'=>$scope==='origin'?'/':$def['path'],'target'=>$target,'provider'=>$provider,'device'=>$device,'options'=>$opts,'provider_revision'=>$config['revision']];
                        if(count($jobs)>200)throw new \RuntimeException('quality_batch_limit');
                    }
                }
            }
        }
        return ['jobs'=>$jobs,'count'=>count($jobs),'paid_tests'=>count(array_filter($jobs,static fn($j)=>in_array($j['provider'],['webpagetest','gtmetrix'],true))),'hash'=>QualityContract::hash($jobs)];
    }
    public function enqueue(array $plan,string $review,bool $confirmed,?array $occurrence=null,?string $approval=null):string
    {
        if(!$confirmed||!is_array($plan['jobs']??null)||!$plan['jobs']||count($plan['jobs'])>200||!hash_equals($plan['hash'],QualityContract::hash($plan['jobs']))||!hash_equals($plan['hash'],$review))throw new \RuntimeException('quality_plan_changed');
        if($approval!==null&&!preg_match('/^[a-f0-9]{32}$/D',$approval))throw new \InvalidArgumentException('quality_invalid_batch');$batch=$approval??bin2hex(random_bytes(16));$this->db->transactionStart(true);
        try{
            // A single short row lock bounds concurrent selections, including two new batches.
            $this->db->setQuery("SELECT extension_id FROM #__extensions WHERE type='component' AND element='com_nicodewebmonitor' FOR UPDATE")->loadResult();
            $existing=$this->db->setQuery('SELECT actor,plan_hash FROM #__nwm_quality_batches WHERE id='.$this->db->quote($batch))->loadAssoc();
            if($existing){if((int)$existing['actor']!==(int)$this->user->id||!hash_equals($existing['plan_hash'],$review))throw new \RuntimeException('quality_plan_changed');$this->db->transactionCommit(true);return $batch;}
            if((int)$this->db->setQuery("SELECT COUNT(*) FROM #__nwm_quality_jobs WHERE state IN ('queued','starting','polling','fetching')")->loadResult()+count($plan['jobs'])>1000)throw new \RuntimeException('quality_queue_limit');
            if($occurrence){$record=(object)['site'=>$occurrence['site'],'period'=>$occurrence['period'],'revision'=>$occurrence['revision'],'batch'=>$batch];$this->db->insertObject('#__nwm_quality_occurrences',$record);}
            $reservation=(object)['id'=>$batch,'actor'=>(int)$this->user->id,'plan_hash'=>$review,'created_at'=>time()];$this->db->insertObject('#__nwm_quality_batches',$reservation);
            foreach($plan['jobs'] as $job){
                $current=$this->site($job['site']);if($current['site_id']!==$job['site_identity']||QualityContract::target($current['base_url'],$job['path'])!==$job['target'])throw new \RuntimeException('quality_plan_changed');
                $pending='site='.$job['site'].' AND site_identity='.$this->db->quote($job['site_identity']).' AND provider='.$this->db->quote($job['provider']).' AND device='.$this->db->quote($job['device'])
                    ." AND (state IN ('queued','starting','polling','fetching','paused','uncertain','blocked') OR (state='failed' AND remote_id<>''))"
                    ." AND JSON_UNQUOTE(JSON_EXTRACT(snapshot,'$.target'))=".$this->db->quote($job['target'])
                    ." AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(snapshot,'$.options.scope')),'url')=".$this->db->quote($job['options']['scope']??'url');
                if($this->db->setQuery('SELECT id FROM #__nwm_quality_jobs WHERE '.$pending,0,1)->loadResult())throw new \RuntimeException('quality_resolve_existing');
                $row=(object)['id'=>bin2hex(random_bytes(16)),'batch'=>$batch,'site'=>$job['site'],'site_identity'=>$job['site_identity'],'actor'=>(int)$this->user->id,'provider'=>$job['provider'],'device'=>$job['device'],
                    'state'=>'queued','resume_state'=>'','stop_requested'=>0,'snapshot'=>json_encode($job,JSON_THROW_ON_ERROR),'remote_id'=>'','remote_report'=>'','report_id'=>0,'reason'=>'',
                    'created_at'=>time(),'updated_at'=>time(),'next_poll'=>0,'attempts'=>0,'credits_used'=>null];$this->db->insertObject('#__nwm_quality_jobs',$row);
            }
            (new Audit($this->db))->record((int)$plan['jobs'][0]['site'],$this->user,'quality_batch_requested','requested');$this->db->transactionCommit(true);return $batch;
        }catch(\Throwable $e){$this->db->transactionRollback(true);throw $e;}
    }
    public function jobs(int $site,?string $batch=null):array
    {
        $row=$this->site($site);if($batch!==null&&!preg_match('/^[a-f0-9]{32}$/D',$batch))throw new \InvalidArgumentException('quality_invalid_batch');
        $rows=$this->db->setQuery('SELECT * FROM #__nwm_quality_jobs WHERE site='.$site.' AND site_identity='.$this->db->quote($row['site_id']).($batch!==null?' AND batch='.$this->db->quote($batch):'').' ORDER BY created_at DESC,id',0,200)->loadAssocList();
        foreach($rows as &$r){$r['snapshot']=json_decode($r['snapshot'],true,24,JSON_THROW_ON_ERROR);unset($r['snapshot']['site_identity'],$r['snapshot']['provider_revision']);}unset($r);return $rows;
    }
    public function batchSites(string $batch):array
    {
        if(!preg_match('/^[a-f0-9]{32}$/D',$batch))throw new \InvalidArgumentException('quality_invalid_batch');
        $ids=$this->db->setQuery('SELECT DISTINCT site FROM #__nwm_quality_jobs WHERE batch='.$this->db->quote($batch),0,20)->loadColumn();
        return array_values(array_filter(array_map('intval',$ids),fn($id)=>SiteAccess::allows($this->user,$id,'nwm.quality')));
    }
    public function changeJob(int $site,string $id,string $action,bool $confirmed,string $remote=''):void
    {
        $row=$this->site($site);if(!$confirmed||!preg_match('/^[a-f0-9]{32}$/D',$id))throw new \RuntimeException('quality_confirmation_required');
        $this->db->transactionStart(true);try{
            $j=$this->db->setQuery('SELECT * FROM #__nwm_quality_jobs WHERE id='.$this->db->quote($id).' AND site='.$site.' AND site_identity='.$this->db->quote($row['site_id']).' FOR UPDATE')->loadAssoc();if(!$j)throw new \RuntimeException('quality_job_missing');
            $updates=[];
            if($action==='cancel'&&$j['state']==='queued')$updates=['state'=>'cancelled'];
            elseif($action==='pause'&&in_array($j['state'],['starting','polling','fetching'],true))$updates=$j['state']==='starting'?['stop_requested'=>1]:['state'=>'paused','resume_state'=>$j['state'],'stop_requested'=>1];
            elseif($action==='read'&&$j['remote_id']!==''&&in_array($j['state'],['paused','failed','blocked','polling','fetching'],true))$updates=['state'=>$j['remote_report']!==''?'fetching':'polling','resume_state'=>'','stop_requested'=>0,'attempts'=>0,'next_poll'=>0];
            elseif($action==='attach'&&$j['state']==='uncertain'&&in_array($j['provider'],['webpagetest','gtmetrix'],true))$updates=['state'=>'polling','remote_id'=>QualityProviders::remoteId($remote),'stop_requested'=>0,'next_poll'=>0];
            elseif($action==='archive'&&in_array($j['state'],['uncertain','paused','failed','blocked'],true))$updates=['state'=>'cancelled','stop_requested'=>1];
            else throw new \RuntimeException('quality_job_changed');
            if(in_array($action,['attach','read'],true)){$snapshot=json_decode($j['snapshot'],true,24,JSON_THROW_ON_ERROR);if($action==='attach')$snapshot['manual_attach']=true;$snapshot['poll_until']=time()+86400;$updates['snapshot']=json_encode($snapshot,JSON_THROW_ON_ERROR);}
            $assign=[];foreach($updates as $key=>$v)$assign[]=$this->db->quoteName($key).'='.$this->db->quote((string)$v);$assign[]='updated_at='.time();
            $this->db->setQuery('UPDATE #__nwm_quality_jobs SET '.implode(',',$assign).' WHERE id='.$this->db->quote($id))->execute();$this->db->transactionCommit(true);
        }catch(\Throwable $e){$this->db->transactionRollback(true);throw $e;}
    }
    public function history(int $site,int $page=1,array $filters=[]):array
    {
        $s=$this->site($site);$where='site='.$site.' AND site_identity='.$this->db->quote($s['site_id']);
        foreach(['provider','device','kind'] as $key)if(isset($filters[$key])&&is_string($filters[$key])&&$filters[$key]!=='')$where.=' AND '.$key.'='.$this->db->quote($filters[$key]);
        $total=(int)$this->db->setQuery('SELECT COUNT(*) FROM #__nwm_quality_reports WHERE '.$where)->loadResult();$pages=max(1,(int)ceil($total/25));$page=max(1,min($page,$pages));
        $rows=$this->db->setQuery('SELECT id,provider,kind,device,page_label,observed_at,created_at,status,scores,metrics,profile_key FROM #__nwm_quality_reports WHERE '.$where.' ORDER BY observed_at DESC,id DESC',($page-1)*25,25)->loadAssocList();
        foreach($rows as &$r){$r['scores']=json_decode($r['scores'],true);$r['metrics']=json_decode($r['metrics'],true);}unset($r);return ['items'=>$rows,'total'=>$total,'page'=>$page,'pages'=>$pages];
    }
    public function report(int $site,int $id):array
    {
        $s=$this->site($site);$r=$this->db->setQuery('SELECT * FROM #__nwm_quality_reports WHERE id='.$id.' AND site='.$site.' AND site_identity='.$this->db->quote($s['site_id']))->loadAssoc();if(!$r)throw new \RuntimeException('quality_report_missing',404);
        $r['data']=json_decode($r['data'],true,64,JSON_THROW_ON_ERROR);return $r;
    }
    public function previous(int $site,int $id):?array
    {
        $current=$this->report($site,$id);$r=$this->db->setQuery('SELECT id FROM #__nwm_quality_reports WHERE site='.$site.' AND profile_key='.$this->db->quote($current['profile_key']).' AND observed_at<'.$this->db->quote($current['observed_at']).' ORDER BY observed_at DESC,id DESC',0,1)->loadResult();return $r?$this->report($site,(int)$r):null;
    }
    public function policy(int $site):array
    {
        $this->site($site);$r=$this->db->setQuery('SELECT * FROM #__nwm_quality_policies WHERE site='.$site)->loadAssoc();
        return $r?['enabled'=>(bool)$r['enabled'],'actor'=>(int)$r['actor'],'revision'=>$r['revision'],'definition'=>json_decode($r['definition'],true,24,JSON_THROW_ON_ERROR),'state'=>$r['state'],'reason'=>$r['reason']]
            :['enabled'=>false,'actor'=>0,'revision'=>'','definition'=>['frequency'=>'manual','timezone'=>'UTC','hour'=>'04:00','weekday'=>1,'providers'=>['pagespeed'],'devices'=>['mobile','desktop'],'pages'=>[],'scopes'=>['url'],'alerts'=>false,'minimum_score'=>70,'regression_points'=>10],'state'=>'disabled','reason'=>''];
    }
    public function pausePolicy(int $site,string $expected,bool $confirmed):void
    {
        $this->site($site);if(!$confirmed||!$this->user->authorise('core.admin','com_nicodewebmonitor'))throw new \RuntimeException('quality_confirmation_required');
        $this->db->setQuery("UPDATE #__nwm_quality_policies SET enabled=0,state='paused',reason='',updated_at=".time().' WHERE site='.$site.' AND revision='.$this->db->quote($expected))->execute();
        if(!$this->db->getAffectedRows()&&$this->policy($site)['revision']!==$expected)throw new \RuntimeException('quality_policy_changed');
    }
    public function cancelBatch(int $site,string $batch,bool $confirmed):array
    {
        if(!$confirmed)throw new \RuntimeException('quality_confirmation_required');$rows=$this->jobs($site,$batch);$cancelled=0;$sent=0;
        foreach($rows as $r){if($r['state']==='queued'){try{$this->changeJob($site,$r['id'],'cancel',true);$cancelled++;}catch(\Throwable){$sent++;}}elseif(!in_array($r['state'],['cancelled','failed','complete'],true))$sent++;}
        return ['cancelled'=>$cancelled,'already_sent'=>$sent];
    }
    public function savePolicy(int $site,array $value,string $expected,bool $confirmed):void
    {
        $this->site($site);if(!$confirmed||!$this->user->authorise('core.admin','com_nicodewebmonitor'))throw new \RuntimeException('quality_confirmation_required');
        if(!in_array($value['frequency']??'',['manual','daily','weekly'],true)||!is_string($value['timezone']??null)||!in_array($value['timezone'],\DateTimeZone::listIdentifiers(),true)||!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D',$value['hour']??''))throw new \InvalidArgumentException('quality_invalid_schedule');
        foreach(['minimum_score'=>[0,100],'regression_points'=>[1,100],'weekday'=>[1,7]] as $key=>$range)if(!is_int($value[$key]??null)||$value[$key]<$range[0]||$value[$key]>$range[1])throw new \InvalidArgumentException('quality_invalid_threshold');
        if(!is_bool($value['alerts']??null))throw new \InvalidArgumentException('quality_invalid_threshold');
        if($value['frequency']!=='manual'&&(int)$this->db->setQuery("SELECT COUNT(*) FROM #__nwm_quality_jobs WHERE site=".$site." AND state='uncertain'")->loadResult()>0)throw new \RuntimeException('quality_resolve_uncertainty');
        $plan=$this->plan([$site],$value['pages']??[],$value['providers']??[],$value['devices']??[],$value['scopes']??[]);$value['reviewed_jobs']=$plan['jobs'];$value['starts_at']=time();$revision=QualityContract::hash($value);
        $this->db->transactionStart(true);try{
            $this->db->setQuery('SELECT id FROM #__nwm_sites WHERE id='.$site.' FOR UPDATE')->loadResult();if($this->policy($site)['revision']!==$expected)throw new \RuntimeException('quality_policy_changed');
            $this->db->setQuery('DELETE FROM #__nwm_quality_policies WHERE site='.$site)->execute();$r=(object)['site'=>$site,'actor'=>(int)$this->user->id,'enabled'=>(int)($value['frequency']!=='manual'),'definition'=>json_encode($value,JSON_THROW_ON_ERROR),'revision'=>$revision,'state'=>$value['frequency']==='manual'?'disabled':'active','reason'=>'','updated_at'=>time()];$this->db->insertObject('#__nwm_quality_policies',$r);$this->db->transactionCommit(true);
        }catch(\Throwable $e){$this->db->transactionRollback(true);throw $e;}
    }
    /** Bounded DB-only scheduling. Never contacts an audit provider in Joomla's task request. */
    public function scheduleTick(int $now=0):array
    {
        $now=$now?:time();$count=0;$rows=$this->db->setQuery('SELECT site,actor,definition,revision FROM #__nwm_quality_policies WHERE enabled=1 ORDER BY updated_at,site',0,25)->loadAssocList();
        foreach($rows as $r){$site=(int)$r['site'];$actor=new User((int)$r['actor']);$definition=json_decode($r['definition'],true,24,JSON_THROW_ON_ERROR);$service=new self($this->db,$this->vault,$actor);
            try{
                $zone=new \DateTimeZone($definition['timezone']);$local=(new \DateTimeImmutable('@'.$now))->setTimezone($zone);
                if($definition['frequency']==='weekly'&&(int)$local->format('N')!==$definition['weekday'])continue;
                $due=new \DateTimeImmutable($local->format('Y-m-d').' '.$definition['hour'].':00',$zone);
                if($now<$due->getTimestamp()||$due->getTimestamp()<($definition['starts_at']??0))continue;
                $period=$definition['frequency']==='weekly'?$local->format('o-\WW'):$local->format('Y-m-d');
                if($this->db->setQuery('SELECT site FROM #__nwm_quality_occurrences WHERE site='.$site.' AND period='.$this->db->quote($period).' AND revision='.$this->db->quote($r['revision']))->loadResult())continue;
                $plan=$service->plan([$site],$definition['pages'],$definition['providers'],$definition['devices'],$definition['scopes']);
                if($plan['jobs']!==$definition['reviewed_jobs'])throw new \RuntimeException('quality_plan_changed');
                $service->enqueue($plan,$plan['hash'],true,['site'=>$site,'period'=>$period,'revision'=>$r['revision']],substr(hash('sha256',$site.':'.$period.':'.$r['revision']),0,32));$count++;
            }catch(\Throwable){$this->db->setQuery("UPDATE #__nwm_quality_policies SET enabled=0,state='paused',reason='quality_policy_changed' WHERE site=".$site)->execute();}
            $this->db->setQuery('UPDATE #__nwm_quality_policies SET updated_at='.$now.' WHERE site='.$site)->execute();if($count>=2)break;
        }return ['status'=>'complete','scheduled'=>$count];
    }
}
