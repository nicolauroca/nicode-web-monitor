<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;

/** Local approval binds the provider plan AND the site's shared protection policy. */
final class ProtectedUpdate
{
    public function __construct(private DatabaseInterface $db,private CredentialVault $vault,private User $user,private string $kind,private ?MaintenanceProtection $guard=null)
    {if(!in_array($kind,['update','core'],true))throw new \InvalidArgumentException('Invalid update kind');}
    private function protection():MaintenanceProtection{return $this->guard??new MaintenanceProtection($this->db,$this->vault,$this->user,kind:$this->kind);}
    private function record(string $operation):array
    {
        if(!preg_match('/^[a-z0-9-]{8,64}$/D',$operation))throw new \InvalidArgumentException('Invalid operation');
        $table=$this->kind==='core'?'#__nwm_core_update_operations':'#__nwm_update_operations';
        $row=$this->db->setQuery('SELECT * FROM '.$table.' WHERE operation='.$this->db->quote($operation))->loadAssoc();if(!$row)throw new \RuntimeException('Operation missing');
        SiteAccess::permit($this->user,(int)$row['site'],$this->kind==='core'?'nwm.coreupdate':'nwm.update');
        $identity=$this->db->setQuery('SELECT site_id FROM #__nwm_sites WHERE id='.(int)$row['site'])->loadResult();if($identity!==$row['site_id'])throw new \RuntimeException('Site enrollment changed');
        return $row;
    }
    public function capture(string $operation,int $site,int $expiresAt=0):void{$this->protection()->capture($operation,$site,$expiresAt);}
    public function site(string $operation):int{return (int)$this->record($operation)['site'];}
    public function approvalHash(string $operation):string
    {
        $row=$this->record($operation);$receipt=json_decode($row['receipt'],true);
        $provider=$this->kind==='core'?CorePlan::hash($receipt['plan']??[]):UpdateReview::validate($receipt)['review']['hash'];
        return DeploymentPlan::hash(['kind'=>$this->kind,'operation'=>$operation,'provider'=>$provider,'protection'=>$this->protection()->review($operation)['hash']]);
    }
    public function view(string $operation):array
    {
        $row=$this->record($operation);$view=$this->protection()->review($operation);
        try{$view['approval_hash']=$this->approvalHash($operation);}catch(\Throwable){$view['approval_hash']='';}
        if(in_array($row['status'],['ready','prepared'],true)){try{$this->assertPlan($row);}catch(\Throwable){$view['pre_ready']=false;$view['pre_state']='preparation_expired';}}
        return $view;
    }
    private function assertPlan(array $row):void
    {
        $receipt=json_decode($row['receipt'],true);
        if($this->kind==='update'){
            if($row['status']!=='prepared')throw new \RuntimeException('Prepared review required');
            $review=UpdateReview::validate($receipt)['review'];
            if($review['expires_at']<time()||!$review['offline']||!$review['maintenance_available'])throw new \RuntimeException('Review expired or changed');
        }else{
            if($row['status']!=='ready')throw new \RuntimeException('Unqueued core plan required');CorePlan::clean($receipt['plan']??[]);
            $until=(int)$this->protection()->state($row['operation'])['expires_at'];
            if($until<time()||$until>time()+960)throw new \RuntimeException('Core preparation expired');
        }
    }
    public function preflight(string $operation,?string $approvalHash):void
    {
        $row=$this->record($operation);$this->assertPlan($row);
        if(!is_string($approvalHash)||!hash_equals($this->approvalHash($operation),$approvalHash))throw new \RuntimeException('Approval changed');
        $this->protection()->unchanged($operation);
        if($this->protection()->readiness($operation)!=='ready')throw new \RuntimeException('Backup protection required');
    }
    /** Explicit POST advances at most one backup step or one public page. No installation. */
    public function progress(string $operation,string $approvalHash,bool $confirmed,bool $post=false):string
    {
        if(!$confirmed||!DurableDispatch::ready($this->db))throw new \RuntimeException('Confirmation and autocommit required');
        $prefix=$this->kind==='core'?'nwm-core-update:':'nwm-update:';
        $lock=$this->db->quote($prefix.substr(hash('sha256',$this->db->getPrefix().JPATH_ROOT.$operation),0,48));
        if(!(int)$this->db->setQuery('SELECT GET_LOCK('.$lock.',0)')->loadResult())throw new \RuntimeException('Operation busy');
        try{
            $row=$this->record($operation);
            if($post){
                if($row['status']!==($this->kind==='core'?'verified':'updated'))throw new \RuntimeException('Technical verification required');
                // Post-install observations need no new install approval, but do require the exact protection snapshot.
                if(!hash_equals($this->protection()->review($operation)['hash'],$approvalHash))throw new \RuntimeException('Protection changed');
                return $this->protection()->after($operation,true,true);
            }
            $this->assertPlan($row);if(!hash_equals($this->approvalHash($operation),$approvalHash))throw new \RuntimeException('Approval changed');
            return $this->protection()->before($operation);
        }finally{$this->db->setQuery('SELECT RELEASE_LOCK('.$lock.')')->loadResult();}
    }
    public function verified(string $operation):void{$this->record($operation);$this->protection()->verified($operation);}
    public function postStatus(string $operation):string
    {
        $row=$this->record($operation);if($row['status']!==($this->kind==='core'?'verified':'updated'))return 'verification_required';
        try{return $this->protection()->after($operation);}catch(\Throwable){return 'blocked';}
    }
    public function cancelReservation(string $operation):void{$this->record($operation);$this->protection()->cancel($operation);}
}
