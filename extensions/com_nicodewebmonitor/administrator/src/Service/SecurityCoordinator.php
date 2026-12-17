<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\CMS\User\User;use Joomla\Database\DatabaseInterface;

/** Durable request identity, bounded history and consent-bound recurrence. HTTP never scans files. */
final class SecurityCoordinator
{
    public function __construct(private DatabaseInterface $db,private CredentialVault $vault,private User $user,private ?\Closure $request=null){}
    public function site(int $site):array{SiteAccess::permit($this->user,$site,'nwm.security');$r=$this->db->setQuery('SELECT * FROM #__nwm_sites WHERE id='.$site)->loadAssoc();return $r?:throw new \RuntimeException('Site missing');}
    private function call(int $site,string $action,array $fields=[]):array{$write=CapabilityPolicy::ACTIONS[$action][1]==='POST';return $this->request?($this->request)($site,$action,$fields,$write):(new GuidedMaintenance($this->db,$this->vault,$this->user,new ControlClient(timeoutMs:5000)))->call($site,'security',$action,$fields,$write,true);}
    private function lock(int $site,\Closure $f):mixed{if(!DurableDispatch::ready($this->db))throw new \RuntimeException('Autocommit required');$k=$this->db->quote('nwm-security:'.substr(hash('sha256',$this->db->getPrefix().JPATH_ROOT.':'.$site),0,40));if(!(int)$this->db->setQuery('SELECT GET_LOCK('.$k.',0)')->loadResult())throw new \RuntimeException('security_busy');try{return $f();}finally{$this->db->setQuery('SELECT RELEASE_LOCK('.$k.')')->loadResult();}}
    public function options(int $site):array{
        $this->site($site);$r=$this->call($site,'security_options');if(!preg_match('/^[a-f0-9]{64}$/D',$r['revision']??'')||!is_array($r['scopes']??null)||array_keys($r['scopes'])!==SecurityContract::SCOPES||!is_array($r['av']??null))throw new \RuntimeException('security_receipt_invalid');foreach($r['scopes'] as $v)if(!is_bool($v))throw new \RuntimeException('security_receipt_invalid');
        if(!in_array($r['av']['mode']??'',['off','heuristic','clamav'],true)||!is_bool($r['av']['fresh']??null)||!is_int($r['av']['database_at']??null)||!is_string($r['av']['engine']??null))throw new \RuntimeException('security_receipt_invalid');
        return ['revision'=>$r['revision'],'scopes'=>$r['scopes'],'av'=>array_intersect_key($r['av'],array_flip(['mode','fresh','database_at','engine'])),'baseline_files'=>(int)($r['baseline_files']??0),'baseline_at'=>(int)($r['baseline_at']??0)];
    }
    public function history(int $site):array{$s=$this->site($site);return $this->db->setQuery('SELECT operation,state,issued_at,updated_at,reason FROM #__nwm_security_runs WHERE site='.$site.' AND site_identity='.$this->db->quote($s['site_id']).' ORDER BY issued_at DESC,operation DESC',0,100)->loadAssocList();}
    public function report(int $site,string $op):array{$s=$this->site($site);SecurityContract::operation($op);$r=$this->db->setQuery('SELECT * FROM #__nwm_security_runs WHERE site='.$site.' AND operation='.$this->db->quote($op).' AND site_identity='.$this->db->quote($s['site_id']))->loadAssoc();if(!$r)throw new \RuntimeException('security_record_unavailable');$r['result']=$r['receipt']!==''?SecurityContract::receipt(json_decode($r['receipt'],true,32,JSON_THROW_ON_ERROR),$op):null;unset($r['receipt'],$r['review_request']);return $r;}
    private function pending(int $site):bool{return (bool)$this->db->setQuery("SELECT operation FROM #__nwm_security_runs WHERE site=".$site." AND (state IN ('requesting','uncertain','queued','discovering','scanning','verifying') OR review_id<>'')",0,1)->loadResult();}
    public function start(int $site,array $options,string $op,bool $confirmed,?array $occurrence=null):string{
        return $this->lock($site,function()use($site,$options,$op,$confirmed,$occurrence){$s=$this->site($site);SecurityContract::operation($op);if(!$confirmed)throw new \RuntimeException('security_review_required');
            if($this->db->setQuery('SELECT operation FROM #__nwm_security_runs WHERE site='.$site.' AND operation='.$this->db->quote($op).' AND site_identity='.$this->db->quote($s['site_id']))->loadResult())return $op;
            if($this->pending($site))throw new \RuntimeException('security_busy');$fresh=$this->options($site);if(SecurityContract::hash($fresh)!==SecurityContract::hash($options))throw new \RuntimeException('security_scope_changed');
            $this->db->transactionStart(true);try{if($occurrence){$r=(object)($occurrence+['site'=>$site,'operation'=>$op]);$this->db->insertObject('#__nwm_security_occurrences',$r);}
                $r=(object)['operation'=>$op,'site'=>$site,'site_identity'=>$s['site_id'],'actor'=>(int)$this->user->id,'state'=>'requesting','issued_at'=>time(),'updated_at'=>time(),'scope_revision'=>$options['revision'],'receipt'=>'','reason'=>'','review_id'=>'','review_request'=>''];$this->db->insertObject('#__nwm_security_runs',$r);$this->db->transactionCommit(true);
            }catch(\Throwable $e){$this->db->transactionRollback(true);throw $e;}
            (new Audit($this->db))->record($site,$this->user,'security_requested','requested');
            try{$this->save($site,$op,$this->call($site,'security_start',['operation'=>$op,'issued_at'=>$r->issued_at,'scope_revision'=>$options['revision']]));}catch(\Throwable){$this->db->setQuery("UPDATE #__nwm_security_runs SET state='uncertain',reason='security_read_same',updated_at=".time().' WHERE operation='.$this->db->quote($op))->execute();}
            $this->prune($site);return $op;
        });
    }
    private function save(int $site,string $op,array $reply):void{
        $this->site($site);$r=SecurityContract::receipt($reply,$op);$prior=$this->db->setQuery('SELECT review_id FROM #__nwm_security_runs WHERE site='.$site.' AND operation='.$this->db->quote($op))->loadResult();$pending=in_array($r['review']['state'],['queued','verifying'],true)||($prior!==''&&$prior!==null&&$r['review']['state']==='none'&&$r['reason']!=='security_stop_requested');
        $reason=$pending&&$r['review']['state']==='none'?'security_review_uncertain':$r['reason'];$this->db->setQuery('UPDATE #__nwm_security_runs SET state='.$this->db->quote($r['status']).',receipt='.$this->db->quote(json_encode($r,JSON_THROW_ON_ERROR)).',reason='.$this->db->quote($reason).',updated_at='.time().($pending?'':",review_id='',review_request=''").' WHERE site='.$site.' AND operation='.$this->db->quote($op))->execute();
        if($r['status']==='complete')$this->alerts($site,$r);
    }
    private function alerts(int $site,array $r):void{
        $service=new Incidents($this->db,$this->user);$full=$r['coverage']==='complete';$changes=0;foreach(['modified','missing','added','unreviewed'] as $k)$changes+=$r['counts'][$k];
        // Recognition is not a new scan and cannot itself clear an incident.
        if($r['review']['state']==='none'){
            $this->observe($site,'security_files',$changes>0?true:($full?false:null),$r);
            if($r['scopes']['malware']){
                $this->observe($site,'security_indicators',$r['signals']['suspicious']>0?true:($full&&$r['av']['rule_skipped']===0?false:null),$r,'critical');
                $this->observe($site,'security_antivirus',$r['signals']['signature']>0?true:($full&&$r['av']['mode']==='clamav'&&$r['av']['fresh']&&$r['av']['errors']===0&&$r['av']['skipped']===0?false:null),$r,'critical');
            }
        }
    }
    private function observe(int $site,string $code,?bool $fault,array $r,string $severity='warning'):void{
        if($fault===null)return;$current=array_intersect_key($r['scopes'],array_flip(['core','extensions','added','uploads']));$old=$this->db->setQuery('SELECT scopes FROM #__nwm_security_alert_scopes WHERE site='.$site.' AND code='.$this->db->quote($code))->loadResult();$required=$old?json_decode($old,true,16,JSON_THROW_ON_ERROR):[];
        if($fault){foreach($required as $k=>$v)if($v)$current[$k]=true;$this->db->setQuery('INSERT INTO #__nwm_security_alert_scopes (site,code,scopes) VALUES ('.$site.','.$this->db->quote($code).','.$this->db->quote(json_encode($current,JSON_THROW_ON_ERROR)).') ON DUPLICATE KEY UPDATE scopes=VALUES(scopes)')->execute();}
        else foreach($required as $k=>$v)if($v&&!($current[$k]??false))return;
        (new Incidents($this->db,$this->user))->observe($site,$code,$fault,$severity);
    }
    public function refresh(int $site,string $op,bool $confirmed,bool $cancel=false):array{return $this->lock($site,function()use($site,$op,$confirmed,$cancel){if(!$confirmed)throw new \RuntimeException('security_review_required');$this->report($site,$op);$this->save($site,$op,$this->call($site,$cancel?'security_cancel':'security_status',['operation'=>$op]));return $this->report($site,$op);});}
    public function review(int $site,string $op,string $id,string $hash,array $groups,string $reason,bool $confirmed):void{
        $this->lock($site,function()use($site,$op,$id,$hash,$groups,$reason,$confirmed){SiteAccess::permit($this->user,$site,'nwm.securityreview');if(!$this->user->authorise('core.admin','com_nicodewebmonitor')||!$confirmed||!preg_match('/^review-[a-f0-9]{32}$/D',$id))throw new \RuntimeException('security_review_required');
            $r=$this->report($site,$op);$reason=SecurityContract::text($reason,240);if(!$r['result']||$r['result']['review_hash']!==$hash||!array_is_list($groups)||!$groups||count($groups)>20||mb_strlen($reason)<8)throw new \RuntimeException('security_review_changed');
            foreach($groups as $g){$known=false;foreach($r['result']['groups'] as $row)if($row['id']===$g&&$row['reviewable'])$known=true;if(!$known)throw new \RuntimeException('security_review_required');}
            if(!$this->options($site)['scopes']['remote_review'])throw new \RuntimeException('security_remote_review_denied');$fields=['operation'=>$op,'review_id'=>$id,'review_hash'=>$hash,'groups'=>$groups,'reason'=>$reason];
            $prior=$this->db->setQuery('SELECT review_id,review_request FROM #__nwm_security_runs WHERE operation='.$this->db->quote($op))->loadAssoc();if($prior['review_id']!=='')throw new \RuntimeException('security_busy');
            $this->db->setQuery('UPDATE #__nwm_security_runs SET review_id='.$this->db->quote($id).',review_request='.$this->db->quote(json_encode($fields,JSON_THROW_ON_ERROR)).',updated_at='.time().' WHERE operation='.$this->db->quote($op))->execute();
            try{$reply=$this->call($site,'security_review',$fields);if(($reply['review']['state']??'')==='none')throw new \RuntimeException('security_review_changed');$this->save($site,$op,$reply);}catch(\Throwable){$this->db->setQuery("UPDATE #__nwm_security_runs SET reason='security_review_uncertain' WHERE operation=".$this->db->quote($op))->execute();}
        });
    }
    private function prune(int $site):void{$rows=$this->history($site);$keep=array_column(array_slice($rows,0,100),'operation');if(!$keep)return;$this->db->setQuery('DELETE FROM #__nwm_security_runs WHERE site='.$site." AND state IN ('complete','failed','cancelled','revoked','interrupted') AND review_id='' AND (issued_at<".(time()-7776000).' OR operation NOT IN ('.implode(',',array_map([$this->db,'quote'],$keep)).'))')->execute();}
    public function policy(int $site):array{$this->site($site);$r=$this->db->setQuery('SELECT * FROM #__nwm_security_policies WHERE site='.$site)->loadAssoc();if(!$r)return ['enabled'=>false,'revision'=>'','state'=>'disabled','reason'=>'','definition'=>['frequency'=>'manual','timezone'=>'UTC','hour'=>'04:00','weekday'=>1,'vulnerabilities'=>true]];$r['definition']=json_decode($r['definition'],true,24,JSON_THROW_ON_ERROR);return $r;}
    public function savePolicy(int $site,array $d,string $expected,bool $confirmed):void{
        $this->site($site);if(!$confirmed||!$this->user->authorise('core.admin','com_nicodewebmonitor'))throw new \RuntimeException('security_review_required');
        if(!in_array($d['frequency']??'',['manual','daily','weekly'],true)||!in_array($d['timezone']??'',\DateTimeZone::listIdentifiers(),true)||!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D',$d['hour']??'')||!is_int($d['weekday']??null)||$d['weekday']<1||$d['weekday']>7||!is_bool($d['vulnerabilities']??null))throw new \RuntimeException('security_invalid_schedule');
        $options=$d['frequency']==='manual'?[]:$this->options($site);$d['options']=$options;$d['starts_at']=time();
        $this->lock($site,function()use($site,$d,$expected){if($this->policy($site)['revision']!==$expected)throw new \RuntimeException('security_scope_changed');if($d['frequency']!=='manual'&&$this->pending($site))throw new \RuntimeException('security_busy');$r=(object)['site'=>$site,'actor'=>(int)$this->user->id,'enabled'=>(int)($d['frequency']!=='manual'),'definition'=>json_encode($d,JSON_THROW_ON_ERROR),'revision'=>bin2hex(random_bytes(32)),'state'=>$d['frequency']==='manual'?'disabled':'active','reason'=>'','updated_at'=>time()];$this->db->setQuery('INSERT INTO #__nwm_security_policies ('.implode(',',array_keys((array)$r)).') VALUES ('.implode(',',array_map(fn($v)=>$this->db->quote((string)$v),(array)$r)).') ON DUPLICATE KEY UPDATE '.implode(',',array_map(fn($k)=>$k.'=VALUES('.$k.')',array_diff(array_keys((array)$r),['site']))))->execute();});
    }
    public static function period(array $d,int $now):?string{
        $z=new \DateTimeZone($d['timezone']);$local=(new \DateTimeImmutable('@'.$now))->setTimezone($z);if($d['frequency']==='manual'||($d['frequency']==='weekly'&&(int)$local->format('N')!==$d['weekday']))return null;
        $wall=$local->format('Y-m-d').' '.$d['hour'].':00';$due=(new \DateTimeImmutable($wall,$z))->getTimestamp();$utc=strtotime($wall.' UTC');
        // A repeated wall-clock hour uses its first occurrence; the period key remains the local day/week.
        foreach($z->getTransitions($now-172800,$now+172800)?:[] as $t){$candidate=$utc-$t['offset'];if((new \DateTimeImmutable('@'.$candidate))->setTimezone($z)->format('Y-m-d H:i:s')===$wall)$due=min($due,$candidate);}
        if($now<$due||$due<($d['starts_at']??0))return null;return $d['frequency']==='weekly'?$local->format('o-\WW'):$local->format('Y-m-d');
    }
    public function tick():array{
        $r=$this->db->setQuery("SELECT site,actor,operation FROM #__nwm_security_runs WHERE state IN ('requesting','uncertain','queued','discovering','scanning','verifying') OR review_id<>'' ORDER BY updated_at,operation",0,1)->loadAssoc();
        if($r){$c=new self($this->db,$this->vault,new User((int)$r['actor']),$this->request);try{$c->refresh((int)$r['site'],$r['operation'],true);}catch(\Throwable){$this->db->setQuery('UPDATE #__nwm_security_runs SET updated_at='.time().' WHERE operation='.$this->db->quote($r['operation']))->execute();}}
        $rows=$this->db->setQuery('SELECT * FROM #__nwm_security_policies WHERE enabled=1 ORDER BY updated_at,site',0,10)->loadAssocList();foreach($rows as $p){$site=(int)$p['site'];$this->db->setQuery('UPDATE #__nwm_security_policies SET updated_at='.time().' WHERE site='.$site)->execute();try{$d=json_decode($p['definition'],true,24,JSON_THROW_ON_ERROR);$period=self::period($d,time());if(!$period)continue;if($this->db->setQuery('SELECT site FROM #__nwm_security_occurrences WHERE site='.$site.' AND period='.$this->db->quote($period).' AND revision='.$this->db->quote($p['revision']))->loadResult())continue;$c=new self($this->db,$this->vault,new User((int)$p['actor']),$this->request);if($c->pending($site))continue;
                $c->start($site,$d['options'],'security-'.substr(hash('sha256',$site.':'.$period.':'.$p['revision']),0,32),true,['period'=>$period,'revision'=>$p['revision']]);
            }catch(\Throwable){$this->db->setQuery("UPDATE #__nwm_security_policies SET enabled=0,state='paused',reason='security_scope_changed' WHERE site=".$site)->execute();}
            $this->db->setQuery('UPDATE #__nwm_security_policies SET updated_at='.time().' WHERE site='.$site)->execute();break;
        }return ['status'=>'checked'];
    }
    public function vulnerabilityTick():array{
        foreach($this->db->setQuery('SELECT * FROM #__nwm_security_policies WHERE enabled=1 ORDER BY updated_at,site',0,10)->loadAssocList() as $p){$this->db->setQuery('UPDATE #__nwm_security_policies SET updated_at='.time().' WHERE site='.(int)$p['site'])->execute();$d=json_decode($p['definition'],true,24,JSON_THROW_ON_ERROR);$period=self::period($d,time());if(!$period||!$d['vulnerabilities'])continue;$period.='-vel';if($this->db->setQuery('SELECT site FROM #__nwm_security_occurrences WHERE site='.(int)$p['site'].' AND period='.$this->db->quote($period).' AND revision='.$this->db->quote($p['revision']))->loadResult())continue;
            try{$actor=new User((int)$p['actor']);SiteAccess::permit($actor,(int)$p['site'],'nwm.security');$r=(object)['site'=>(int)$p['site'],'period'=>$period,'revision'=>$p['revision'],'operation'=>''];$this->db->insertObject('#__nwm_security_occurrences',$r);(new SecurityVulnerabilities($this->db,$this->vault,$actor))->refresh((int)$p['site'],true);}catch(\Throwable){return ['status'=>'attention_required'];}return ['status'=>'checked'];
        }return ['status'=>'idle'];
    }
}
