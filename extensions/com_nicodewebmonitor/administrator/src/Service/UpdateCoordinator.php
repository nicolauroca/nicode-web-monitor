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
final class UpdateCoordinator
{
    public function __construct(private DatabaseInterface $db, private CredentialVault $vault,
        private User $user, private ?\Closure $transport = null,private ?MaintenanceProtection $protection=null,private ?\Closure $automaticQueue=null) {}
    private function protection():ProtectedUpdate{return new ProtectedUpdate($this->db,$this->vault,$this->user,'update',$this->protection);}
    public function approvalHash(string $operation):string{return $this->protection()->approvalHash($operation);}

    private function permit(string $action = 'nwm.update'): void
    {
        if ($this->user->guest || $this->user->block
            || !$this->user->authorise('core.manage', 'com_nicodewebmonitor')
            || !$this->user->authorise($action, 'com_nicodewebmonitor')) {
            throw new \RuntimeException('Access denied', 403);
        }
    }

    private function site(int $id): array
    {
        SiteAccess::permit($this->user,$id,'nwm.update');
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
        $core = $this->db->setQuery('SELECT credential FROM #__nwm_core_update_credentials WHERE site='.$site)->loadResult();
        if ($core && hash_equals($this->vault->open($row['site_id'].':core-update', $core), $token)) {
            throw new \InvalidArgumentException('Separate maintenance credential required');
        }
        $actions=$this->db->setQuery('SELECT credential FROM #__nwm_action_credentials WHERE site='.$site)->loadResult();
        if($actions && hash_equals($this->vault->open($row['site_id'].':actions',$actions),$token))throw new \InvalidArgumentException('Separate maintenance credential required');
        $sealed = $this->vault->seal($row['site_id'] . ':update', $token);
        $this->db->setQuery('INSERT INTO #__nwm_update_credentials (site,credential) VALUES (' . $site . ',' . $this->db->quote($sealed)
            . ') ON DUPLICATE KEY UPDATE credential=VALUES(credential)')->execute();
    }

    /** Creating the journal is local only; the first remote step requires another explicit action. */
    public function begin(int $site, string $id, bool $confirmed): string
    {
        $this->permit();
        if (!$confirmed || !preg_match('/^[a-z0-9-]{8,64}$/D', $id)) { throw new \InvalidArgumentException('Confirmation required'); }
        $row = $this->site($site);
        if (!$this->db->setQuery('SELECT site FROM #__nwm_update_credentials WHERE site=' . $site)->loadResult()) {
            throw new \RuntimeException('Update credential unavailable');
        }
        $record = (object)['operation'=>$id, 'site'=>$site, 'site_id'=>$row['site_id'], 'status'=>'ready',
            'receipt'=>'', 'updated_at'=>time()];
        (new MaintenanceHistory($this->db))->write('update', $id, (int)$this->user->id, function () use ($record) {
            $this->db->insertObject('#__nwm_update_operations', $record);
            $this->protection()->capture($record->operation,(int)$record->site);
        });
        return $id;
    }

    /** Explicit read, never called while rendering a GET page; no update journal or installer effects. */
    public function discover(int $site): array
    {
        $this->permit(); $row = $this->site($site);
        $sealed = $this->db->setQuery('SELECT credential FROM #__nwm_update_credentials WHERE site='.$site)->loadResult();
        try { $token = $this->vault->open($row['site_id'].':update', (string)$sealed); }
        catch (\Throwable) { return ['ok'=>false, 'error'=>'credential_unavailable']; }
        $args = [$row['base_url'], $row['address'], $row['site_id'], $token, 'preparations', false, false, false, null, true];
        try { return ($row['connection_type']??'https')==='local'?$this->local($row,$token,'preparations'):($this->transport ? ($this->transport)(...$args) : (new UpdateClient())->request(...$args)); }
        catch (\Throwable) { return ['ok'=>false, 'error'=>'transport_failed']; }
    }

