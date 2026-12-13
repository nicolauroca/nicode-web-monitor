<?php
/** @license GPL-2.0-or-later
 * @package Nicode.joomla.webmonitor
 */
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;

use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;

require_once __DIR__ . '/MaintenanceHistory.php';
require_once __DIR__ . '/DurableDispatch.php';

/** Central journal: persist uncertainty before effects and reconcile with a read after failure. */
final class CoreUpdateCoordinator
{
    public function __construct(private DatabaseInterface $db, private CredentialVault $vault,
        private User $user, private ?\Closure $transport = null,private ?MaintenanceProtection $protection=null) {}
    private function protection():ProtectedUpdate{return new ProtectedUpdate($this->db,$this->vault,$this->user,'core',$this->protection);}
    public function approvalHash(string $operation):string{return $this->protection()->approvalHash($operation);}

    private function permit(string $action = 'nwm.coreupdate'): void
    {
        if ($this->user->guest || $this->user->block
            || !$this->user->authorise('core.manage', 'com_nicodewebmonitor')
            || !$this->user->authorise($action, 'com_nicodewebmonitor')) {
            throw new \RuntimeException('Access denied', 403);
        }
    }

    private function site(int $id): array
    {
        SiteAccess::permit($this->user,$id,'nwm.coreupdate');
        $row = $this->db->setQuery('SELECT * FROM #__nwm_sites WHERE id=' . $id)->loadAssoc();
        if (!$row) { throw new \RuntimeException('Site not found'); }
        return $row;
    }

