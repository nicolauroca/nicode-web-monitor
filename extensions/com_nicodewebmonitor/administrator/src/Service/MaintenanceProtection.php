<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\CMS\User\User;use Joomla\Database\DatabaseInterface;

/** Shared restrictions for packages, extension offers and Joomla core; never grants remote authority. */
final class MaintenanceProtection
{
    public function __construct(private DatabaseInterface $db,private CredentialVault $vault,private User $user,private ?\Closure $backupRequest=null,private ?PageChecks $pages=null,private ?ControlClient $client=null,private string $kind='deployment')
    {if(!in_array($kind,['deployment','update','core','lifecycle'],true))throw new \InvalidArgumentException('Invalid protection kind');}
    private function permission():string{return ['deployment'=>'nwm.deploy','update'=>'nwm.update','core'=>'nwm.coreupdate','lifecycle'=>'nwm.lifecycle'][$this->kind];}
    private function where(string $operation):string{return 'kind='.$this->db->quote($this->kind).' AND operation='.$this->db->quote($operation);}
    public function policy(int $site): array
    {
        SiteAccess::permit($this->user,$site,$this->permission());$value=$this->db->setQuery('SELECT policy FROM #__nwm_maintenance_policies WHERE site='.$site)->loadResult();
        return $value?self::validate(json_decode($value,true,16,JSON_THROW_ON_ERROR)):['backup_mode'=>'manual','profile'=>0,'maximum_age'=>86400,'page_checks'=>false];
    }
    public static function validate(array $value):array
    {
        if(array_keys($value)!==['backup_mode','profile','maximum_age','page_checks']||!in_array($value['backup_mode'],['manual','recent','before_each'],true)||!is_int($value['profile'])||$value['profile']<0||($value['backup_mode']!=='manual'&&$value['profile']<1)||!in_array($value['maximum_age'],[900,3600,21600,86400],true)||!is_bool($value['page_checks']))throw new \InvalidArgumentException('invalid_maintenance_policy');
        return $value;
    }
    public function save(int $site,array $policy,bool $confirmed):void
    {
        SiteAccess::permit($this->user,$site,$this->permission());if(!$this->user->authorise('core.admin','com_nicodewebmonitor')||!$confirmed)throw new \RuntimeException('Protection approval required');$policy=self::validate($policy);
        if($policy['backup_mode']!=='manual')SiteAccess::permit($this->user,$site,'nwm.backup');
        if($policy['page_checks']&&count(array_filter($this->checks()->definitions($site),static fn($r)=>$r['enabled']))===0)throw new \RuntimeException('Configure page checks first');
        $this->db->setQuery('INSERT INTO #__nwm_maintenance_policies (site,policy) VALUES ('.$site.','.$this->db->quote(json_encode($policy)).') ON DUPLICATE KEY UPDATE policy=VALUES(policy)')->execute();
        (new Audit($this->db))->record($site,$this->user,'deployment_policy','requested');
    }
    private function checks():PageChecks{return $this->pages??new PageChecks($this->db,$this->user);}
    private function snapshot(int $site):array
    {
        $policy=$this->policy($site);if($policy['backup_mode']!=='manual')SiteAccess::permit($this->user,$site,'nwm.backup');
        return ['policy'=>$policy,'checks_hash'=>$policy['page_checks']?$this->checks()->signature($site):''];
    }
    public function configurationHash(int $site):string{return DeploymentPlan::hash($this->snapshot($site));}
    public function capture(string $operation,int $site,int $expiresAt=0):void
    {
        if(!preg_match('/^[a-z0-9-]{8,64}$/D',$operation)||$expiresAt<0)throw new \InvalidArgumentException('Invalid operation');
        $identity=$this->db->setQuery('SELECT site_id FROM #__nwm_sites WHERE id='.$site)->loadResult();if(!$identity)throw new \RuntimeException('Site missing');
        $row=(object)['kind'=>$this->kind,'operation'=>$operation,'site'=>$site,'site_identity'=>$identity,'expires_at'=>$expiresAt,'policy'=>json_encode($this->snapshot($site),JSON_THROW_ON_ERROR)];$this->db->insertObject('#__nwm_operation_protection',$row);
    }
    public function state(string $operation):array
    {
        if(!preg_match('/^[a-z0-9-]{8,64}$/D',$operation))throw new \InvalidArgumentException('Invalid operation');
        $row=$this->db->setQuery('SELECT * FROM #__nwm_operation_protection WHERE '.$this->where($operation))->loadAssoc();if(!$row)throw new \RuntimeException('Protection missing');SiteAccess::permit($this->user,(int)$row['site'],$this->permission());return $row;
    }
    public function review(string $operation):array
    {
        $row=$this->state($operation);$snapshot=json_decode($row['policy'],true,16,JSON_THROW_ON_ERROR);
        $pre=$this->readiness($operation);$post='verification_required';
        try{if((int)$row['verified_at']){$this->unchanged($operation);$post=$row['state']==='passed'||!$snapshot['policy']['page_checks']?'passed':$this->checks()->readiness((int)$row['site'],(int)$row['verified_at']+1,(int)$row['verified_page_cursor'])['state'];}}catch(\Throwable){$post='blocked';}
        return ['snapshot'=>$snapshot,'hash'=>DeploymentPlan::hash(['kind'=>$this->kind,'operation'=>$operation,'site_identity'=>$row['site_identity'],'snapshot'=>$snapshot,'expires_at'=>(int)$row['expires_at']]),'state'=>$row['state'],'pre_state'=>$pre,'pre_ready'=>$pre==='ready','post_state'=>$post,'backup_operation'=>$row['backup_operation'],'verified_at'=>(int)$row['verified_at'],'expires_at'=>(int)$row['expires_at']];
    }
    public function unchanged(string $operation):array
    {
        $row=$this->state($operation);$identity=$this->db->setQuery('SELECT site_id FROM #__nwm_sites WHERE id='.(int)$row['site'])->loadResult();if($identity!==$row['site_identity'])throw new \RuntimeException('Site enrollment changed');
        $snapshot=$this->snapshot((int)$row['site']);if(!hash_equals(DeploymentPlan::hash(json_decode($row['policy'],true)),DeploymentPlan::hash($snapshot)))throw new \RuntimeException('Protection policy changed');
        if($snapshot['policy']['page_checks']&&(!$this->checks()->allowed((int)$row['site'])||$this->checks()->readiness((int)$row['site'])['state']==='authority_changed'))throw new \RuntimeException('Page consent required');return $snapshot['policy'];
    }
    private function result(string $operation,string $state):string
    {
        $this->db->setQuery('UPDATE #__nwm_operation_protection SET state='.$this->db->quote($state).' WHERE '.$this->where($operation))->execute();return $state;
    }
    /** Read-only guard for rendering/dispatch; never reserves or advances a backup. */
    public function readiness(string $operation):string
    {
        try{
            $policy=$this->unchanged($operation);$row=$this->state($operation);$site=(int)$row['site'];
            if($policy['backup_mode']==='manual')return 'ready';
            if($policy['backup_mode']==='recent')return (new BackupSchedules($this->db,$this->vault,$this->user))->freshness($site,$policy['profile'],$policy['maximum_age'])['recent']?'ready':'backup_required';
            if($row['backup_operation']==='')return 'backup_required';
            $backup=$this->db->setQuery('SELECT status,profile FROM #__nwm_provider_backups WHERE operation='.$this->db->quote($row['backup_operation']).' AND site='.$site)->loadAssoc();
            if(!$backup||(int)$backup['profile']!==$policy['profile'])return 'backup_required';
            if($backup['status']!=='complete')return in_array($backup['status'],['failed','not_found','cancelled'],true)?'backup_failed':($backup['status']==='uncertain'?'backup_uncertain':'backup_waiting');
            $at=(int)$this->db->setQuery('SELECT completed_at FROM #__nwm_backup_completions WHERE operation='.$this->db->quote($row['backup_operation']).' AND site='.$site.' AND profile='.$policy['profile'])->loadResult();
            return $at>0&&$at>=max(time()-$policy['maximum_age'],(int)$row['backup_reserved_at']-60)&&$at<=time()+60?'ready':'backup_required';
        }catch(\Throwable){return 'blocked';}
    }
    public function before(string $operation):string
    {
        $policy=$this->unchanged($operation);$row=$this->state($operation);$site=(int)$row['site'];
        if($policy['backup_mode']==='manual')return $this->result($operation,'ready');
        SiteAccess::permit($this->user,$site,'nwm.backup');
        if($policy['backup_mode']==='recent')return $this->result($operation,(new BackupSchedules($this->db,$this->vault,$this->user))->freshness($site,$policy['profile'],$policy['maximum_age'])['recent']?'ready':'backup_required');
        $provider=new ProviderBackups($this->db,$this->user,new GuidedMaintenance($this->db,$this->vault,$this->user,$this->client),$this->backupRequest);$op=$row['backup_operation'];
        if($op===''){
            $this->db->transactionStart(true);try{
                $current=$this->db->setQuery('SELECT backup_operation FROM #__nwm_operation_protection WHERE '.$this->where($operation).' FOR UPDATE')->loadResult();
                if($current===''){$op=$provider->reserve($site,$policy['profile'],true);$this->db->setQuery('UPDATE #__nwm_operation_protection SET backup_operation='.$this->db->quote($op).',backup_reserved_at='.time().' WHERE '.$this->where($operation))->execute();}
                $this->db->transactionCommit(true);
            }catch(\Throwable $e){$this->db->transactionRollback(true);throw $e;}
            return $this->result($operation,'backup_reserved');
        }
        $backup=$this->db->setQuery('SELECT * FROM #__nwm_provider_backups WHERE operation='.$this->db->quote($op).' AND site='.$site)->loadAssoc();if(!$backup)throw new \RuntimeException('Backup missing');
        if($backup['status']==='complete'){
            $at=(int)$this->db->setQuery('SELECT completed_at FROM #__nwm_backup_completions WHERE operation='.$this->db->quote($op).' AND site='.$site.' AND profile='.$policy['profile'])->loadResult();
            return $this->result($operation,$at>0&&$at>=max(time()-$policy['maximum_age'],(int)$row['backup_reserved_at']-60)&&$at<=time()+60?'ready':'backup_required');
        }
        if(in_array($backup['status'],['failed','not_found','cancelled'],true))return $this->result($operation,'backup_failed');
        try{if($backup['status']==='reserved')$provider->start($op,true);else $provider->step($op,$backup['status']==='running',true,(int)$backup['step']);}catch(\Throwable){return $this->result($operation,'backup_uncertain');}
        $status=$this->db->setQuery('SELECT status FROM #__nwm_provider_backups WHERE operation='.$this->db->quote($op))->loadResult();return $this->result($operation,$status==='uncertain'?'backup_uncertain':'backup_waiting');
    }
    public function verified(string $operation):void
    {
        $row=$this->state($operation);$cursor=(int)$this->db->setQuery('SELECT MAX(id) FROM #__nwm_page_observations WHERE site='.(int)$row['site'])->loadResult();
        $this->db->setQuery('UPDATE #__nwm_operation_protection SET verified_at='.time().',verified_page_cursor='.$cursor.' WHERE '.$this->where($operation).' AND verified_at=0')->execute();
    }
    public function cancel(string $operation):void
    {
        $row=$this->state($operation);if($row['backup_operation']!=='')(new ProviderBackups($this->db,$this->user,new GuidedMaintenance($this->db,$this->vault,$this->user,$this->client),$this->backupRequest))->cancelReservation($row['backup_operation'],true);
    }
    public function after(string $operation,bool $run=false,bool $fresh=false,int $budgetMs=10000):string
    {
        $policy=$this->unchanged($operation);$row=$this->state($operation);if(!(int)$row['verified_at'])return $this->result($operation,'verification_required');
        if(!$fresh&&$row['state']==='passed')return 'passed';
        if(!$policy['page_checks'])return $this->result($operation,'passed');
        $ready=$this->checks()->readiness((int)$row['site'],(int)$row['verified_at']+1,(int)$row['verified_page_cursor']);
        if($run&&in_array($ready['state'],['pending','failed'],true)&&$ready['pending']){$this->checks()->run((int)$row['site'],$ready['pending'][0],true,$budgetMs);$ready=$this->checks()->readiness((int)$row['site'],(int)$row['verified_at']+1,(int)$row['verified_page_cursor']);}
        return $this->result($operation,$ready['state']==='passed'?'passed':'page_checks_required');
    }
}
