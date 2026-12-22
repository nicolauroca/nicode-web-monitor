<?php
/** @license GPL-2.0-or-later */
defined('_JEXEC') or die;

class PlgSystemNicodewebmonitorInstallerScript
{
    public function uninstall($parent):void{
        $db=\Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);$raw=$db->setQuery("SELECT params FROM #__extensions WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor'")->loadResult();$p=new \Joomla\Registry\Registry($raw??'{}');$id=(int)$p->get('backup_service_user',0);
        if($id){$db->setQuery("UPDATE #__users SET block=1 WHERE id=".$id." AND username LIKE 'nwm-backup-%'")->execute();$db->setQuery("DELETE FROM #__user_profiles WHERE user_id=".$id." AND profile_key IN ('joomlatoken.token','joomlatoken.enabled')")->execute();}
    }
    public function preflight(string $type, $parent): bool
    {
        if($type==='update'){try{if(class_exists(\Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeClone::class))(new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeClone(\Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class),\Joomla\CMS\Factory::getApplication()->get('secret')))->assertRetirable(true);}catch(\Throwable){\Joomla\CMS\Factory::getApplication()->enqueueMessage('Revisa y cierra primero los intentos de clonado antes de actualizar el Conector.','error');return false;}}
        if($type==='uninstall'){
            try{if(class_exists(\Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeClone::class))(new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeClone(\Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class),\Joomla\CMS\Factory::getApplication()->get('secret')))->assertRetirable();}catch(\Throwable){\Joomla\CMS\Factory::getApplication()->enqueueMessage('Revisa y cierra primero los intentos de clonado en Conector → Clonado.','error');return false;}

            $db=\Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);if(in_array($db->replacePrefix('#__nwm_connector_file_operations'),$db->getTableList(),true)&&(int)$db->setQuery("SELECT COUNT(*) FROM #__nwm_connector_file_operations WHERE state IN ('executing','verifying','uncertain')")->loadResult()){\Joomla\CMS\Factory::getApplication()->enqueueMessage('Revisa primero el cambio de archivos pendiente en Conector → Archivos.','error');return false;}if(in_array($db->replacePrefix('#__nwm_connector_user_operations'),$db->getTableList(),true)&&(int)$db->setQuery("SELECT COUNT(*) FROM #__nwm_connector_user_operations WHERE state IN ('executing','verifying','uncertain')")->loadResult()){\Joomla\CMS\Factory::getApplication()->enqueueMessage('Revisa y cierra primero los cambios de usuarios en Conector → Usuarios.','error');return false;}

            try{if(class_exists(\Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeAdminAccess::class))(new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeAdminAccess(\Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class),\Joomla\CMS\Factory::getApplication()->get('secret')))->revokeAll();}
            catch(\Throwable){\Joomla\CMS\Factory::getApplication()->enqueueMessage('No se puede retirar el motor sin confirmar el cierre de sus sesiones temporales.','error');return false;}return true;
        }

        if(version_compare(PHP_VERSION,'8.3.0','<')||version_compare(JVERSION,'5.4.0','<')||version_compare(JVERSION,'7.0.0','>='))return false;
        // Establish this owner's current security infrastructure on install/update.
        $sql=file_get_contents(__DIR__.'/sql/install.mysql.utf8.sql');
        $db=\Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);foreach(\Joomla\Database\DatabaseDriver::splitSql($sql) as $query)if(trim($query)!=='')$db->setQuery($query)->execute();
        return true;
    }
}