    /** Bounded display projection; never return credentials or raw receipts. */
    public function recent(?int $site=null, ?string $operation=null): array
    {
        $this->permit();
        if ($operation !== null && !preg_match('/^[a-z0-9-]{8,64}$/D', $operation)) { return []; }
        if($site!==null)SiteAccess::permit($this->user,$site,'nwm.update');
        $where = $site !== null ? ['site='.(int)$site] : [];
        if ($operation !== null) { $where[] = 'operation='.$this->db->quote($operation); }
        $rows = $this->db->setQuery('SELECT operation,site,status,updated_at,receipt FROM #__nwm_update_operations'
            .($where ? ' WHERE '.implode(' AND ', $where) : '').' ORDER BY updated_at DESC,operation DESC', 0, 100)->loadAssocList();
        $rows=array_values(array_filter($rows,fn($row)=>SiteAccess::allows($this->user,(int)$row['site'],'nwm.update')));
        foreach ($rows as &$row) {
            $row['history'] = (new MaintenanceHistory($this->db))->recent('update', $row['operation']);
            $receipt = json_decode($row['receipt'],true);
            unset($row['receipt']);
            if (is_array($receipt['plan'] ?? null)) { $row['plan'] = array_intersect_key($receipt['plan'], array_flip(['extension_id','from','to','package_sha256'])); }
            if (is_array($receipt) && ($receipt['status'] ?? '') === 'prepared') {
                try { $row += UpdateReview::validate($receipt); }
                catch (\Throwable) { /* A malformed review cannot enable execution. */ }
            }
            if (is_array($receipt) && isset($receipt['compound'])) {
                try { $row['compound']=PackageReceipt::validate($receipt); }
                catch (\Throwable) { /* Invalid stored observations are not rendered. */ }
            }
            try{$row['protection']=$this->protection()->view($row['operation']);}catch(\Throwable){$row['protection']=['pre_ready'=>false,'post_state'=>'blocked','approval_hash'=>''];}
        }
        return $rows;
    }

