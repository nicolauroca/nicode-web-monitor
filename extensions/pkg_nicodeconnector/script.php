<?php
/** @license GPL-2.0-or-later */
defined('_JEXEC') or die;
class Pkg_NicodeconnectorInstallerScript
{
    private bool $newAuthentication=false;
    public function preflight(string $type,$parent): bool
    {
        if($type!=='uninstall')$this->newAuthentication=!(int)\Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class)->setQuery("SELECT extension_id FROM #__extensions WHERE type='plugin' AND folder='authentication' AND element='nicodewebmonitor'")->loadResult();
        return $type==='uninstall' || $this->requirements();
    }
    public function postflight(string $type,$parent):void
    {
        if($type==='uninstall')return;
        $db=\Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
        if($this->newAuthentication)$db->setQuery("UPDATE #__extensions SET enabled=1 WHERE type='plugin' AND folder='authentication' AND element='nicodewebmonitor'")->execute();
        $raw=$db->setQuery("SELECT params FROM #__extensions WHERE type='component' AND element='com_nicodeconnector'")->loadResult();$p=new \Joomla\Registry\Registry($raw??'{}');
        if($p->get('release_channel','stable')!=='development')return;
        $url='https://raw.githubusercontent.com/nicolauroca/nicode-web-monitor/main/updates/connector-development.xml';
        $db->setQuery('UPDATE #__update_sites s JOIN #__update_sites_extensions x ON x.update_site_id=s.update_site_id JOIN #__extensions e ON e.extension_id=x.extension_id SET s.location='.$db->quote($url).",s.last_check_timestamp=0 WHERE e.type='package' AND e.element='pkg_nicodeconnector'")->execute();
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
