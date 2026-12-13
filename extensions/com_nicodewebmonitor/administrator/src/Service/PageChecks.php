<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\CMS\User\User;use Joomla\Database\DatabaseInterface;
use Nicode\Component\NicodeWebMonitor\Administrator\Connection\SafeHttp;

/** No credentials, cookies, redirects or response bodies are retained or forwarded. */
final class PageChecks
{
    public function __construct(private DatabaseInterface $db,private User $user,private ?SafeHttp $http=null){}
    public function definitions(int $site): array
    {
        SiteAccess::permit($this->user,$site,'nwm.monitor');$rows=$this->db->setQuery('SELECT * FROM #__nwm_page_checks WHERE site='.$site.' ORDER BY id',0,10)->loadAssocList();
        foreach($rows as &$row){foreach(['id','site','maximum_ms','interval_seconds','actor'] as $name)$row[$name]=(int)$row[$name];$row['enabled']=(bool)$row['enabled'];}unset($row);return $rows;
    }
    public function signature(int $site): string
    {
        return DeploymentPlan::hash(array_values(array_filter($this->definitions($site),static fn($r)=>$r['enabled'])));
    }
    public function save(int $site,int $id,array $value,bool $confirmed): int
    {
        SiteAccess::permit($this->user,$site,'nwm.monitor');if(!$this->user->authorise('core.admin','com_nicodewebmonitor')||!$confirmed)throw new \RuntimeException('Page check approval required');
        $definition=PageCheckContract::definition($value);$this->db->transactionStart(true);
        try{
            if(!$this->db->setQuery('SELECT id FROM #__nwm_sites WHERE id='.$site.' FOR UPDATE')->loadResult())throw new \RuntimeException('Site missing');
            $rows=$this->definitions($site);if($id&&!in_array($id,array_column($rows,'id'),true))throw new \RuntimeException('Check missing');if(!$id&&count($rows)>=10)throw new \RuntimeException('Page check limit');
            $row=(object)(['site'=>$site,'actor'=>(int)$this->user->id]+$definition);$row->enabled=(int)$row->enabled;
            if($id){$row->id=$id;$this->db->updateObject('#__nwm_page_checks',$row,'id');}else{$this->db->insertObject('#__nwm_page_checks',$row,'id');$id=(int)$row->id;}
            (new Audit($this->db))->record($site,$this->user,'page_check_saved','requested');$this->db->transactionCommit(true);return $id;
        }catch(\Throwable $e){$this->db->transactionRollback(true);throw $e;}
    }
    public function remove(int $site,int $id,bool $confirmed): void
    {
        SiteAccess::permit($this->user,$site,'nwm.monitor');if(!$this->user->authorise('core.admin','com_nicodewebmonitor')||!$confirmed)throw new \RuntimeException('Confirmation required');
        $this->db->transactionStart(true);try{$this->db->setQuery('DELETE FROM #__nwm_page_checks WHERE site='.$site.' AND id='.$id)->execute();if($this->db->getAffectedRows())(new Audit($this->db))->record($site,$this->user,'page_check_removed','requested');$this->db->transactionCommit(true);}catch(\Throwable $e){$this->db->transactionRollback(true);throw $e;}
    }
    public function recent(int $site): array
    {
        SiteAccess::permit($this->user,$site,'nwm.monitor');return $this->db->setQuery('SELECT * FROM #__nwm_page_observations WHERE site='.$site.' ORDER BY id DESC',0,50)->loadAssocList();
    }
    public function latest(int $site):array
    {
        $ids=array_column($this->definitions($site),'id');if(!$ids)return [];
        return $this->db->setQuery('SELECT o.* FROM #__nwm_page_observations o JOIN (SELECT MAX(id) AS last_id FROM #__nwm_page_observations WHERE site='.$site.' AND check_id IN ('.implode(',',$ids).') GROUP BY check_id) r ON r.last_id=o.id')->loadAssocList();
    }
    private function consent(int $site): bool
    {
        $observed=(new InventoryStore($this->db))->latest($site);$at=strtotime($observed['inventory']['collected_at']??'');
        return ($observed['ok']??false)===true&&($observed['inventory']['capabilities']['page_checks']??false)===true&&$at!==false&&$at>=time()-900&&$at<=time()+60;
    }
    public function allowed(int $site):bool{SiteAccess::permit($this->user,$site,'nwm.monitor');return $this->consent($site);}
    public function readiness(int $site,int $since=0,int $afterId=0): array
    {
        $rows=array_values(array_filter($this->definitions($site),static fn($r)=>$r['enabled']));if(!$rows)return ['state'=>'unconfigured','pending'=>[]];
        if(!$this->consent($site))return ['state'=>'consent_unconfirmed','pending'=>[]];
        $identity=$this->db->setQuery('SELECT site_id FROM #__nwm_sites WHERE id='.$site)->loadResult();$pending=[];$failed=false;
        foreach($rows as $definition){
            if(!SiteAccess::allows(new User($definition['actor']),$site,'nwm.monitor'))return ['state'=>'authority_changed','pending'=>[]];
            $result=$this->db->setQuery('SELECT id,state,observed_at,config_hash,site_identity FROM #__nwm_page_observations WHERE check_id='.$definition['id'].' ORDER BY id DESC',0,1)->loadAssoc();
            $current=$result&&(int)$result['id']>$afterId&&$result['site_identity']===$identity&&$result['config_hash']===DeploymentPlan::hash($definition)&&(int)$result['observed_at']>=max($since,time()-900)&&(int)$result['observed_at']<=time()+60;
            if(!$current||$result['state']!=='passed'){$pending[]=$definition['id'];$failed=$failed||($current&&$result['state']==='failed');}
        }
        return ['state'=>$pending?($failed?'failed':'pending'):'passed','pending'=>$pending];
    }
    /** One bounded GET per call. Force bypasses scheduling, never consent or a five-second limit. */
    public function run(int $site,?int $id=null,bool $force=false,int $budgetMs=10000): array
    {
        SiteAccess::permit($this->user,$site,'nwm.monitor');if(!$this->consent($site))return ['state'=>'consent_unconfirmed'];
        $row=$this->db->setQuery('SELECT site_id,base_url,address FROM #__nwm_sites WHERE id='.$site)->loadAssoc();if(!$row)throw new \RuntimeException('Site missing');
        $definitions=array_values(array_filter($this->definitions($site),static fn($r)=>$r['enabled']&&($id===null||$r['id']===$id)));
        $attempts=[];foreach($definitions as $def)$attempts[$def['id']]=(int)$this->db->setQuery('SELECT MAX(observed_at) FROM #__nwm_page_observations WHERE check_id='.$def['id'])->loadResult();
        usort($definitions,static fn($a,$b)=>[$attempts[$a['id']],$a['id']]<=>[$attempts[$b['id']],$b['id']]);
        foreach($definitions as $definition){
            if($budgetMs<$definition['maximum_ms'])continue;
            if($attempts[$definition['id']]+($force?5:$definition['interval_seconds'])>time())continue;
            $actor=new User($definition['actor']);if(!SiteAccess::allows($actor,$site,'nwm.monitor'))continue;
            $lock=$this->db->quote('nwm-page:'.substr(hash('sha256',JPATH_ROOT.$this->db->getPrefix().$site),0,40));if(!(int)$this->db->setQuery('SELECT GET_LOCK('.$lock.',0)')->loadResult())return ['state'=>'busy'];
            try{
                $latest=(int)$this->db->setQuery('SELECT MAX(observed_at) FROM #__nwm_page_observations WHERE check_id='.$definition['id'])->loadResult();if($latest+5>time())return ['state'=>'waiting'];
                if(!$this->consent($site))return ['state'=>'consent_unconfirmed'];
                $record=(object)['site'=>$site,'check_id'=>$definition['id'],'config_hash'=>DeploymentPlan::hash($definition),'site_identity'=>$row['site_id'],'observed_at'=>time(),'state'=>'unknown','detail'=>'unavailable','http_status'=>null,'duration_ms'=>null];
                try{
                    // Definition is revalidated before every request, including stored values.
                    $valid=PageCheckContract::definition(array_intersect_key($definition,array_flip(['label','path','marker','maximum_ms','interval_seconds','enabled'])));
                    // This measures the public frontend, including Central itself. Local enrollment
                    // may use a loopback sentinel: SafeHttp resolves and pins public DNS per request.
                    $reply=($this->http??new SafeHttp())->request($row['base_url'].$valid['path'],'GET',['Accept'=>'text/html','Cache-Control'=>'no-cache','Pragma'=>'no-cache'],null,524288,max(100,min(10000,$budgetMs,$valid['maximum_ms'])),0);
                    $record->http_status=$reply['status'];$record->duration_ms=$reply['duration_ms'];$result=PageCheckContract::evaluate($valid,$reply);$record->state=$result['state'];$record->detail=$result['detail'];
                }catch(\Throwable $e){$record->detail=in_array($e->getMessage(),['timeout','tls_verification_failed','connection_failed','redirect_rejected','dns_failed','public_address_required','response_too_large'],true)?$e->getMessage():'unavailable';if(in_array($record->detail,['timeout','tls_verification_failed','connection_failed','redirect_rejected'],true))$record->state='failed';}
                $this->db->insertObject('#__nwm_page_observations',$record,'id');$cutoff=$this->db->setQuery('SELECT id FROM #__nwm_page_observations WHERE check_id='.$definition['id'].' ORDER BY id DESC',999,1)->loadResult();if($cutoff)$this->db->setQuery('DELETE FROM #__nwm_page_observations WHERE check_id='.$definition['id'].' AND id<'.(int)$cutoff)->execute();$this->db->setQuery('DELETE FROM #__nwm_page_observations WHERE site='.$site.' AND observed_at<'.(time()-90*86400))->execute();
                $ready=$this->readiness($site);(new Incidents($this->db,$this->user))->observe($site,'page_checks',$ready['state']==='passed'?false:($ready['state']==='failed'?true:null),'critical');
                return (array)$record;
            }finally{$this->db->setQuery('SELECT RELEASE_LOCK('.$lock.')')->loadResult();}
        }
        return ['state'=>'waiting'];
    }
}