    public function run(string $operation, bool $advance = false, bool $confirmed = false, bool $review = false, ?string $reviewHash = null,?string $automaticRevision=null): array
    {
        $this->permit();
        if($automaticRevision!==null){$this->permit('nwm.autoupdate');if(!$advance||$review||!preg_match('/^[a-f0-9]{32}$/D',$automaticRevision))throw new \InvalidArgumentException('Invalid automatic approval');}
        if (!preg_match('/^[a-z0-9-]{8,64}$/D', $operation) || ($advance && (!$confirmed || $review))) {
            throw new \InvalidArgumentException('Invalid operation or confirmation');
        }
        $lock = $this->db->quote('nwm-update:' . substr(hash('sha256', $this->db->getPrefix() . JPATH_ROOT . $operation), 0, 48));
        if ((int)$this->db->setQuery('SELECT GET_LOCK(' . $lock . ',0)')->loadResult() !== 1) {
            return ['ok'=>false, 'error'=>'operation_busy'];
        }
        try {
            $op = $this->db->setQuery('SELECT * FROM #__nwm_update_operations WHERE operation=' . $this->db->quote($operation))->loadAssoc();
            if (!$op) { return ['ok'=>false, 'error'=>'operation_unknown']; }
            if (($advance && $op['status'] !== 'prepared') || ($review && !in_array($op['status'], ['ready','prepared'], true))) {
                return ['ok'=>false, 'error'=>'reconciliation_required_or_complete'];
            }
            $row = $this->site((int)$op['site']);
            if ($row['site_id'] !== $op['site_id']) { return ['ok'=>false, 'error'=>'identity_mismatch']; }
            $approved = json_decode($op['receipt'], true);
            if ($advance) {
                try { $approved = UpdateReview::validate($approved); }
                catch (\Throwable) { return ['ok'=>false, 'error'=>'review_required']; }
                if ($approved['review']['expires_at'] < time() || !$approved['review']['offline'] || !$approved['review']['maintenance_available']) {
                    return ['ok'=>false, 'error'=>'review_expired_or_changed'];
                }
                try{$this->protection()->preflight($operation,$reviewHash);}catch(\Throwable){return ['ok'=>false,'error'=>'protection_required'];}
            }
            // Autocommit is required: a crash after dispatch must leave the durable uncertain marker.
            if (!DurableDispatch::ready($this->db)) {
                return ['ok'=>false, 'error'=>'autocommit_required'];
            }
            // A failed new review invalidates the previous approval, including an already-open form.
            if ($review && $op['status'] === 'prepared') { $this->save($operation, 'ready', ''); }
            if(!$advance&&!$review&&$op['status']==='cancelled')return ['ok'=>true,'receipt'=>['site_id'=>$row['site_id'],'scope'=>'extension_update']+UpdateCancellation::validate(['operation'=>$operation]+$approved,$operation)];
            $localRootRead=($row['connection_type']??'https')==='local'&&!$advance&&!$review&&$this->user->authorise('core.admin');
            $token='';
            if(!$localRootRead){
                $sealed = $this->db->setQuery('SELECT credential FROM #__nwm_update_credentials WHERE site=' . (int)$op['site'])->loadResult();
                try { $token = $this->vault->open($row['site_id'] . ':update', (string)$sealed); }
                catch (\Throwable) { return ['ok'=>false, 'error'=>'credential_unavailable']; }
            }
            if ($advance) { $this->save($operation, 'uncertain', $op['receipt']); }
            try {
                $args = [$row['base_url'], $row['address'], $row['site_id'], $token, $operation, $advance, $confirmed, $review, $advance?$approved['review']['hash']:null];
                if($automaticRevision!==null){
                    SiteAccess::permit($this->user,(int)$row['id'],'nwm.autoupdate');
                    $fields=['revision'=>$automaticRevision,'operation'=>$operation,'review_hash'=>$approved['review']['hash']];
                    $queued=$this->automaticQueue?($this->automaticQueue)((int)$row['id'],$fields):(new GuidedMaintenance($this->db,$this->vault,$this->user,new ControlClient(timeoutMs:15000)))->call((int)$row['id'],'autoupdates','automatic_queue',$fields,true,true);
                    $receipt=(new UpdateClient())->receipt(['site_id'=>$row['site_id'],'scope'=>'extension_update']+$queued,$row['site_id'],$operation,true,202);
                    $result=$receipt?['ok'=>true,'receipt'=>$receipt]:['ok'=>false,'error'=>'automatic_queue_not_confirmed','reconcile_required'=>true];
                }else $result = $localRootRead?$this->localRootStatus($row,$operation):(($row['connection_type']??'https')==='local'?$this->local($row,$token,$operation,$advance,$review,$advance?$approved['review']['hash']:null):($this->transport ? ($this->transport)(...$args) : (new UpdateClient())->request(...$args)));
            } catch (\Throwable) { $result = ['ok'=>false, 'error'=>'transport_failed', 'reconcile_required'=>$advance]; }
            if ($result['ok'] ?? false) {
                $receipt = $result['receipt']; // Validated and whitelisted by UpdateClient.
                if (isset($approved['plan']) && !$review
                    && ($receipt['plan'] ?? null) !== $approved['plan']) {
                    return ['ok'=>false, 'error'=>'reviewed_plan_mismatch', 'reconcile_required'=>true];
                }
                if ($op['status'] === 'updated' && $receipt['status'] !== 'updated') {
                    return ['ok'=>false,'error'=>'journal_conflict','reconcile_required'=>true];
                }
                $this->save($operation, $receipt['status'], json_encode($receipt, JSON_THROW_ON_ERROR));
                if($receipt['status']==='updated')$result['post_checks']=$this->protection()->postStatus($operation);
            }
            return $result;
        } finally {
            $this->db->setQuery('SELECT RELEASE_LOCK(' . $lock . ')')->loadResult();
        }
    }

    private function save(string $operation, string $status, string $receipt): void
    {
        (new MaintenanceHistory($this->db))->write('update', $operation, (int)$this->user->id, function () use ($operation, $status, $receipt) {
        $this->db->setQuery('UPDATE #__nwm_update_operations SET status=' . $this->db->quote($status)
            . ',receipt=' . $this->db->quote($receipt) . ',updated_at=' . time()
            . ' WHERE operation=' . $this->db->quote($operation))->execute();
        if($status==='updated')$this->protection()->verified($operation);
        });
    }

