<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\Database\DatabaseInterface;
use Joomla\CMS\User\User;
/** Deduplicated transitions. Unobserved periods never recover a fault. */
final class Incidents
{
    public function __construct(private DatabaseInterface $db,private User $user){}
    public function observe(int $site,string $code,?bool $fault,string $severity='warning'):void{
        SiteAccess::permit($this->user,$site,str_starts_with($code,'security_')||$code==='extension_vulnerabilities'?'nwm.security':($code==='quality'?'nwm.quality':'nwm.monitor'));
        if(!in_array($code,['security_files','security_indicators','security_antivirus','extension_vulnerabilities','public_http','tls_expiry','slow_response','inventory','php_support','joomla_support','updates','storage','backup_stale','page_checks','quality'],true)||!in_array($severity,['warning','critical'],true))throw new \InvalidArgumentException();
        if($fault===null)return;
        $this->db->transactionStart(true);try{
            // Serialize new and existing codes against their parent, including the first observation.
            if(!$this->db->setQuery('SELECT id FROM #__nwm_sites WHERE id='.$site.' FOR UPDATE')->loadResult())throw new \RuntimeException('Site missing');
            $old=$this->db->setQuery('SELECT * FROM #__nwm_incidents WHERE site='.$site.' AND code='.$this->db->quote($code))->loadAssoc();
            $state=$fault?'open':'recovered';
            if($old&&$old['state']===$state&&(!$fault||$old['severity']===$severity)){$this->db->transactionCommit(true);return;}
            if(!$old&&!$fault){$this->db->transactionCommit(true);return;}
            $now=time();$this->db->setQuery('DELETE FROM #__nwm_incidents WHERE site='.$site.' AND code='.$this->db->quote($code))->execute();
            { $insertRecord=(object)['site'=>$site,'code'=>$code,'state'=>$state,'severity'=>$severity,'opened_at'=>$fault?($old&&$old['state']==='open'?$old['opened_at']:$now):$old['opened_at'],'changed_at'=>$now]; $this->db->insertObject('#__nwm_incidents',$insertRecord); }
            { $insertRecord=(object)['site'=>$site,'code'=>$code,'state'=>$state,'severity'=>$severity,'created_at'=>$now]; $this->db->insertObject('#__nwm_incident_events',$insertRecord); }
            $this->db->transactionCommit(true);
        }catch(\Throwable $e){$this->db->transactionRollback(true);throw $e;}
    }
    public function recent(int $site):array{SiteAccess::permit($this->user,$site);$activity=$this->db->setQuery('SELECT enabled,last_at,state FROM #__nwm_admin_activity_settings WHERE site='.$site)->loadAssoc();$hide=!SiteAccess::allows($this->user,$site,'nwm.adminactivity')||!$activity||!(int)$activity['enabled']||(int)$activity['last_at']<time()-900||!in_array($activity['state'],['observed','syncing'],true);return $this->db->setQuery('SELECT id,code,state,severity,created_at FROM #__nwm_incident_events WHERE site='.$site.($hide?" AND LEFT(code,6)<>'admin_'":'').' ORDER BY id DESC',0,100)->loadAssocList();}
    public function evaluate(int $site,array $siteRow):void{
        $this->observe($site,'inventory',in_array($siteRow['check_state'],['recent_complete'],true)?false:($siteRow['check_state']==='never_checked'?null:true));
        // Cached software/storage data cannot prove either a fault or recovery today.
        if ($siteRow['check_state'] !== 'recent_complete') return;
        $health=SiteHealth::assess($siteRow,(new ReleaseCatalog($this->db))->read());
        foreach(['runtime'=>'php_support','joomla'=>'joomla_support','updates'=>'updates','storage'=>'storage'] as $key=>$code){
            $tone=$health['indicators'][$key]['tone']??'unknown';$this->observe($site,$code,in_array($tone,['danger','warning'],true)?true:($tone==='success'?false:null),$tone==='danger'?'critical':'warning');
        }
    }
}
