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
            foreach(\Nicode\Component\NicodeConnector\Administrator\Service\CapabilityPolicy::hashFields() as $key)$params->set($key,'');
            $db->setQuery('UPDATE #__extensions SET params='.$db->quote($params->toString())." WHERE type='plugin' AND folder='system' AND element='nicodewebmonitor'")->execute();
        }
    }
    private function requirements(): bool
    {
        $missing=[];$php=[];
        if(version_compare(PHP_VERSION,'8.3.0','<'))$missing[]='PHP 8.3+';
        if((version_compare(JVERSION,'5.4.0','<')||version_compare(JVERSION,'7.0.0','>=')))$missing[]='Joomla 5.4 / 6';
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
        if(version_compare(PHP_VERSION,'8.3.0','<'))$message.=$spanish?' Selecciona PHP 8.3 o posterior en el alojamiento.':' Select PHP 8.3 or newer in the hosting settings.';
        if($php)$message.=$spanish
            ? ' Activa las extensiones indicadas en el PHP que utiliza esta web desde el alojamiento y vuelve a instalar el paquete.'
            : ' Enable the listed extensions in the PHP used by this website through your hosting settings, then install the package again.';
        if((version_compare(JVERSION,'5.4.0','<')||version_compare(JVERSION,'7.0.0','>=')))$message.=$spanish?' Se necesita Joomla 5.4 o Joomla 6.':' Joomla 5.4 or Joomla 6 is required.';
        $app->enqueueMessage($message,'error');
        return false;
    }
}
