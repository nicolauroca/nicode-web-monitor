<?php
declare(strict_types=1);
namespace Nicode\Plugin\System\NicodeWebMonitor\Maintenance;

use Joomla\CMS\Installer\Installer;
use Joomla\CMS\Installer\InstallerHelper;
use Joomla\Database\DatabaseInterface;
use Nicode\Plugin\System\NicodeWebMonitor\Transport\BackupEndpoint;

/** @package Nicode.joomla.webmonitor
 * Locally vetted extension ZIPs. No downloads or remote paths.
 */
final class NativeExtensionUpdate
{
    public function __construct(private DatabaseInterface $db, private string $storage,
        private string $webRoot, private bool $offline, private string $maintenanceStorage = '') {}

    /** Discovery reads bounded permit metadata only. Every selected item needs a full review. */
    public function preparations(): array
    {
        foreach ([$this->storage, $this->storage.'/prepared'] as $dir) { BackupEndpoint::privateDirectory($dir, $this->webRoot); }
        $items = []; $scanned = 0; $truncated = false;
        foreach (new \DirectoryIterator($this->storage.'/prepared') as $entry) {
            if ($entry->isDot()) { continue; }
            if (++$scanned > 200 || count($items) >= 50) { $truncated = true; break; }
            $id = $entry->getFilename();
            if ($entry->isLink() || !$entry->isDir() || !preg_match('/^[a-z0-9-]{8,64}$/D', $id)) { continue; }
            if (file_exists($this->storage.'/journal/'.$id)) { continue; }
            if(file_exists($entry->getPathname().'/queued.json')||file_exists($entry->getPathname().'/cancelled.json')||is_link($entry->getPathname().'/cancelled.json'))continue;
            $path = $entry->getPathname().'/permit.json';
            if (!is_file($path) || is_link($path) || filesize($path) > 65536) { continue; }
            try {
                $bytes = (string)file_get_contents($path);
                $permit = json_decode($bytes, true, 32, JSON_THROW_ON_ERROR);
                if (($permit['operation'] ?? null) !== $id || ($permit['expires_at'] ?? 0) < time()
                    || ($permit['expires_at'] ?? 0) > time()+14400 || ($permit['writers_stopped'] ?? null) !== true
                    || ($permit['recovery_verified'] ?? null) !== true) { continue; }
                $items[] = ['operation'=>$id] + UpdateReview::project($permit, hash('sha256', $bytes), $this->offline);
            } catch (\Throwable) { /* Invalid metadata is not an executable candidate. */ }
        }
        return ['items'=>$items, 'truncated'=>$truncated];
    }

