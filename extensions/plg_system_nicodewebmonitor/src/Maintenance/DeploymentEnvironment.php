<?php
declare(strict_types=1);
namespace Nicode\Plugin\System\NicodeWebMonitor\Maintenance;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;

final class DeploymentEnvironment
{
    public function __construct(private DatabaseInterface $db, private string $storage) {}
    public function observe(): array
    {
        $core = InstalledCore::inspect(); $version = $this->db->getVersion();
        $vendor = stripos($version, 'mariadb') !== false ? 'mariadb' : 'mysql';
        if (!preg_match('/^\d+(?:\.\d+){1,3}/', $version, $m)) throw new \RuntimeException('database_version_unknown');
        $extensions = array_map('strtolower', get_loaded_extensions()); sort($extensions, SORT_STRING);
        $databaseModel=Factory::$application->bootComponent('com_installer')->getMVCFactory()->createModel('Database','Administrator',['ignore_request'=>true]);
        $schemaErrors=0;
        foreach($databaseModel->getItems() as $item){if(!isset($item['errorsCount'])||!is_numeric($item['errorsCount']))throw new \RuntimeException('schema_check_unavailable');$schemaErrors+=(int)$item['errorsCount'];}
        $free = disk_free_space($this->storage);
        return ['joomla'=>$core['runtime_version'], 'php'=>PHP_VERSION, 'database_vendor'=>$vendor, 'database'=>$m[0],
            'php_extensions'=>$extensions, 'schema_errors'=>max($core['schema_errors'],$schemaErrors), 'free_bytes'=>$free === false ? null : (int)$free,
            'offline'=>(bool)Factory::getConfig()->get('offline')];
    }
    public function installed(): array
    {
        $rows = $this->db->setQuery('SELECT extension_id,type,element,folder,client_id,package_id,protected,enabled,manifest_cache FROM #__extensions ORDER BY type,element,folder,client_id,extension_id',0,10001)->loadAssocList();
        if (count($rows)>10000) throw new \RuntimeException('inventory_limit');
        return array_map(static function($row) {
            $manifest = json_decode($row['manifest_cache'], true);
            return ['id'=>(int)$row['extension_id'], 'identity'=>['type'=>$row['type'], 'element'=>$row['element'], 'folder'=>$row['folder'], 'client_id'=>(int)$row['client_id']],
                'version'=>$manifest['version'] ?? null, 'package_id'=>(int)$row['package_id'], 'protected'=>(int)$row['protected'], 'enabled'=>(int)$row['enabled']];
        }, $rows);
    }
}
