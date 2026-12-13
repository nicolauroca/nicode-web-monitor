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
final class BackupCoordinator
{
    public function __construct(private DatabaseInterface $db, private CredentialVault $vault,
        private User $user, private ?\Closure $transport = null) {}

    private function permit(string $action = 'nwm.backup'): void
    {
        if ($this->user->guest || $this->user->block
            || !$this->user->authorise('core.manage', 'com_nicodewebmonitor')
            || !$this->user->authorise($action, 'com_nicodewebmonitor')) {
            throw new \RuntimeException('Access denied', 403);
        }
    }

    private function site(int $id): array
    {
        SiteAccess::permit($this->user,$id,'nwm.backup');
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
            throw new \InvalidArgumentException('Separate backup credential required');
        }
        $core = $this->db->setQuery('SELECT credential FROM #__nwm_core_update_credentials WHERE site='.$site)->loadResult();
        if ($core && hash_equals($this->vault->open($row['site_id'].':core-update', $core), $token)) {
            throw new \InvalidArgumentException('Separate maintenance credential required');
        }
        $extension=$this->db->setQuery('SELECT credential FROM #__nwm_update_credentials WHERE site='.$site)->loadResult();
        if($extension&&hash_equals($this->vault->open($row['site_id'].':update',$extension),$token)){
            throw new \InvalidArgumentException('Separate maintenance credential required');
        }
        $actions=$this->db->setQuery('SELECT credential FROM #__nwm_action_credentials WHERE site='.$site)->loadResult();
        if($actions && hash_equals($this->vault->open($row['site_id'].':actions',$actions),$token))throw new \InvalidArgumentException('Separate maintenance credential required');
        $sealed = $this->vault->seal($row['site_id'] . ':backup', $token);
        $this->db->setQuery('INSERT INTO #__nwm_backup_credentials (site,credential) VALUES (' . $site . ',' . $this->db->quote($sealed)
            . ') ON DUPLICATE KEY UPDATE credential=VALUES(credential)')->execute();
    }

    /** Creating the journal is local only; the first remote step requires another explicit action. */
    public function begin(int $site, bool $confirmed): string
    {
        $this->permit();
        if (!$confirmed) { throw new \InvalidArgumentException('Confirmation required'); }
        $row = $this->site($site);
        if (!$this->db->setQuery('SELECT site FROM #__nwm_backup_credentials WHERE site=' . $site)->loadResult()) {
            throw new \RuntimeException('Backup credential unavailable');
        }
        $id = 'backup-' . bin2hex(random_bytes(16));
        $record = (object)['operation'=>$id, 'site'=>$site, 'site_id'=>$row['site_id'], 'status'=>'ready',
            'next_sequence'=>0, 'receipt'=>'', 'updated_at'=>time()];
        (new MaintenanceHistory($this->db))->write('backup', $id, (int)$this->user->id, function () use ($record) {
            $this->db->insertObject('#__nwm_backup_operations', $record);
        });
        return $id;
    }

    /** Bounded display projection; never return credentials or raw receipts. */
    public function recent(?int $site=null): array
    {
        $this->permit();
        if($site!==null)SiteAccess::permit($this->user,$site,'nwm.backup');
        $rows = $this->db->setQuery('SELECT operation,site,status,next_sequence,updated_at FROM #__nwm_backup_operations'.($site!==null?' WHERE site='.(int)$site:'').' ORDER BY updated_at DESC,operation DESC', 0, 100)->loadAssocList();
        $rows=array_values(array_filter($rows,fn($row)=>SiteAccess::allows($this->user,(int)$row['site'],'nwm.backup')));
        foreach ($rows as &$row) { $row['history'] = (new MaintenanceHistory($this->db))->recent('backup', $row['operation']); }
        return $rows;
    }

    public function run(string $operation, bool $advance = false, bool $confirmed = false, ?int $expectedSequence = null): array
    {
        $this->permit();
        if (!preg_match('/^backup-[a-f0-9]{32}$/D', $operation) || ($advance && !$confirmed)) {
            throw new \InvalidArgumentException('Invalid operation or confirmation');
        }
        $lock = $this->db->quote('nwm-backup:' . substr(hash('sha256', $this->db->getPrefix() . JPATH_ROOT . $operation), 0, 48));
        if ((int)$this->db->setQuery('SELECT GET_LOCK(' . $lock . ',0)')->loadResult() !== 1) {
            return ['ok'=>false, 'error'=>'operation_busy'];
        }
        try {
            $op = $this->db->setQuery('SELECT * FROM #__nwm_backup_operations WHERE operation=' . $this->db->quote($operation))->loadAssoc();
            if (!$op) { return ['ok'=>false, 'error'=>'operation_unknown']; }
            // Compare under the same database lock as dispatch. Two tabs cannot
            // turn one observed sequence into two distinct remote writes.
            if ($advance && $expectedSequence !== null && $expectedSequence !== (int)$op['next_sequence']) {
                return ['ok'=>false, 'error'=>'sequence_changed'];
            }
            if ($advance && !in_array($op['status'], ['ready','progress'], true)) {
                return ['ok'=>false, 'error'=>'reconciliation_required_or_complete'];
            }
            $row = $this->site((int)$op['site']);
            if ($row['site_id'] !== $op['site_id']) { return ['ok'=>false, 'error'=>'identity_mismatch']; }
            $sealed = $this->db->setQuery('SELECT credential FROM #__nwm_backup_credentials WHERE site=' . (int)$op['site'])->loadResult();
            try { $token = $this->vault->open($row['site_id'] . ':backup', (string)$sealed); }
            catch (\Throwable) { return ['ok'=>false, 'error'=>'credential_unavailable']; }
            $sequence = $advance ? (int)$op['next_sequence'] : null;
            // Autocommit is required: a crash after dispatch must leave the durable uncertain marker.
            if (!DurableDispatch::ready($this->db)) {
                return ['ok'=>false, 'error'=>'autocommit_required'];
            }
            if ($advance) { $this->save($operation, 'uncertain', (int)$op['next_sequence'], ''); }
            try {
                $args = [$row['base_url'], $row['address'], $row['site_id'], $token, $operation, $sequence, $confirmed];
                $result = $this->transport ? ($this->transport)(...$args) : (new BackupClient())->request(...$args);
            } catch (\Throwable) { $result = ['ok'=>false, 'error'=>'transport_failed', 'reconcile_required'=>$advance]; }
            if ($result['ok'] ?? false) {
                $receipt = $result['receipt']; // Validated and whitelisted by BackupClient.
                if (isset($receipt['next_sequence']) && ($receipt['next_sequence'] < (int)$op['next_sequence']
                    || $receipt['next_sequence'] > (int)$op['next_sequence'] + ($op['status'] === 'uncertain' || $advance ? 1 : 0))
                    || ($op['status'] === 'complete' && $receipt['status'] !== 'complete')) {
                    return ['ok'=>false, 'error'=>'journal_conflict', 'reconcile_required'=>true];
                }
                $this->save($operation, $receipt['status'], $receipt['next_sequence'] ?? (int)$op['next_sequence'], json_encode($receipt, JSON_THROW_ON_ERROR));
            }
            return $result;
        } finally {
            $this->db->setQuery('SELECT RELEASE_LOCK(' . $lock . ')')->loadResult();
        }
    }

    private function save(string $operation, string $status, int $next, string $receipt): void
    {
        (new MaintenanceHistory($this->db))->write('backup', $operation, (int)$this->user->id, function () use ($operation, $status, $receipt, $next) {
        $this->db->setQuery('UPDATE #__nwm_backup_operations SET status=' . $this->db->quote($status)
            . ',next_sequence=' . $next . ',receipt=' . $this->db->quote($receipt) . ',updated_at=' . time()
            . ' WHERE operation=' . $this->db->quote($operation))->execute();
        });
    }
}