    public function handle(string $operation, bool $execute, bool $review = false, ?string $expectedReview = null): array
    {
        if (!preg_match('/^[a-z0-9-]{8,64}$/D', $operation)) { throw new \RuntimeException('Invalid operation'); }
        foreach ([$this->storage, $this->storage.'/journal', $this->storage.'/prepared'] as $dir) {
            BackupEndpoint::privateDirectory($dir, $this->webRoot);
        }
        $core = new ExtensionUpdate($this->storage.'/journal');
        // A receipt is authoritative even after the maintenance permit expires.
        if (is_dir($this->storage.'/journal/'.$operation)) {
            $receipt = $core->status($operation);
            return isset($receipt['plan']['before'])
                ? PackageReceipt::project((new PackageOperation($this->storage.'/journal'))->status($operation)) : $receipt;
        }
        $dir = $this->storage.'/prepared/'.$operation;
        if(is_file($dir.'/cancelled.json')||is_link($dir.'/cancelled.json')){BackupEndpoint::privateDirectory($dir,$this->webRoot);return UpdateCancellation::read($dir,$operation);}
        if(!$execute&&!$review&&is_file($dir.'/queued.json')){
            $raw=$this->db->setQuery("SELECT params FROM #__extensions WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor'")->loadResult();
            return (new ExtensionDispatch($this->db,json_decode((string)$raw,true,32,JSON_THROW_ON_ERROR)))->status($operation);
        }
        if($execute&&PHP_SAPI!=='cli'&&(file_exists($dir.'/queued.json')||is_link($dir.'/queued.json')))throw new \RuntimeException('Independent CLI required');
        if (!$execute && !$review) { throw new \OutOfBoundsException('Unknown operation'); }
        BackupEndpoint::privateDirectory($dir, $this->webRoot);
        $file = $dir.'/permit.json';
        if ((!$this->offline && !$review) || !is_file($file) || is_link($file) || filesize($file)>65536) {
            throw new \RuntimeException('Maintenance required');
        }
        $permitBytes = (string)file_get_contents($file);
        $permitHash = hash('sha256', $permitBytes);
        if ($expectedReview !== null && !hash_equals($expectedReview, $permitHash)) {
            throw new \RuntimeException('Reviewed preparation changed');
        }
        $permit = json_decode($permitBytes, true, 32, JSON_THROW_ON_ERROR);
        if($execute&&isset($permit['automatic'])&&PHP_SAPI!=='cli')throw new \RuntimeException('Independent CLI required');
        AutomaticWindow::check($this->db,$permit);
        if(($permit['environment']??null)!==ExtensionEnvironment::read($this->db))throw new \RuntimeException('Compatibility environment changed');
        if (($permit['kind'] ?? null)==='compound-package-v1') {
            $receipt = (new NativePackageUpdate($this->db,$this->storage,$this->webRoot,
                $this->offline,$this->maintenanceStorage))->handle($operation,$execute,$review,$expectedReview);
            return in_array($receipt['status']??'',['prepared','cancelled'],true)?$receipt:PackageReceipt::project($receipt);
        }
        if (($permit['operation'] ?? null) !== $operation || ($permit['writers_stopped'] ?? null) !== true
            || ($permit['recovery_verified'] ?? null) !== true
            || !is_int($permit['expires_at'] ?? null) || $permit['expires_at'] < time()
            || $permit['expires_at'] > time()+14400) { throw new \RuntimeException('Invalid permit'); }
        $plan = $permit['plan']; $identity = $permit['identity'];
        if (array_keys($identity) !== ['type','element','folder','client_id']
            || !in_array($identity['type'], ['plugin','module','component','template','library'], true)
            || !in_array($identity['client_id'], [0,1], true)
            || !preg_match('/^[a-z0-9_]+$/D', $identity['element'])
            || !preg_match('/^[a-z0-9_-]*$/D', $identity['folder'])) { throw new \RuntimeException('Unsupported identity'); }
        $inspect = function () use ($plan, $identity): array {
            // Libraries are uninstalled/reinstalled by Joomla: match the complete identity,
            // never a guessed replacement ID. Duplicates and surviving original rows fail closed.
            $where = $identity['type'] === 'library'
                ? 'type='.$this->db->quote($identity['type']).' AND element='.$this->db->quote($identity['element']).' AND folder='.$this->db->quote($identity['folder']).' AND client_id='.$identity['client_id']
                : 'extension_id='.(int)$plan['extension_id'];
            $rows = $this->db->setQuery('SELECT extension_id,type,element,folder,client_id,protected,package_id,manifest_cache FROM #__extensions WHERE '.$where)->loadAssocList();
            if (count($rows) !== 1) { throw new \RuntimeException('Ambiguous installed identity'); }
            $row = $rows[0];
            if ($identity['type'] === 'library' && (int)$row['package_id'] !== 0) { throw new \RuntimeException('Package-owned library unsupported'); }
            if ((int)$row['extension_id'] !== $plan['extension_id']
                && $this->db->setQuery('SELECT extension_id FROM #__extensions WHERE extension_id='.(int)$plan['extension_id'])->loadResult()) { throw new \RuntimeException('Original extension still present'); }
            if (!$row || (int)$row['protected'] !== 0 || $row['type'] !== $identity['type']
                || $row['element'] !== $identity['element'] || $row['folder'] !== $identity['folder']
                || (int)$row['client_id'] !== $identity['client_id']) { throw new \RuntimeException('Identity changed'); }
            $cache = json_decode($row['manifest_cache'], true, 16, JSON_THROW_ON_ERROR);
            return ['extension_id'=>(int)$row['extension_id'], 'version'=>$cache['version']];
        };
        $package = $dir.'/package.zip';
        if (!is_file($package) || is_link($package) || filesize($package)>67108864
            || !hash_equals($plan['package_sha256'], hash_file('sha256', $package))) {
            throw new \RuntimeException('Package changed');
        }
        // Check archive and manifest before invoking installer scripts or reserving effects.
        $zip = new \ZipArchive();
        if ($zip->open($package) !== true) { throw new \RuntimeException('Invalid archive'); }
        try {
            if ($zip->numFiles > 10000) { throw new \RuntimeException('Too many entries'); }
            $total = 0; $seen = [];
            for ($i=0; $i<$zip->numFiles; $i++) {
                $entry=$zip->statIndex($i); $name=$entry['name']; $total += $entry['size'];
                if (str_contains($name, '\\') || str_starts_with($name, '/') || str_contains($name, ':')
                    || in_array('..', explode('/', $name), true) || in_array('.', explode('/', $name), true)
                    || preg_match('#[. ](/|$)#', $name) || isset($seen[strtolower($name)]) || $total > 134217728) {
                    throw new \RuntimeException('Unsafe archive');
                }
                $seen[strtolower($name)] = true;
                if ($zip->getExternalAttributesIndex($i, $os, $attrs) && (($attrs >> 16) & 0170000) === 0120000) {
                    throw new \RuntimeException('Archive links unsupported');
                }
            }
            $filename = $identity['type'] === 'template' ? 'templateDetails.xml' : $identity['element'].'.xml';
            if ($identity['type'] === 'component' && $zip->locateName($filename) === false) {
                $filename = substr($identity['element'],4).'.xml';
            }
            $xml = $zip->getFromName($filename);
            if (!is_string($xml) || strlen($xml)>65536 || stripos($xml, '<!DOCTYPE')!==false
                || stripos($xml, '<!ENTITY')!==false) { throw new \RuntimeException('Invalid manifest'); }
            $manifest = simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET);
            if (!$manifest || ExtensionIdentity::read($manifest, $filename) !== $identity
                || (string)$manifest->version!==$plan['to']) {
                throw new \RuntimeException('Package identity/version mismatch');
            }
        } finally { $zip->close(); }
        // Reject a stale prepared plan before reserving shared maintenance. The primitive
        // checks again under the lock so a changed baseline can never reach installation.
        if ($inspect() !== ['extension_id'=>$plan['extension_id'], 'version'=>$plan['from']]) {
            throw new \RuntimeException('Installed baseline changed');
        }
        if ($review) { return UpdateReview::project($permit, $permitHash, $this->offline,
            (new MaintenanceGate($this->maintenanceStorage, $this->webRoot))->currentOwner() === null); }
        return (new MaintenanceGate($this->maintenanceStorage, $this->webRoot))->run('extension:'.$operation,
            function () use ($core, $operation, $plan, $identity, $inspect, $package, $manifest, $file, $permitHash, $permit): array {
            if($cancelled=UpdateCancellation::read(dirname($file),$operation))return $cancelled;
            AutomaticWindow::check($this->db,$permit);
            if(PHP_SAPI!=='cli'&&(file_exists(dirname($file).'/queued.json')||is_link(dirname($file).'/queued.json')))throw new \RuntimeException('Independent CLI required');
            clearstatcache(true, $file);
            if (is_link($file) || !is_file($file) || !hash_equals($permitHash, hash_file('sha256', $file))
                || $permit['expires_at'] < time() || $permit['environment']!==ExtensionEnvironment::read($this->db)) { throw new \RuntimeException('Reviewed preparation expired or changed'); }
            return $core->run($operation, $plan, true, true, $inspect, function ($digest) use ($package, $manifest): bool {
            if (!hash_equals($digest, hash_file('sha256', $package))) { throw new \RuntimeException('Package changed'); }
            $p = InstallerHelper::unpack($package, true);
            if (!$p) { throw new \RuntimeException('Unpack failed'); }
            try {
                $installer = new Installer(); $installer->setDatabase($this->db);
                $installer->setPath('source', $p['extractdir']);
                if ($p['type'] !== (string)$manifest['type'] || !$installer->findManifest()
                    || $installer->manifest->asXML() !== $manifest->asXML()) {
                    throw new \RuntimeException('Installer selected a different manifest');
                }
                return $installer->install($p['extractdir']);
            } finally { \Joomla\Filesystem\Folder::delete($p['extractdir']); }
        }, $identity['type'] === 'library');
        });
    }
}
