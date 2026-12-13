<?php
declare(strict_types=1);
namespace Nicode\Plugin\System\NicodeWebMonitor\Maintenance;
use Nicode\Plugin\System\NicodeWebMonitor\Transport\BackupEndpoint;
use Joomla\CMS\Factory;
use Joomla\CMS\Installer\Installer;
use Joomla\CMS\Installer\InstallerHelper;
use Joomla\Database\DatabaseInterface;

/** Fixed archive and plan; only the installed CLI worker may call execute/reconcile. */
final class DeploymentDispatch
{
    private string $base;
    public function __construct(private DatabaseInterface $db, private array $settings)
    {
        $root = (string)($settings['update_storage'] ?? '');
        BackupEndpoint::privateDirectory($root, JPATH_ROOT);
        $this->base = $root.'/deployments';
        if (!is_dir($this->base) && !mkdir($this->base,0700)) throw new \RuntimeException('private_storage_unavailable');
        BackupEndpoint::privateDirectory($this->base,JPATH_ROOT);
    }
    private function directory(string $operation): string
    {
        if (!preg_match('/^deploy-[a-f0-9]{32}$/D',$operation)) throw new \InvalidArgumentException('invalid_operation');
        $dir = $this->base.'/'.$operation;
        if (is_link($dir)) throw new \RuntimeException('linked_preparation');
        return $dir;
    }
    public static function persist(string $path,array $value): void
    {
        $f = fopen($path,'xb'); if (!$f) throw new \RuntimeException('receipt_already_exists');
        try { $bytes=json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES); if (fwrite($f,$bytes)!==strlen($bytes)||!fflush($f)||!fsync($f)) throw new \RuntimeException('receipt_not_durable'); }
        finally { fclose($f); }
    }
    private function read(string $path): array
    {
        if (is_link($path)||!is_file($path)||filesize($path)>262144) throw new \RuntimeException('receipt_unavailable');
        return json_decode(file_get_contents($path),true,64,JSON_THROW_ON_ERROR);
    }
    private function window(): int
    {
        $until=$this->settings['deployment_window_until']??$this->settings['maintenance_window_until']??0;
        if (!is_int($until)||$until<time()||$until>time()+14400||empty($this->settings['writers_stopped'])||empty($this->settings['recovery_verified'])) throw new \RuntimeException('local_maintenance_window_required');
        return $until;
    }
    private function environment(): DeploymentEnvironment { return new DeploymentEnvironment($this->db,dirname($this->base)); }
    public function prepare(string $operation,string $source,string $hash,array $profile): array
    {
        $dir=$this->directory($operation);
        if (is_file($dir.'/permit.json')) {
            $prior=$this->read($dir.'/permit.json');
            if ($prior['plan']['package_sha256']!==$hash||$prior['plan']['profile_sha256']!==DeploymentPlan::hash(DeploymentPlan::profile($profile))) throw new \RuntimeException('preparation_changed');
            return $this->status($operation);
        }
        $until=$this->window(); $report=DeploymentArchive::inspect($source,$hash); $environment=$this->environment();
        $plan=DeploymentPlan::build($report,$profile,$environment->observe(),$environment->installed());
        if (!is_dir($dir) && !mkdir($dir,0700)) throw new \RuntimeException('private_storage_unavailable');
        BackupEndpoint::privateDirectory($dir,JPATH_ROOT);
        $copy=fopen($dir.'/package.zip','xb'); if (!$copy) throw new \RuntimeException('preparation_incomplete');
        try { $input=fopen($source,'rb'); if (!$input) throw new \RuntimeException('package_unavailable'); try { if (stream_copy_to_stream($input,$copy)!==$report['bytes']||!fflush($copy)||!fsync($copy)) throw new \RuntimeException('package_not_durable'); } finally { fclose($input); } }
        finally { fclose($copy); }
        if (!hash_equals($hash,hash_file('sha256',$dir.'/package.zip'))) throw new \RuntimeException('package_integrity_failed');
        self::persist($dir.'/permit.json',['operation'=>$operation,'expires_at'=>$until,'authority_sha256'=>$this->settings['deployment_token_hash']??'','profile'=>DeploymentPlan::profile($profile),'report'=>$report,'plan'=>$plan]);
        return $this->status($operation);
    }
    public function status(string $operation): array
    {
        $dir=$this->directory($operation);
        if (!is_file($dir.'/permit.json')) return ['operation'=>$operation,'status'=>'unknown'];
        $p=$this->read($dir.'/permit.json'); $status=$p['plan']['blocked']?'blocked':'prepared';
        foreach (['queued'=>'queued','started'=>'uncertain','blocked'=>'blocked','verified'=>'verified','cancelled'=>'cancelled'] as $name=>$value) if (is_file($dir.'/'.$name.'.json')) $status=$value;
        $reason=$status==='blocked'&&is_file($dir.'/blocked.json')?($this->read($dir.'/blocked.json')['reason']??'preconditions_changed'):null;
        return ['operation'=>$operation,'status'=>$status,'plan'=>$p['plan'],'review_hash'=>DeploymentPlan::hash($p['plan']),'expires_at'=>$p['expires_at']]+($reason?['reason'=>$reason]:[]);
    }
    public function queue(string $operation,string $expected): array
    {
        $dir=$this->directory($operation); $permit=$this->read($dir.'/permit.json');
        if (!hash_equals(DeploymentPlan::hash($permit['plan']),$expected)) throw new \RuntimeException('review_changed');
        return $this->gate()->run('extension:'.$operation,function()use($dir,$operation,$permit){
            if (is_file($dir.'/queued.json')||is_file($dir.'/cancelled.json')) return $this->status($operation);
            $this->revalidate($dir,$permit);
            self::persist($dir.'/queued.json',['queued_at'=>time(),'review_hash'=>DeploymentPlan::hash($permit['plan'])]);
            return $this->status($operation);
        });
    }
    private function gate(): MaintenanceGate { return new MaintenanceGate($this->settings['maintenance_storage']??'',JPATH_ROOT); }
    private function revalidate(string $dir,array $permit): void
    {
        $this->window(); if ($permit['expires_at']<time()) throw new \RuntimeException('preparation_expired');
        if(!is_string($permit['authority_sha256']??null)||!hash_equals($permit['authority_sha256'],$this->settings['deployment_token_hash']??''))throw new \RuntimeException('maintenance_authority_changed');
        $environment=$this->environment();$observed=$environment->observe();
        if (!$observed['offline']) throw new \RuntimeException('offline_required');
        $report=DeploymentArchive::inspect($dir.'/package.zip',$permit['plan']['package_sha256']);
        $current=DeploymentPlan::build($report,$permit['profile'],$observed,$environment->installed());
        if ($current['blocked']||!hash_equals(DeploymentPlan::hash($permit['plan']),DeploymentPlan::hash($current))) throw new \RuntimeException('review_changed');
    }
    public function cancel(string $operation,string $expected): array
    {
        $dir=$this->directory($operation);$permit=$this->read($dir.'/permit.json');
        if (!hash_equals(DeploymentPlan::hash($permit['plan']),$expected)||is_file($dir.'/started.json')) throw new \RuntimeException('installation_already_reserved');
        if (is_file($dir.'/cancelled.json')&&!is_file(($this->settings['maintenance_storage']??'').'/owner.json')) return $this->status($operation);
        return $this->gate()->run('extension:'.$operation,function()use($dir,$operation){
            if (is_file($dir.'/started.json')) throw new \RuntimeException('installation_already_reserved');
            if (!is_file($dir.'/cancelled.json')) self::persist($dir.'/cancelled.json',['cancelled_at'=>time()]);
            return $this->status($operation);
        });
    }
    public function execute(string $operation): array
    {
        if (PHP_SAPI!=='cli') throw new \RuntimeException('cli_required');
        $dir=$this->directory($operation);
        if (!is_file($dir.'/queued.json')) throw new \RuntimeException('not_queued');
        return $this->gate()->run('extension:'.$operation,function()use($dir,$operation){
            $status=$this->status($operation);if (in_array($status['status'],['verified','cancelled','uncertain','blocked'],true)) return $status;
            $permit=$this->read($dir.'/permit.json');
            try { $this->revalidate($dir,$permit); }
            catch (\Throwable $e) { $known=['preparation_expired','offline_required','review_changed','maintenance_authority_changed','local_maintenance_window_required'];self::persist($dir.'/blocked.json',['reason'=>in_array($e->getMessage(),$known,true)?$e->getMessage():'preconditions_changed','at'=>time()]);return $this->status($operation); }
            // Reservation is durable before unpacking or invoking arbitrary vendor install PHP.
            self::persist($dir.'/started.json',['started_at'=>time(),'plan_hash'=>$status['review_hash']]);
            $success=false;
            try {
                $unpacked=InstallerHelper::unpack($dir.'/package.zip',true);
                if (!$unpacked||!is_dir($unpacked['extractdir'])) throw new \RuntimeException('unpack_failed');
                try { $installer=new Installer();$installer->setDatabase($this->db);$success=$installer->install($unpacked['extractdir'])===true; }
                finally { InstallerHelper::cleanupInstall(null,$unpacked['extractdir']); }
            } catch (\Throwable) { /* Fresh verification never retries arbitrary vendor scripts. */ }
            self::persist($dir.'/returned.json',['success'=>$success,'returned_at'=>time()]);
            return $this->status($operation);
        });
    }
    public function reconcile(string $operation): array
    {
        if (PHP_SAPI!=='cli') throw new \RuntimeException('cli_required');
        $dir=$this->directory($operation);
        return $this->gate()->run('extension:'.$operation,function()use($dir,$operation){
            $p=$this->read($dir.'/permit.json');$status=$this->status($operation);
            if (in_array($status['status'],['cancelled','verified'],true)) return $status;
            if (!is_file($dir.'/returned.json')||($this->read($dir.'/returned.json')['success']??false)!==true) return $status;
            $environment=$this->environment();$observed=$environment->observe();$installed=$environment->installed();
            if ($observed['schema_errors']!==0) return $status;
            if(!hash_equals($p['plan']['environment_sha256'],DeploymentPlan::environment($observed,$p['profile'])))return $status;
            $keys=[];$owner=null;
            foreach ($p['plan']['targets'] as $n=>$target) {
                $key=DeploymentPlan::identity($target['identity']);$keys[]=$key;
                $rows=array_values(array_filter($installed,static fn($r)=>DeploymentPlan::identity($r['identity'])===$key));
                if (count($rows)!==1||$rows[0]['version']!==$target['to']||($n>0&&$rows[0]['package_id']!==$owner)) return $status;
                if ($n===0&&$target['identity']['type']==='package') $owner=$rows[0]['id'];
            }
            if (!hash_equals($p['plan']['untouched_sha256'],DeploymentPlan::untouched($installed,$keys))) return $status;
            if (!is_file($dir.'/verified.json')) self::persist($dir.'/verified.json',['verified_at'=>time(),'plan_hash'=>$status['review_hash'],'schema_errors'=>0]);
            return $this->status($operation);
        });
    }
}
