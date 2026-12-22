<?php
declare(strict_types=1);
/** Fresh-process verification of core_operation_native.php's lost final response. */
if (PHP_SAPI !== 'cli' || count($argv) !== 4 || $argv[3] !== '--allow-disposable-writes'
    || !is_file($argv[1].'/.nwm-disposable-core') || !is_dir($argv[2])) { exit(2); }
$site = realpath($argv[1]);
$storage = realpath($argv[2]);
if (!$site || !$storage || is_link($argv[2])) { exit(2); }
$siteKey = strtolower(str_replace('\\', '/', $site));
$storageKey = strtolower(str_replace('\\', '/', $storage));
if ($siteKey === $storageKey || str_starts_with($storageKey, $siteKey.'/')
    || str_starts_with($siteKey, $storageKey.'/')) { exit(2); }
$_SERVER['HTTP_HOST'] = 'joomla.invalid'; $_SERVER['REQUEST_URI'] = '/cli';
$_SERVER['SCRIPT_NAME'] = '/cli/joomla.php'; $_SERVER['HTTPS'] = 'on';
define('_JEXEC', 1); define('JPATH_BASE', $site);
require JPATH_BASE.'/includes/defines.php'; require JPATH_BASE.'/includes/framework.php';
$container = Joomla\CMS\Factory::getContainer();
$container->alias('session', 'session.cli')->alias(Joomla\Session\SessionInterface::class, 'session.cli');
Joomla\CMS\Factory::$application = $container->get(Joomla\CMS\Application\ConsoleApplication::class);
Joomla\CMS\Factory::$application->createExtensionNamespaceMap();
$db = $container->get(Joomla\Database\DatabaseInterface::class);
if ((int)$db->setQuery('SELECT @@port')->loadResult() !== 3308) { exit(2); }
require __DIR__.'/../tools/InstalledCore.php';
require __DIR__.'/../tools/CoreOperation.php';
$checks = [];
$check = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) { throw new RuntimeException($label); }
    $checks[] = $label;
};
$journal = new Nicode\Maintenance\CoreOperation($storage);
$before = $journal->status('native-core-256');
$check($before['status'] === 'uncertain', 'lost final response retains an uncertain reservation');
$check(!is_file($storage.'/op-native-core-256/returned.json'), 'installer success was not acknowledged');
$observed = Nicode\Maintenance\InstalledCore::inspect();
$check($observed['runtime_version'] === $before['plan']['to']
    && $observed['manifest_version'] === $before['plan']['to']
    && $observed['database_version'] === $before['plan']['to']
    && $observed['schema_errors'] === 0, 'fresh Joomla process verifies version, manifest, database and native schema');
$verified = $journal->reconcile('native-core-256', fn() => Nicode\Maintenance\InstalledCore::inspect());
$check($verified['status'] === 'verified', 'reconciliation records existing native effects');
$calls = 0;
$again = $journal->execute('native-core-256', $before['plan'], true, true,
    fn() => Nicode\Maintenance\InstalledCore::inspect(), function () use (&$calls): bool { ++$calls; return true; });
$check($calls === 0 && $again['status'] === 'verified', 'repeating the request cannot invoke the installer');
$check($journal->reconcile('native-core-256', static function (): array {
    throw new RuntimeException('Verified receipt must be retained');
}) === $verified, 'verified receipt is stable on later reconciliation');
echo json_encode(['passed'=>count($checks), 'checks'=>$checks, 'from'=>$before['plan']['from'],
    'to'=>$observed['runtime_version']], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT)."\n";