    /** Secret is separate from inventory and cryptographically bound to its purpose. */
    public function enroll(int $site, #[\SensitiveParameter] string $token): void
    {
        $this->permit(); $this->permit('core.admin');
        $row = $this->site($site);
        if (!preg_match('/^[a-f0-9]{64}$/D', $token)
            || hash_equals($this->vault->open($row['site_id'], $row['credential']), $token)) {
            throw new \InvalidArgumentException('Separate update credential required');
        }
        $backup = $this->db->setQuery('SELECT credential FROM #__nwm_backup_credentials WHERE site='.$site)->loadResult();
        if ($backup && hash_equals($this->vault->open($row['site_id'].':backup', $backup), $token)) {
            throw new \InvalidArgumentException('Separate update credential required');
        }
        $extension = $this->db->setQuery('SELECT credential FROM #__nwm_update_credentials WHERE site='.$site)->loadResult();
        if ($extension && hash_equals($this->vault->open($row['site_id'].':update', $extension), $token)) {
            throw new \InvalidArgumentException('Separate core credential required');
        }
        $actions=$this->db->setQuery('SELECT credential FROM #__nwm_action_credentials WHERE site='.$site)->loadResult();
        if($actions && hash_equals($this->vault->open($row['site_id'].':actions',$actions),$token))throw new \InvalidArgumentException('Separate maintenance credential required');
        $sealed = $this->vault->seal($row['site_id'] . ':core-update', $token);
        $this->db->setQuery('INSERT INTO #__nwm_core_update_credentials (site,credential) VALUES (' . $site . ',' . $this->db->quote($sealed)
            . ') ON DUPLICATE KEY UPDATE credential=VALUES(credential)')->execute();
    }

    /** Creating the journal is local only; the first remote step requires another explicit action. */
    public function begin(int $site, string $id, bool $confirmed,?array $plan=null,int $expiresAt=0): string
    {
        $this->permit();
        if (!$confirmed || !preg_match('/^[a-z0-9-]{8,64}$/D', $id)) { throw new \InvalidArgumentException('Confirmation required'); }
        $row = $this->site($site);
        if (!$this->db->setQuery('SELECT site FROM #__nwm_core_update_credentials WHERE site=' . $site)->loadResult()) {
            throw new \RuntimeException('Update credential unavailable');
        }
        $record = (object)['operation'=>$id, 'site'=>$site, 'site_id'=>$row['site_id'], 'status'=>'ready',
            'receipt'=>$plan===null?'':json_encode(['plan'=>CorePlan::clean($plan)],JSON_THROW_ON_ERROR), 'updated_at'=>time()];
        (new MaintenanceHistory($this->db))->write('core', $id, (int)$this->user->id, function () use ($record,$expiresAt) {
            $this->db->insertObject('#__nwm_core_update_operations', $record);
            $this->protection()->capture($record->operation,(int)$record->site,$expiresAt);
        });
        return $id;
    }

    /** Bounded display projection; never return credentials or raw receipts. */
    public function recent(?int $site=null): array
    {
        $this->permit();
        if($site!==null)SiteAccess::permit($this->user,$site,'nwm.coreupdate');
        $rows = $this->db->setQuery('SELECT operation,site,status,updated_at,receipt FROM #__nwm_core_update_operations'.($site!==null?' WHERE site='.(int)$site:'').' ORDER BY updated_at DESC,operation DESC', 0, 100)->loadAssocList();
        $rows=array_values(array_filter($rows,fn($row)=>SiteAccess::allows($this->user,(int)$row['site'],'nwm.coreupdate')));
        foreach ($rows as &$row) {
            $row['history'] = (new MaintenanceHistory($this->db))->recent('core', $row['operation']);
            try{$row['plan']=CorePlan::clean(json_decode($row['receipt'],true)['plan']??[]);}catch(\Throwable){}
            try{$row['protection']=$this->protection()->view($row['operation']);}catch(\Throwable){$row['protection']=['pre_ready'=>false,'post_state'=>'blocked','approval_hash'=>''];}
            unset($row['receipt']);
        }
        return $rows;
    }

    public function run(string $operation, bool $advance = false, bool $confirmed = false,?string $approvalHash=null): array
    {
        $this->permit();
        if (!preg_match('/^[a-z0-9-]{8,64}$/D', $operation) || ($advance && !$confirmed)) {
            throw new \InvalidArgumentException('Invalid operation or confirmation');
        }
        $lock = $this->db->quote('nwm-core-update:' . substr(hash('sha256', $this->db->getPrefix() . JPATH_ROOT . $operation), 0, 48));
        if ((int)$this->db->setQuery('SELECT GET_LOCK(' . $lock . ',0)')->loadResult() !== 1) {
            return ['ok'=>false, 'error'=>'operation_busy'];
        }
        try {
            $op = $this->db->setQuery('SELECT * FROM #__nwm_core_update_operations WHERE operation=' . $this->db->quote($operation))->loadAssoc();
            if (!$op) { return ['ok'=>false, 'error'=>'operation_unknown']; }
            if ($advance && !in_array($op['status'], ['ready'], true)) {
                return ['ok'=>false, 'error'=>'reconciliation_required_or_complete'];
            }
            $row = $this->site((int)$op['site']);
            if ($row['site_id'] !== $op['site_id']) { return ['ok'=>false, 'error'=>'identity_mismatch']; }
            $sealed = $this->db->setQuery('SELECT credential FROM #__nwm_core_update_credentials WHERE site=' . (int)$op['site'])->loadResult();
            try { $token = $this->vault->open($row['site_id'] . ':core-update', (string)$sealed); }
            catch (\Throwable) { return ['ok'=>false, 'error'=>'credential_unavailable']; }
            // Autocommit is required: a crash after dispatch must leave the durable uncertain marker.
            if (!DurableDispatch::ready($this->db)) {
                return ['ok'=>false, 'error'=>'autocommit_required'];
            }
            $approved=json_decode($op['receipt'],true)['plan']??null;
            if($advance&&!is_array($approved))return ['ok'=>false,'error'=>'core_plan_review_required'];
            if($advance){try{$this->protection()->preflight($operation,$approvalHash);}catch(\Throwable){return ['ok'=>false,'error'=>'protection_required'];}}
            if ($advance) { $this->save($operation, 'uncertain', $op['receipt']); }
            try {
                $args = [$row['base_url'], $row['address'], $row['site_id'], $token, $operation, $advance, $confirmed,false,$advance?CorePlan::hash($approved):null];
                if(($row['connection_type']??'https')==='local'){
                    $p=$this->db->setQuery("SELECT params FROM #__extensions WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor' AND enabled=1")->loadResult();$p=json_decode((string)$p,true);
                    if(!is_array($p)||($p['site_id']??'')!==$row['site_id']||!CapabilityPolicy::authenticate('core',$token,$p))throw new \RuntimeException('Local access denied');
                    $receipt=(new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\CoreDispatch($p['update_storage']??'',new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\MaintenanceGate($p['maintenance_storage']??'',JPATH_ROOT),JPATH_ROOT))->handle($operation,$advance,(bool)\Joomla\CMS\Factory::getConfig()->get('offline'),$advance?CorePlan::hash($approved):null);
                    $result=['ok'=>true,'receipt'=>['site_id'=>$row['site_id'],'operation'=>$operation,'scope'=>'core_update']+array_intersect_key($receipt,array_flip(['status','plan']))];
                }else $result = $this->transport ? ($this->transport)(...$args) : (new UpdateClient(scope: 'core_update'))->request(...$args);
            } catch (\Throwable) { $result = ['ok'=>false, 'error'=>'transport_failed', 'reconcile_required'=>$advance]; }
            if ($result['ok'] ?? false) {
                $receipt = $result['receipt']; // Validated and whitelisted by UpdateClient.
                if(is_array($approved)&&$receipt['plan']!==$approved)return ['ok'=>false,'error'=>'journal_conflict','reconcile_required'=>true];
                if ($op['status'] === 'verified' && $receipt['status'] !== 'verified') {
                    return ['ok'=>false,'error'=>'journal_conflict','reconcile_required'=>true];
                }
                $this->save($operation, $receipt['status'], json_encode($receipt, JSON_THROW_ON_ERROR));
                if($receipt['status']==='verified')$result['post_checks']=$this->protection()->postStatus($operation);
            }
            return $result;
        } finally {
            $this->db->setQuery('SELECT RELEASE_LOCK(' . $lock . ')')->loadResult();
        }
    }

    private function save(string $operation, string $status, string $receipt): void
    {
        (new MaintenanceHistory($this->db))->write('core', $operation, (int)$this->user->id, function () use ($operation, $status, $receipt) {
        $this->db->setQuery('UPDATE #__nwm_core_update_operations SET status=' . $this->db->quote($status)
            . ',receipt=' . $this->db->quote($receipt) . ',updated_at=' . time()
            . ' WHERE operation=' . $this->db->quote($operation))->execute();
        if($status==='verified')$this->protection()->verified($operation);
        });
    }
    public function cancel(string $operation,bool $confirmed):array{
        $this->permit();if(!preg_match('/^[a-z0-9-]{8,64}$/D',$operation))throw new \InvalidArgumentException();
        $lock=$this->db->quote('nwm-core-update:'.substr(hash('sha256',$this->db->getPrefix().JPATH_ROOT.$operation),0,48));if(!(int)$this->db->setQuery('SELECT GET_LOCK('.$lock.',0)')->loadResult())throw new \RuntimeException('Operation busy');
        try{return $this->cancelLocked($operation,$confirmed);}finally{$this->db->setQuery('SELECT RELEASE_LOCK('.$lock.')')->loadResult();}
    }
    private function cancelLocked(string $operation,bool $confirmed):array{
        $this->permit();if(!$confirmed||!preg_match('/^[a-z0-9-]{8,64}$/D',$operation)||!DurableDispatch::ready($this->db))throw new \InvalidArgumentException('Cancellation confirmation required');
        $op=$this->db->setQuery('SELECT * FROM #__nwm_core_update_operations WHERE operation='.$this->db->quote($operation))->loadAssoc();if(!$op||!in_array($op['status'],['queued','uncertain','cancelled'],true))throw new \RuntimeException('Only unstarted core queue can be cancelled');
        $this->site((int)$op['site']);$plan=CorePlan::clean(json_decode($op['receipt'],true)['plan']??[]);$this->save($operation,'uncertain',$op['receipt']);
        $result=(new GuidedMaintenance($this->db,$this->vault,$this->user))->call((int)$op['site'],'core','core_cancel',['operation'=>$operation,'expected_plan'=>CorePlan::hash($plan)],true,true);
        if(($result['status']??'')!=='cancelled'||($result['operation']??'')!==$operation||($result['plan']??null)!==$plan)throw new \RuntimeException('Cancellation not confirmed');
        $this->save($operation,'cancelled',json_encode($result,JSON_THROW_ON_ERROR));return $result;
    }
}
