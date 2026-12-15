<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;

/** Persist request identity before sending. Polling only retrieves the same observation. */
final class IntegrityCoordinator
{
    public function __construct(private DatabaseInterface $db,private CredentialVault $vault,private User $user,private ?\Closure $request=null){}
    private function permit(int $site):array{SiteAccess::permit($this->user,$site,'nwm.integrity');$r=$this->db->setQuery('SELECT * FROM #__nwm_sites WHERE id='.$site)->loadAssoc();if(!$r)throw new \RuntimeException('Site missing');return $r;}
    public function view(int $site):?array{
        $s=$this->permit($site);$r=$this->db->setQuery('SELECT * FROM #__nwm_integrity_reports WHERE site='.$site)->loadAssoc();if(!$r||$r['site_identity']!==$s['site_id'])return null;
        $r['result']=$r['result']!==''?CoreIntegrity::receipt(json_decode($r['result'],true,32,JSON_THROW_ON_ERROR),$r['operation']):null;return $r;
    }
    private function call(int $site,string $action,string $op):array{
        if($this->request)return ($this->request)($site,$action,['operation'=>$op],$action!=='integrity_status');
        return (new GuidedMaintenance($this->db,$this->vault,$this->user,new ControlClient(timeoutMs:5000)))->call($site,'integrity',$action,['operation'=>$op],$action!=='integrity_status',true);
    }
    private function lock(int $site,\Closure $f):mixed{
        if(!DurableDispatch::ready($this->db))throw new \RuntimeException('Autocommit required');$key=$this->db->quote('nwm-integrity:'.substr(hash('sha256',$this->db->getPrefix().JPATH_ROOT.':'.$site),0,40));if(!(int)$this->db->setQuery('SELECT GET_LOCK('.$key.',0)')->loadResult())throw new \RuntimeException('Scan busy');try{return $f();}finally{$this->db->setQuery('SELECT RELEASE_LOCK('.$key.')')->loadResult();}
    }
    public function start(int $site,bool $confirmed):void{
        $this->lock($site,function()use($site,$confirmed){$s=$this->permit($site);if(!$confirmed)throw new \RuntimeException('Confirmation required');$old=$this->view($site);
            if($old&&in_array($old['status'],['requesting','uncertain','queued','scanning'],true))throw new \RuntimeException('Resolve current scan');
            $op='integrity-'.bin2hex(random_bytes(16));$this->db->setQuery('DELETE FROM #__nwm_integrity_reports WHERE site='.$site)->execute();
            $row=(object)['site'=>$site,'site_identity'=>$s['site_id'],'operation'=>$op,'actor'=>(int)$this->user->id,'status'=>'requesting','result'=>'','updated_at'=>time()];$this->db->insertObject('#__nwm_integrity_reports',$row);
            (new Audit($this->db))->record($site,$this->user,'integrity_requested','requested');
            try{$this->save($site,$op,$this->call($site,'integrity_start',$op));}catch(\Throwable){$this->db->setQuery("UPDATE #__nwm_integrity_reports SET status='uncertain',updated_at=".time().' WHERE site='.$site.' AND operation='.$this->db->quote($op))->execute();throw new \RuntimeException('Read current scan');}
        });
    }
    private function save(int $site,string $op,array $reply):void{
        $r=CoreIntegrity::receipt($reply,$op);$this->permit($site);$this->db->setQuery('UPDATE #__nwm_integrity_reports SET status='.$this->db->quote($r['status']).',result='.$this->db->quote(json_encode($r,JSON_THROW_ON_ERROR)).',updated_at='.time().' WHERE site='.$site.' AND operation='.$this->db->quote($op))->execute();
    }
    public function refresh(int $site,bool $confirmed,bool $cancel=false):void{
        $this->lock($site,function()use($site,$confirmed,$cancel){if(!$confirmed)throw new \RuntimeException('Confirmation required');$r=$this->view($site);if(!$r)throw new \RuntimeException('Scan missing');$this->save($site,$r['operation'],$this->call($site,$cancel?'integrity_cancel':'integrity_status',$r['operation']));});
    }
    public function tick():array{
        $r=$this->db->setQuery("SELECT site,actor FROM #__nwm_integrity_reports WHERE status IN ('requesting','uncertain','queued','scanning') ORDER BY updated_at,site",0,1)->loadAssoc();if(!$r)return ['status'=>'idle'];
        $actor=new User((int)$r['actor']);$coordinator=new self($this->db,$this->vault,$actor);try{$coordinator->refresh((int)$r['site'],true);}catch(\Throwable){$this->db->setQuery('UPDATE #__nwm_integrity_reports SET updated_at='.time().' WHERE site='.(int)$r['site'])->execute();return ['status'=>'attention_required'];}return ['status'=>'checked'];
    }
}
