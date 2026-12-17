<?php
/** @license GPL-2.0-or-later */
namespace Nicode\Component\NicodeWebMonitor\Administrator\Service;
use Joomla\Database\DatabaseInterface;
use Joomla\CMS\User\User;
final class SiteRegistry
{
    /** Client factory is an application/test dependency, never remote or form configuration. */
    public function __construct(private DatabaseInterface $db, private CredentialVault $vault, private User $user, private ?\Closure $clientFactory = null) {}
    private function permit(string $action): void
    {
        if (!$this->user->authorise('core.manage', 'com_nicodewebmonitor') || !$this->user->authorise($action, 'com_nicodewebmonitor')) {
            throw new \RuntimeException('Access denied', 403);
        }
    }
    public function all(): array
    {
        $this->permit('core.manage');
        return $this->rows();
    }
    public function find(int $id): ?array
    {
        $this->permit('core.manage');
        SiteAccess::permit($this->user,$id);
        return $this->rows($id)[0]??null;
    }
    private function rows(?int $id=null): array
    {
        $sites = $this->db->setQuery('SELECT s.id,s.site_id,s.label,s.base_url,s.address,s.connection_type,m.client,m.tags,m.server_group,i.received_at AS inventory_received_at,i.summary AS inventory_summary FROM #__nwm_sites AS s LEFT JOIN #__nwm_inventory AS i ON i.site=s.id LEFT JOIN #__nwm_site_metadata AS m ON m.site=s.id'.($id!==null?' WHERE s.id='.(int)$id:'').' ORDER BY s.id')->loadAssocList();
        $sites=array_values(array_filter($sites,fn($site)=>SiteAccess::allows($this->user,(int)$site['id'])));
        $history = new CheckHistory($this->db);
        $histories=$history->recentMany(array_column($sites,'id'));$notifications=[];
        foreach(array_chunk(array_map('intval',array_column($sites,'id')),500) as $ids)foreach($this->db->setQuery('SELECT site,delivery,evaluated_at,attempted_at FROM #__nwm_notifications WHERE site IN ('.implode(',',$ids).')')->loadAssocList() as $notification)$notifications[(int)$notification['site']]=$notification;
        foreach ($sites as &$site) {
            $site['inventory_summary']=json_decode($site['inventory_summary']??'null',true);
            $retained = $histories[(int)$site['id']]??[];
            $site['checks'] = array_slice($retained, 0, 10);
            $site['alerts'] = CheckAlerts::summarize($retained);
            $site['check_state'] = CheckHistory::state($site['checks'][0] ?? null);
            $site['notification'] = $notifications[(int)$site['id']]??null;
        }
        return $sites;
    }
    /** Bounded, oldest-first monitoring. All task definitions share one database lock. */
    public function monitor(int $limit = 5, int $budgetSeconds = 20): array
    {
        $this->permit('nwm.monitor');
        if ($this->user->guest || $this->user->block || $limit < 1 || $limit > 10 || $budgetSeconds < 1 || $budgetSeconds > 30) {
            throw new \InvalidArgumentException('Invalid monitoring configuration');
        }
        $lock = $this->db->quote('nwm:' . substr(hash('sha256', $this->db->getPrefix() . JPATH_ROOT), 0, 48));
        if ((int) $this->db->setQuery('SELECT GET_LOCK(' . $lock . ', 0)')->loadResult() !== 1) {
            return ['status'=>'busy', 'checked'=>0, 'failed'=>0, 'partial'=>0];
        }
        $summary = ['status'=>'complete', 'checked'=>0, 'failed'=>0, 'partial'=>0];
        $deadline = hrtime(true) + $budgetSeconds * 1000000000;
        try {
            $ids = $this->db->setQuery('SELECT s.id FROM #__nwm_sites s LEFT JOIN #__nwm_checks c ON c.site=s.id GROUP BY s.id ORDER BY COALESCE(MAX(c.checked_at),0), COALESCE(MAX(c.id),0), s.id')->loadColumn();
            $ids=array_slice(array_values(array_filter($ids,fn($id)=>SiteAccess::allows($this->user,(int)$id,'nwm.monitor'))),0,$limit);
            foreach ($ids as $id) {
                $remainingMs = (int) (($deadline - hrtime(true)) / 1000000);
                if ($remainingMs < 100) { $summary['status'] = 'budget_exhausted'; break; }
                $timeoutMs = min(3000, $remainingMs);
                $client = $this->clientFactory ? ($this->clientFactory)($timeoutMs) : new InventoryClient(timeoutMs: $timeoutMs);
                $result = $this->inspect((int)$id, $client);
                try{$current=$this->find((int)$id);if($current)(new Incidents($this->db,$this->user))->evaluate((int)$id,$current);}catch(\Throwable){$summary['incident_error']=true;}
                $probeBudget=(int)(($deadline-hrtime(true))/1000000);
                if($probeBudget>=100){
                    try{(new PublicMonitor($this->db,$this->user))->run((int)$id,false,min(5000,$probeBudget));}
                    catch(\Throwable){/* Public monitor and inventory have independent outcomes. */}
                }
                $pageBudget=(int)(($deadline-hrtime(true))/1000000);if($pageBudget>=100){try{(new PageChecks($this->db,$this->user))->run((int)$id,null,false,min(10000,$pageBudget));}catch(\Throwable){/* Page checks have independent outcomes. */}}
                $summary['checked']++;
                if (!($result['ok'] ?? false) || !($result['history_saved'] ?? false) || ($result['snapshot_saved']??true)===false) { $summary['failed']++; }
                elseif (($result['inventory']['status'] ?? '') !== 'complete') { $summary['partial']++; }
                // Persistence failure must not keep selecting the same site silently forever.
                if (!($result['history_saved'] ?? false) || ($result['snapshot_saved']??true)===false) { $summary['status']='history_failed'; break; }
            }
            return $summary;
        } finally {
            $this->db->setQuery('SELECT RELEASE_LOCK(' . $lock . ')')->loadResult();
        }
    }
    public function add(string $label, string $url, string $address, string $siteId, #[\SensitiveParameter] string $token): int
    {
        $this->permit('core.create');
        self::validateEnrollment($label, $url, $address, $siteId, $token);
        $row = (object) ['site_id'=>$siteId, 'label'=>trim($label), 'base_url'=>rtrim($url, '/'), 'address'=>$address, 'credential'=>$this->vault->seal($siteId, $token)];
        $this->db->insertObject('#__nwm_sites', $row,'id');
        (new SiteAccess($this->db))->create((int)$row->id,$row->label,$this->user);
        return (int)$row->id;
    }
    private static function validateEnrollment(string $label, string $url, string $address, string $siteId, #[\SensitiveParameter] string $token): void
    {
        if (trim($label) === '' || strlen($label) > 120 || preg_match('/[\x00-\x1f\x7f]/', $label)
            || (new InventoryClient())->endpoint($url) === null
            || !filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)
            || !preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $siteId)
            || !preg_match('/^[a-f0-9]{64}$/D', $token)) {
            throw new \InvalidArgumentException('Invalid enrollment');
        }
    }
    /** Verify read-only identity before persisting a guided enrollment. No maintenance is enabled. */
    public function pair(string $label, string $url, string $address, string $siteId, #[\SensitiveParameter] string $token): array
    {
        $this->permit('core.create');
        self::validateEnrollment($label, $url, $address, $siteId, $token);
        $client = $this->clientFactory ? ($this->clientFactory)(5000) : new InventoryClient(timeoutMs: 5000);
        $result = $client->fetch($url, $address, $siteId, $token);
        if (($result['ok'] ?? false) !== true) {
            throw new \RuntimeException('Pairing could not verify the connector');
        }
        $this->db->transactionStart(true);
        try {
            $id=$this->add($label, $url, $address, $siteId, $token);
            (new CheckHistory($this->db))->record($id, $result);
            (new InventoryStore($this->db))->save($id,$result['inventory']);
            $this->db->transactionCommit(true);
        } catch (\Throwable $e) {
            $this->db->transactionRollback(true);
            throw $e;
        }
        return ['id'=>$id, 'status'=>$result['inventory']['status']];
    }

    /** Called only by the installed connector's authenticated local pairing path. */
    public function pairLocal(string $label,string $url,string $siteId,#[\SensitiveParameter] string $token): array
    {
        $this->permit('core.create');
        if (trim($label)==='' || strlen($label)>120 || preg_match('/[\x00-\x1f\x7f]/',$label)
            || (new InventoryClient())->endpoint($url)===null) throw new \InvalidArgumentException('Invalid enrollment');
        $result=(new LocalInventory($this->db))->fetch($siteId,$token);
        if (!($result['ok']??false)) throw new \RuntimeException('verification_failed');
        $row=(object)['site_id'=>$siteId,'label'=>trim($label),'base_url'=>rtrim($url,'/'),'address'=>'',
            'connection_type'=>'local','credential'=>$this->vault->seal($siteId,$token)];
        $this->db->transactionStart(true);
        try {
            $this->db->insertObject('#__nwm_sites',$row,'id');
            (new SiteAccess($this->db))->create((int)$row->id,$row->label,$this->user);
            (new CheckHistory($this->db))->record((int)$row->id,$result);
            (new InventoryStore($this->db))->save((int)$row->id,$result['inventory']);
            $this->db->transactionCommit(true);
        } catch (\Throwable $e) { $this->db->transactionRollback(true); throw $e; }
        return ['id'=>(int)$row->id,'status'=>$result['inventory']['status']];
    }
    public function remove(int $id): void
    {
        $this->permit('core.delete');
        SiteAccess::permit($this->user,$id,'core.delete');
        if((int)$this->db->setQuery('SELECT COUNT(*) FROM #__nwm_clone_operations WHERE (source='.$id.' OR target='.$id.") AND phase NOT IN ('complete','cancelled','reviewed')")->loadResult())throw new \RuntimeException('Revisa y cierra primero los intentos de clonado de este sitio.');
        $this->db->transactionStart(true);
        try {
            $this->db->setQuery('SELECT id FROM #__nwm_sites WHERE id=' . $id . ' FOR UPDATE')->loadResult();
            $this->db->setQuery('DELETE FROM #__nwm_checks WHERE site=' . $id)->execute();
            $this->db->setQuery('DELETE FROM #__nwm_inventory WHERE site=' . $id)->execute();
            $this->db->setQuery('DELETE FROM #__nwm_inventory_changes WHERE site=' . $id)->execute();
            $this->db->setQuery('DELETE FROM #__nwm_notifications WHERE site=' . $id)->execute();
            $this->db->setQuery('DELETE FROM #__nwm_backup_credentials WHERE site=' . $id)->execute();
            foreach(['clone_source_credentials','clone_target_credentials'] as $table)$this->db->setQuery('DELETE FROM #__nwm_'.$table.' WHERE site='.$id)->execute();
            $this->db->setQuery('DELETE FROM #__nwm_clone_operations WHERE source='.$id.' OR target='.$id)->execute();
            foreach(['file_read_credentials','file_write_credentials','file_operations','user_directory_credentials','user_management_credentials','user_operations','access_credentials','access_requests','admin_activity_credentials','admin_activity_settings','admin_activity_events','security_alert_scopes','security_credentials','security_runs','security_policies','security_occurrences','security_vulnerabilities','security_vulnerability_reviews','quality_occurrences','quality_policies','quality_reports','quality_jobs','quality_pages','integrity_credentials','integrity_reports','automatic_update_credentials','lifecycle_credentials','lifecycle_catalog','lifecycle_operations','automatic_runs','automatic_policies'] as $table)$this->db->setQuery('DELETE FROM #__nwm_'.$table.' WHERE site='.$id)->execute();
            $this->db->setQuery('DELETE FROM #__nwm_backup_operations WHERE site=' . $id)->execute();
            $this->db->setQuery('DELETE FROM #__nwm_core_update_credentials WHERE site=' . $id)->execute();
            $this->db->setQuery('DELETE FROM #__nwm_core_update_operations WHERE site=' . $id)->execute();
            $this->db->setQuery('DELETE FROM #__nwm_update_credentials WHERE site=' . $id)->execute();
            $this->db->setQuery('DELETE FROM #__nwm_update_operations WHERE site=' . $id)->execute();
            foreach(['page_checks','page_observations','maintenance_policies','operation_protection','backup_completions','backup_schedules','deployment_credentials','deployment_targets','action_credentials','capability_grants','probe_settings','probes','site_metadata','audit','incidents','integrations','advisories','provider_backups','jobs'] as $table)$this->db->setQuery('DELETE FROM #__nwm_'.$table.' WHERE site='.$id)->execute();
            $this->db->setQuery('DELETE d FROM #__nwm_event_delivery d INNER JOIN #__nwm_incident_events e ON e.id=d.event WHERE e.site='.$id)->execute();
            $this->db->setQuery('DELETE FROM #__nwm_incident_events WHERE site='.$id)->execute();
            (new SiteAccess($this->db))->remove($id);
            $this->db->setQuery('DELETE FROM #__nwm_sites WHERE id=' . $id)->execute();
            $this->db->transactionCommit(true);
        } catch (\Throwable $e) {
            $this->db->transactionRollback(true);
            throw $e;
        }
    }

    public function latest(int $id): array
    {
        $this->permit('core.manage');
        SiteAccess::permit($this->user,$id);
        if(!$this->db->setQuery('SELECT id FROM #__nwm_sites WHERE id='.$id)->loadResult())return ['ok'=>false,'error'=>'site_not_found'];
        return (new InventoryStore($this->db))->latest($id);
    }

    /** One explicit read, a bounded history summary and the latest allowlisted inventory. */
    public function inspect(int $id, ?InventoryClient $client = null): array
    {
        $started=hrtime(true);
        $this->permit('core.manage');
        SiteAccess::permit($this->user,$id);
        $row = $this->db->setQuery('SELECT * FROM #__nwm_sites WHERE id=' . (int) $id)->loadAssoc();
        if (!$row) {
            return ['ok'=>false, 'error'=>'site_not_found'];
        }
        try {
            $token = $this->vault->open($row['site_id'], $row['credential']);
        } catch (\Throwable) {
            $result = ['ok'=>false, 'error'=>'credential_unavailable'];
        }
        $result ??= ($row['connection_type']??'https')==='local'
            ? (new LocalInventory($this->db))->fetch($row['site_id'],$token)
            : ($client ?? new InventoryClient())->fetch($row['base_url'], $row['address'], $row['site_id'], $token);
        $result['collection_ms']=(int)round((hrtime(true)-$started)/1000000);
        try {
            (new CheckHistory($this->db))->record($id, $result);
            $result['history_saved'] = true;
        } catch (\Throwable) {
            $result['history_saved'] = false;
        }
        if($result['ok']??false){
            try{(new InventoryStore($this->db))->save($id,$result['inventory'],$result['collection_ms']);$result['snapshot_saved']=true;}
            catch(\Throwable){$result['snapshot_saved']=false;}
        }
        return $result;
    }
}