    private function localSettings(array $row,string $token):array{
        $plugin=$this->db->setQuery("SELECT enabled,params FROM #__extensions WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor'")->loadAssoc();$settings=json_decode($plugin['params']??'{}',true);
        if(!$plugin||!(int)$plugin['enabled']||($settings['site_id']??'')!==$row['site_id']||!CapabilityPolicy::authenticate('updates',$token,$settings))throw new \RuntimeException('Local update access unavailable');
        return $settings;
    }
    private function localRootStatus(array $row,string $operation):array{
        $raw=$this->db->setQuery("SELECT params FROM #__extensions WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor'")->loadResult();$settings=json_decode((string)$raw,true,32,JSON_THROW_ON_ERROR);
        if(($settings['site_id']??'')!==$row['site_id'])throw new \RuntimeException('Local identity changed');
        $receipt=(new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\ExtensionDispatch($this->db,$settings))->status($operation);
        return ['ok'=>true,'receipt'=>['site_id'=>$row['site_id'],'operation'=>$operation,'scope'=>'extension_update']+$receipt];
    }
    private function local(array $row,string $token,string $operation,bool $advance=false,bool $review=false,?string $hash=null):array{
        $settings=$this->localSettings($row,$token);
        $native=new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeExtensionUpdate($this->db,$settings['update_storage']??'',JPATH_ROOT,(bool)\Joomla\CMS\Factory::getConfig()->get('offline'),$settings['maintenance_storage']??'');
        if($operation==='preparations')return ['ok'=>true]+$native->preparations();
        $dispatch=new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\ExtensionDispatch($this->db,$settings);
        $receipt=$advance?$dispatch->enqueue($operation,(string)$hash):($review?$native->handle($operation,false,true):$dispatch->status($operation));
        return ['ok'=>true,'receipt'=>['site_id'=>$row['site_id'],'operation'=>$operation,'scope'=>'extension_update']+$receipt];
    }
    public function cancelLocal(string $operation,bool $confirmed):void{
        $this->permit();if(!$confirmed||!preg_match('/^[a-z0-9-]{8,64}$/D',$operation))throw new \RuntimeException('Confirmation required');
        $lock=$this->db->quote('nwm-update:'.substr(hash('sha256',$this->db->getPrefix().JPATH_ROOT.$operation),0,48));
        if(!(int)$this->db->setQuery('SELECT GET_LOCK('.$lock.',0)')->loadResult())throw new \RuntimeException('Operation busy');
        try{
        $op=$this->db->setQuery('SELECT * FROM #__nwm_update_operations WHERE operation='.$this->db->quote($operation))->loadAssoc();if(!$op)throw new \RuntimeException('Operation missing');
        $row=$this->site((int)$op['site']);if(($row['connection_type']??'')!=='local'||$row['site_id']!==$op['site_id'])throw new \RuntimeException('Local operation required');
        $sealed=$this->db->setQuery('SELECT credential FROM #__nwm_update_credentials WHERE site='.(int)$op['site'])->loadResult();$token=$this->vault->open($row['site_id'].':update',(string)$sealed);
        $settings=$this->localSettings($row,$token);$receipt=json_decode($op['receipt'],true,16,JSON_THROW_ON_ERROR);
        $result=(new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\ExtensionDispatch($this->db,$settings))->cancel($operation,DeploymentPlan::hash($receipt['plan']));
        $this->save($operation,'cancelled',json_encode($result,JSON_THROW_ON_ERROR));
        }finally{$this->db->setQuery('SELECT RELEASE_LOCK('.$lock.')')->loadResult();}
    }
    /** Authenticated provider preparation already performed a complete native package review. */
    public function preparedResponse(string $operation,array $receipt):array{
        $this->permit();if(!preg_match('/^[a-z0-9-]{8,64}$/D',$operation))throw new \RuntimeException('Invalid operation');$clean=UpdateReview::validate($receipt);
        $lock=$this->db->quote('nwm-update:'.substr(hash('sha256',$this->db->getPrefix().JPATH_ROOT.$operation),0,48));
        if(!(int)$this->db->setQuery('SELECT GET_LOCK('.$lock.',0)')->loadResult())throw new \RuntimeException('Operation busy');
        try{
        $row=$this->db->setQuery('SELECT * FROM #__nwm_update_operations WHERE operation='.$this->db->quote($operation))->loadAssoc();
        if(!$row||$row['status']!=='ready')throw new \RuntimeException('Fresh operation required');
        $site=$this->site((int)$row['site']);if($site['site_id']!==$row['site_id'])throw new \RuntimeException('Site enrollment changed');
        $this->save($operation,'prepared',json_encode($clean,JSON_THROW_ON_ERROR));return ['ok'=>true,'receipt'=>$clean];
        }finally{$this->db->setQuery('SELECT RELEASE_LOCK('.$lock.')')->loadResult();}
    }
}
