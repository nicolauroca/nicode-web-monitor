<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Nicode\Component\NicodeWebMonitor\Administrator\Connection\SafeHttp;

final class PublicMonitor
{
    public function __construct(private DatabaseInterface $db,private User $user,private ?SafeHttp $http=null){}
    public function settings(int $site):array{
        $this->permit();SiteAccess::permit($this->user,$site,'nwm.monitor');return $this->db->setQuery('SELECT * FROM #__nwm_probe_settings WHERE site='.$site)->loadAssoc()
            ?:['site'=>$site,'enabled'=>0,'interval_seconds'=>300,'timeout_ms'=>5000,'slow_ms'=>1500,'tls_days'=>30,'muted_until'=>0];
    }
    public function save(int $site,array $settings):void{
        $this->permit();SiteAccess::permit($this->user,$site,'nwm.monitor');if(!$this->user->authorise('core.admin','com_nicodewebmonitor'))throw new \RuntimeException('Access denied',403);
        $value=static function(string $key,int $min,int $max)use($settings):int{$v=$settings[$key]??null;if(!is_int($v)||$v<$min||$v>$max)throw new \InvalidArgumentException('Invalid probe setting');return $v;};
        $row=(object)['site'=>$site,'enabled'=>$value('enabled',0,1),'interval_seconds'=>$value('interval_seconds',60,86400),'timeout_ms'=>$value('timeout_ms',500,10000),
            'slow_ms'=>$value('slow_ms',100,30000),'tls_days'=>$value('tls_days',1,90),'muted_until'=>$value('muted_until',0,time()+604800)];
        $this->db->transactionStart(true);try{
            if(!$this->db->setQuery('SELECT id FROM #__nwm_sites WHERE id='.$site.' FOR UPDATE')->loadResult())throw new \RuntimeException('Site missing');
            $this->db->setQuery('DELETE FROM #__nwm_probe_settings WHERE site='.$site)->execute();$this->db->insertObject('#__nwm_probe_settings',$row);$this->db->transactionCommit(true);
        }catch(\Throwable $e){$this->db->transactionRollback(true);throw $e;}
    }
    public function run(int $site,bool $force=false,int $budgetMs=10000):array{
        $this->permit();SiteAccess::permit($this->user,$site,'nwm.monitor');$settings=$this->settings($site);
        if(!$settings['enabled'])return ['status'=>'disabled'];
        $row=$this->db->setQuery('SELECT * FROM #__nwm_sites WHERE id='.$site)->loadAssoc();if(!$row)throw new \RuntimeException('Site missing');
        $observation=(new InventoryStore($this->db))->latest($site);
        $collected=isset($observation['inventory']['collected_at'])?strtotime($observation['inventory']['collected_at']):false;
        if(!($observation['ok']??false)||($observation['inventory']['capabilities']['public_monitoring']??false)!==true||$collected===false||$collected<time()-900||$collected>time()+60)return ['status'=>'consent_unconfirmed'];
        $last=$this->db->setQuery('SELECT observed_at FROM #__nwm_probes WHERE site='.$site.' ORDER BY id DESC',0,1)->loadResult();
        if(!$force&&$last&&((int)$last+$settings['interval_seconds'])>time())return ['status'=>'waiting'];
        $lock=$this->db->quote('nwm-probe:'.substr(hash('sha256',$this->db->getPrefix().':'.$site),0,40));
        if(!(int)$this->db->setQuery('SELECT GET_LOCK('.$lock.',0)')->loadResult())return ['status'=>'busy'];
        try{
            $latest=$this->db->setQuery('SELECT observed_at FROM #__nwm_probes WHERE site='.$site.' ORDER BY id DESC',0,1)->loadResult();
            if($latest&&((int)$latest+($force?5:(int)$settings['interval_seconds']))>time())return ['status'=>'waiting'];
            $record=(object)['site'=>$site,'observed_at'=>time(),'state'=>'unknown','http_status'=>null,'duration_ms'=>null,'ttfb_ms'=>null,'tls_expires_at'=>null,'detail'=>'unavailable'];
            try{
                $result=($this->http??new SafeHttp())->request($row['base_url'].'/','HEAD',[],null,262144,max(100,min($budgetMs,(int)$settings['timeout_ms'])),3);
                if($result['status']===405){
                    $firstDuration=$result['duration_ms'];
                    $remaining=min($budgetMs,(int)$settings['timeout_ms'])-$result['duration_ms'];
                    if($remaining<100)throw new \RuntimeException('timeout');
                    $result=($this->http??new SafeHttp())->request($row['base_url'].'/','GET',['Range'=>'bytes=0-65535'],null,1048576,$remaining,3);
                    $result['duration_ms']+=$firstDuration;$result['ttfb_ms']+=$firstDuration;
                }
                $record->http_status=$result['status'];$record->duration_ms=$result['duration_ms'];$record->ttfb_ms=$result['ttfb_ms'];$record->tls_expires_at=$result['tls_expires_at'];
                $record->state=$result['status']>=200&&$result['status']<400?'up':'down';$record->detail='http_response';
            }catch(\Throwable $e){
                $record->detail=in_array($e->getMessage(),['timeout','tls_verification_failed','connection_failed','redirect_rejected','dns_failed','public_address_required','response_too_large'],true)?$e->getMessage():'unavailable';
                $record->state=in_array($record->detail,['timeout','tls_verification_failed','connection_failed'],true)?'down':'unknown';
            }
            $this->db->insertObject('#__nwm_probes',$record,'id');
            $incidents=new Incidents($this->db,$this->user);
            $incidents->observe($site,'public_http',$record->state==='unknown'?null:$record->state!=='up','critical');
            $incidents->observe($site,'tls_expiry',$record->tls_expires_at===null?null:$record->tls_expires_at<time()+(int)$settings['tls_days']*86400,'warning');
            $incidents->observe($site,'slow_response',$record->state!=='up'||$record->duration_ms===null?null:$record->duration_ms>(int)$settings['slow_ms'],'warning');
            $cutoff=$this->db->setQuery('SELECT id FROM #__nwm_probes WHERE site='.$site.' ORDER BY id DESC',9999,1)->loadResult();
            if($cutoff)$this->db->setQuery('DELETE FROM #__nwm_probes WHERE site='.$site.' AND id<'.(int)$cutoff)->execute();
            $this->db->setQuery('DELETE FROM #__nwm_probes WHERE site='.$site.' AND observed_at<'.(time()-90*86400))->execute();
            return (array)$record;
        }finally{$this->db->setQuery('SELECT RELEASE_LOCK('.$lock.')')->loadResult();}
    }
    public function recent(int $site,int $limit=100):array{$this->permit();SiteAccess::permit($this->user,$site,'nwm.monitor');return $this->db->setQuery('SELECT * FROM #__nwm_probes WHERE site='.$site.' ORDER BY id DESC',0,max(1,min(1000,$limit)))->loadAssocList();}
    public function period(int $site,int $from,int $to,int $interval):array{
        $this->permit();SiteAccess::permit($this->user,$site,'nwm.monitor');$rows=$this->db->setQuery('SELECT observed_at,state FROM #__nwm_probes WHERE site='.$site.' AND observed_at>='.max(0,$from-2*$interval).' AND observed_at<='.$to.' ORDER BY observed_at,id',0,10000)->loadAssocList();
        return self::coverage($rows,$from,$to,$interval);
    }
    public static function coverage(array $observations,int $from,int $to,int $interval):array{
        if($to<=$from||$interval<1)throw new \InvalidArgumentException();
        usort($observations,static fn($a,$b)=>(int)$a['observed_at']<=>(int)$b['observed_at']);$up=0;$down=0;$lastEnd=$from;
        foreach($observations as $index=>$row){
            $start=max($from,$lastEnd,(int)$row['observed_at']);$next=isset($observations[$index+1])?(int)$observations[$index+1]['observed_at']:$to;
            $end=min($to,$next,(int)$row['observed_at']+2*$interval);if($end<=$start)continue;
            if($row['state']==='up')$up+=$end-$start;elseif($row['state']==='down')$down+=$end-$start;
            $lastEnd=$end;
        }
        $known=$up+$down;return ['up_seconds'=>$up,'down_seconds'=>$down,'unknown_seconds'=>max(0,$to-$from-$known),
            'coverage_percent'=>round(100*$known/($to-$from),2),'availability_percent'=>$known?round(100*$up/$known,3):null];
    }
    private function permit():void{if($this->user->guest||$this->user->block||!$this->user->authorise('core.manage','com_nicodewebmonitor')||!$this->user->authorise('nwm.monitor','com_nicodewebmonitor'))throw new \RuntimeException('Access denied',403);}
}
