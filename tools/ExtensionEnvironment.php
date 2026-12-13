<?php
declare(strict_types=1);
namespace Nicode\Maintenance;
/** Compatibility context stays fixed between provider preparation and installation. */
final class ExtensionEnvironment
{
    public static function read(\Joomla\Database\DatabaseInterface $db):array{
        return ['joomla'=>JVERSION,'php'=>PHP_VERSION,'database_type'=>$db->getServerType(),'database_version'=>$db->getVersion()];
    }
}
