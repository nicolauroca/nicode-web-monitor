<?php
/** @license GPL-2.0-or-later */
defined('_JEXEC') or die;
class Com_NicodeconnectorInstallerScript
{
    public function preflight(string $type, $parent): bool
    {
        if($type==='update'){try{if(class_exists(\Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeClone::class))(new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeClone(\Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class),\Joomla\CMS\Factory::getApplication()->get('secret')))->assertRetirable(true);}catch(\Throwable){\Joomla\CMS\Factory::getApplication()->enqueueMessage('Revisa y cierra primero los intentos de clonado antes de actualizar el Conector.','error');return false;}}
        if($type==='uninstall'){
            try{if(class_exists(\Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeClone::class))(new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeClone(\Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class),\Joomla\CMS\Factory::getApplication()->get('secret')))->assertRetirable();}catch(\Throwable){\Joomla\CMS\Factory::getApplication()->enqueueMessage('Revisa y cierra primero los intentos de clonado en Conector → Clonado.','error');return false;}

            $db=\Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);if(in_array($db->replacePrefix('#__nwm_connector_file_operations'),$db->getTableList(),true)&&(int)$db->setQuery("SELECT COUNT(*) FROM #__nwm_connector_file_operations WHERE state IN ('executing','verifying','uncertain')")->loadResult()){\Joomla\CMS\Factory::getApplication()->enqueueMessage('Revisa primero el cambio de archivos pendiente en Conector → Archivos.','error');return false;}if(in_array($db->replacePrefix('#__nwm_connector_user_operations'),$db->getTableList(),true)&&(int)$db->setQuery("SELECT COUNT(*) FROM #__nwm_connector_user_operations WHERE state IN ('executing','verifying','uncertain')")->loadResult()){\Joomla\CMS\Factory::getApplication()->enqueueMessage('Revisa y cierra primero los cambios de usuarios en Conector → Usuarios.','error');return false;}

            try{if(class_exists(\Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeAdminAccess::class))(new \Nicode\Plugin\System\NicodeWebMonitor\Maintenance\NativeAdminAccess(\Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class),\Joomla\CMS\Factory::getApplication()->get('secret')))->revokeAll();}
            catch(\Throwable){\Joomla\CMS\Factory::getApplication()->enqueueMessage('No se puede retirar el motor sin confirmar el cierre de sus sesiones temporales.','error');return false;}return true;
        }
        return $this->requirements();
    }
    public function uninstall($parent): void
    {
        // Removing the connector UI must not leave remote maintenance authorised.
        $db=\Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
        $raw=$db->setQuery("SELECT params FROM #__extensions WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor'")->loadResult();
        if ($raw!==null) {
            $params=new \Joomla\Registry\Registry($raw);
            $id=(int)$params->get('backup_service_user',0);if($id)$db->setQuery("UPDATE #__users SET block=1 WHERE id=".$id." AND username LIKE 'nwm-backup-%'")->execute();$params->set('backup_api_token','');$params->set('access_enabled',false);$params->set('activity_record',false);$params->set('activity_share',false);
            foreach(['clone_source_token_hash','clone_target_token_hash','files_token_hash','file_manage_token_hash','users_token_hash','user_manage_token_hash','token_hash','backup_token_hash','update_token_hash','core_token_hash','action_token_hash','deployment_token_hash','lifecycle_token_hash','access_token_hash','activity_token_hash','security_token_hash','integrity_token_hash','automatic_token_hash'] as $key)$params->set($key,'');
            $db->setQuery('UPDATE #__extensions SET params='.$db->quote($params->toString())." WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor'")->execute();
        }
    }
    private function requirements(): bool
    {
        $missing=[];$php=[];
        if(version_compare(JVERSION,'6.0.0','<'))$missing[]='Joomla 6.0+';
        foreach(['sodium'=>'Sodium (ext-sodium)','curl'=>'cURL (ext-curl)'] as $extension=>$label){
            if(!extension_loaded($extension)){$missing[]=$label;$php[]=$label;}
        }
        if(!in_array(\Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class)->getServerType(),['mysql','mariadb'],true))$missing[]='MySQL / MariaDB';
        if(!$missing)return true;
        $app=\Joomla\CMS\Factory::getApplication();
        $spanish=str_starts_with($app->getLanguage()->getTag(),'es');
        $message=$spanish
            ? 'Nicode Web Monitor — Conector: no se puede instalar. Requisitos incumplidos: '.implode(', ',$missing).'. Joomla detectado: '.JVERSION.'; PHP: '.PHP_VERSION.'.'
            : 'Nicode Web Monitor — Conector: cannot install. Missing requirements: '.implode(', ',$missing).'. Detected Joomla: '.JVERSION.'; PHP: '.PHP_VERSION.'.';
        if($php)$message.=$spanish
            ? ' Activa las extensiones indicadas en el PHP que utiliza esta web desde el alojamiento y vuelve a instalar el paquete.'
            : ' Enable the listed extensions in the PHP used by this website through your hosting settings, then install the package again.';
        if(version_compare(JVERSION,'6.0.0','<'))$message.=$spanish?' Se necesita Joomla 6 o posterior.':' Joomla 6 or newer is required.';
        $app->enqueueMessage($message,'error');
        return false;
    }
}
