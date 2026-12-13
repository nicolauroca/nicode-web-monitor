<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\CMS\User\User;use Joomla\Database\DatabaseInterface;

/** Fixed recurring backup profiles; atomic period-to-job handoff, no replay of uncertain backups. */
final class BackupSchedules
{
    public const FREQUENCIES=[3600=>'Cada hora',21600=>'Cada seis horas',86400=>'Cada día',604800=>'Cada semana'];
    public function __construct(private DatabaseInterface $db,private CredentialVault $vault,private User $user) {}
    public function create(int $site,int $profile,int $frequency,bool $confirmed): void
    {
        SiteAccess::permit($this->user,$site,'nwm.backup');
        if(!$confirmed||$profile<1||!isset(self::FREQUENCIES[$frequency]))throw new \InvalidArgumentException('Confirm backup frequency');
        if((int)$this->db->setQuery('SELECT COUNT(*) FROM #__nwm_backup_schedules WHERE site='.$site)->loadResult()>=20)throw new \RuntimeException('Backup plan limit');
        if((int)$this->db->setQuery('SELECT COUNT(*) FROM #__nwm_backup_schedules')->loadResult()>=1000)throw new \RuntimeException('Backup plan limit');
        $row=(object)['site'=>$site,'actor'=>(int)$this->user->id,'profile'=>$profile,'frequency'=>$frequency,'next_run'=>time()];$this->db->insertObject('#__nwm_backup_schedules',$row);
    }
    public function recent(int $site): array { SiteAccess::permit($this->user,$site,'nwm.backup');return $this->db->setQuery('SELECT * FROM #__nwm_backup_schedules WHERE site='.$site.' ORDER BY id DESC',0,20)->loadAssocList(); }
    public function toggle(int $id,bool $enabled): void
    {
        $row=$this->db->setQuery('SELECT * FROM #__nwm_backup_schedules WHERE id='.$id)->loadAssoc();if(!$row)throw new \RuntimeException('Plan missing');
        SiteAccess::permit($this->user,(int)$row['site'],'nwm.backup');
        if((int)$row['actor']!==(int)$this->user->id&&!$this->user->authorise('core.admin','com_nicodewebmonitor'))throw new \RuntimeException('Access denied',403);
        $this->db->setQuery('UPDATE #__nwm_backup_schedules SET enabled='.($enabled?1:0).' WHERE id='.$id)->execute();
    }
    public function freshness(int $site,int $profile,int $maximumAge): array
    {
        SiteAccess::permit($this->user,$site);$at=(int)$this->db->setQuery('SELECT MAX(completed_at) FROM #__nwm_backup_completions WHERE site='.$site.' AND profile='.$profile)->loadResult();
        return ['completed_at'=>$at?:null,'recent'=>$at>0&&$at>=time()-$maximumAge&&$at<=time()+60];
    }
    public function run(): array
    {
        if($this->user->guest||$this->user->block||!$this->user->authorise('core.admin','com_nicodewebmonitor')||!DurableDispatch::ready($this->db))throw new \RuntimeException('Task owner unavailable');
        $lock=$this->db->quote('nwm-backup-plans:'.substr(hash('sha256',JPATH_ROOT.$this->db->getPrefix()),0,32));if(!(int)$this->db->setQuery('SELECT GET_LOCK('.$lock.',0)')->loadResult())return ['status'=>'busy'];
        try{
            $all=$this->db->setQuery('SELECT p.*,b.last_completed FROM #__nwm_backup_schedules p LEFT JOIN (SELECT site,profile,MAX(completed_at) AS last_completed FROM #__nwm_backup_completions GROUP BY site,profile) b ON b.site=p.site AND b.profile=p.profile WHERE p.enabled=1 ORDER BY p.next_run,p.id',0,1001)->loadAssocList();
            if(count($all)>1000)throw new \RuntimeException('Backup plan limit');$plans=[];$faults=[];$actors=[];
            foreach($all as $plan){
                $site=(int)$plan['site'];$actor=$actors[(int)$plan['actor']]??=new User((int)$plan['actor']);
                if(!SiteAccess::allows($actor,$site,'nwm.backup')||!SiteAccess::allows($this->user,$site)){$this->db->setQuery("UPDATE #__nwm_backup_schedules SET enabled=0,state='revoked' WHERE id=".(int)$plan['id'])->execute();continue;}
                $at=(int)($plan['last_completed']??0);$faults[$site]=($faults[$site]??false)||$at<time()-2*(int)$plan['frequency']||$at>time()+60;
                if((int)$plan['next_run']<=time())$plans[]=$plan;
            }
            foreach($faults as $site=>$fault)if(SiteAccess::allows($this->user,(int)$site,'nwm.monitor'))(new Incidents($this->db,$this->user))->observe((int)$site,'backup_stale',$fault);
            foreach($plans as $plan){
                $site=(int)$plan['site'];$actor=new User((int)$plan['actor']);$id=(int)$plan['id'];
                if(!SiteAccess::allows($actor,$site,'nwm.backup')||!SiteAccess::allows($this->user,$site)){ $this->db->setQuery("UPDATE #__nwm_backup_schedules SET enabled=0,state='revoked' WHERE id=".$id)->execute();continue; }
                if((int)$this->db->setQuery("SELECT COUNT(*) FROM #__nwm_jobs WHERE site=".$site." AND kind='backup' AND state IN ('pending','paused','provider_started','uncertain')")->loadResult()){
                    $this->db->setQuery("UPDATE #__nwm_backup_schedules SET state='waiting_existing' WHERE id=".$id)->execute();continue;
                }
                $this->db->transactionStart(true);try{
                    $current=$this->db->setQuery('SELECT enabled,next_run FROM #__nwm_backup_schedules WHERE id='.$id.' FOR UPDATE')->loadAssoc();
                    if(!$current||(int)$current['enabled']!==1||(int)$current['next_run']>time()){$this->db->transactionRollback(true);continue;}
                    (new Jobs($this->db,$this->vault,$actor))->enqueue([$site],'backup',['profile'=>(int)$plan['profile']],time(),true);
                    $job=(int)$this->db->insertid();$next=time()+(int)$plan['frequency'];
                    $this->db->setQuery("UPDATE #__nwm_backup_schedules SET state='queued',last_job=".$job.',next_run='.$next.' WHERE id='.$id)->execute();$this->db->transactionCommit(true);
                    return ['status'=>'complete','scheduled'=>1];
                }catch(\Throwable $e){$this->db->transactionRollback(true);throw $e;}
            }
            return ['status'=>'idle','scheduled'=>0];
        }finally{$this->db->setQuery('SELECT RELEASE_LOCK('.$lock.')')->loadResult();}
    }
}
