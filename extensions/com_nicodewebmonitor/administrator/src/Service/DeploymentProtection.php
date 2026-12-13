<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\CMS\User\User;use Joomla\Database\DatabaseInterface;

/** Local site permissions remain authoritative; Central policy can only add deployment restrictions. */
final class DeploymentProtection
{
    public function __construct(private DatabaseInterface $db,private CredentialVault $vault,private User $user,private ?\Closure $backupRequest=null,private ?PageChecks $pages=null,private ?ControlClient $client=null){}
    public function policy(int $site): array
    {
        SiteAccess::permit($this->user,$site,'nwm.deploy');$value=$this->db->setQuery('SELECT policy FROM #__nwm_maintenance_policies WHERE site='.$site)->loadResult();
        return $value?self::validate(json_decode($value,true,16,JSON_THROW_ON_ERROR)):['backup_mode'=>'manual','profile'=>0,'maximum_age'=>86400,'page_checks'=>false];
    }
    public static function validate(array $value):array
    {
        if(array_keys($value)!==['backup_mode','profile','maximum_age','page_checks']||!in_array($value['backup_mode'],['manual','recent','before_each'],true)||!is_int($value['profile'])||$value['profile']<0||($value['backup_mode']!=='manual'&&$value['profile']<1)||!in_array($value['maximum_age'],[900,3600,21600,86400],true)||!is_bool($value['page_checks']))throw new \InvalidArgumentException('invalid_maintenance_policy');
        return $value;
    }
    public function save(int $site,array $policy,bool $confirmed):void
    {
        SiteAccess::permit($this->user,$site,'nwm.deploy');if(!$this->user->authorise('core.admin','com_nicodewebmonitor')||!$confirmed)throw new \RuntimeException('Protection approval required');$policy=self::validate($policy);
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
    public function capture(string $operation,int $site):void
    {
        $row=(object)['operation'=>$operation,'site'=>$site,'policy'=>json_encode($this->snapshot($site),JSON_THROW_ON_ERROR)];$this->db->insertObject('#__nwm_deployment_protection',$row);
    }
    public function state(string $operation):array
    {
        if(!preg_match('/^deploy-[a-f0-9]{32}$/D',$operation))throw new \InvalidArgumentException('Invalid operation');
        $row=$this->db->setQuery('SELECT * FROM #__nwm_deployment_protection WHERE operation='.$this->db->quote($operation))->loadAssoc();if(!$row)throw new \RuntimeException('Protection missing');SiteAccess::permit($this->user,(int)$row['site'],'nwm.deploy');return $row;
    }
    public function review(string $operation):array
    {
        $row=$this->state($operation);$snapshot=json_decode($row['policy'],true,16,JSON_THROW_ON_ERROR);
        return ['snapshot'=>$snapshot,'state'=>$row['state'],'backup_operation'=>$row['backup_operation'],'verified_at'=>(int)$row['verified_at']];
    }
    public function unchanged(string $operation):array
    {
        $row=$this->state($operation);$snapshot=$this->snapshot((int)$row['site']);if(!hash_equals(DeploymentPlan::hash(json_decode($row['policy'],true)),DeploymentPlan::hash($snapshot)))throw new \RuntimeException('Protection policy changed');
        if($snapshot['policy']['page_checks']&&(!$this->checks()->allowed((int)$row['site'])||$this->checks()->readiness((int)$row['site'])['state']==='authority_changed'))throw new \RuntimeException('Page consent required');return $snapshot['policy'];
    }
    private function result(string $operation,string $state):string
    {
        $this->db->setQuery('UPDATE #__nwm_deployment_protection SET state='.$this->db->quote($state).' WHERE operation='.$this->db->quote($operation))->execute();return $state;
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
                $current=$this->db->setQuery('SELECT backup_operation FROM #__nwm_deployment_protection WHERE operation='.$this->db->quote($operation).' FOR UPDATE')->loadResult();
                if($current===''){$op=$provider->reserve($site,$policy['profile'],true);$this->db->setQuery('UPDATE #__nwm_deployment_protection SET backup_operation='.$this->db->quote($op).',backup_reserved_at='.time().' WHERE operation='.$this->db->quote($operation))->execute();}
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
        $this->state($operation);$this->db->setQuery('UPDATE #__nwm_deployment_protection SET verified_at='.time().' WHERE operation='.$this->db->quote($operation).' AND verified_at=0')->execute();
    }
    public function cancel(string $operation):void
    {
        $row=$this->state($operation);if($row['backup_operation']!=='')(new ProviderBackups($this->db,$this->user,new GuidedMaintenance($this->db,$this->vault,$this->user,$this->client),$this->backupRequest))->cancelReservation($row['backup_operation'],true);
    }
    public function after(string $operation,bool $run=false,bool $fresh=false):string
    {
        $policy=$this->unchanged($operation);$row=$this->state($operation);if(!(int)$row['verified_at'])return $this->result($operation,'verification_required');
        if(!$fresh&&$row['state']==='passed')return 'passed';
        if(!$policy['page_checks'])return $this->result($operation,'passed');
        $ready=$this->checks()->readiness((int)$row['site'],(int)$row['verified_at']);
        if($run&&in_array($ready['state'],['pending','failed'],true)&&$ready['pending']){$this->checks()->run((int)$row['site'],$ready['pending'][0],true);$ready=$this->checks()->readiness((int)$row['site'],(int)$row['verified_at']);}
        return $this->result($operation,$ready['state']==='passed'?'passed':'page_checks_required');
    }
}
