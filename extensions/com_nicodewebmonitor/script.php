<?php
/** @license GPL-2.0-or-later */
defined('_JEXEC') or die;
class Com_NicodewebmonitorInstallerScript
{
    public function preflight(string $type, $parent): bool
    {
        if ($type === 'uninstall') return true;
        if (!$this->requirements()) return false;

        // Joomla may record the newest schema version on reinstall even when
        // CREATE TABLE IF NOT EXISTS kept an older, deliberately retained table.
        // Establish the current invariant BEFORE incremental SQL is considered.
        $db=\Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
        // Establish the current latest-observation table from the single reference DDL.
        $schema=file_get_contents(__DIR__.'/administrator/sql/install.mysql.utf8.sql');
        if(!preg_match_all('/CREATE TABLE IF NOT EXISTS `#__nwm_[a-z_]+`[^;]+;/s',$schema,$matches))return false;
        foreach($matches[0] as $statement)$db->setQuery($statement)->execute();
        $table=$db->replacePrefix('#__nwm_sites');
        if (in_array($table,$db->getTableList(),true)
            && !isset($db->getTableColumns($table)['connection_type'])) {
            $db->setQuery('ALTER TABLE '.$db->quoteName($table)." ADD COLUMN ".$db->quoteName('connection_type')." varchar(8) NOT NULL DEFAULT 'https'")->execute();
        }
        return true;
    }

    public function uninstall($parent): void
    {
        $db=\Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
        $db->setQuery("UPDATE #__scheduler_tasks SET state=0 WHERE type IN ('nicode.monitor','nicode.operations')")->execute();
        $db->setQuery('DELETE FROM #__nwm_pairing')->execute();
        $db->setQuery('UPDATE #__nwm_api_keys SET revoked_at='.time().' WHERE revoked_at=0')->execute();
        $db->setQuery("UPDATE #__nwm_jobs j JOIN #__nwm_api_jobs a ON a.job=j.id SET j.state='revoked' WHERE j.state IN ('pending','paused')")->execute();
        $db->setQuery("UPDATE #__nwm_quality_policies SET enabled=0,state='paused',reason='quality_provider_disabled'")->execute();
        $db->setQuery('UPDATE #__nwm_quality_providers SET enabled=0')->execute();
        $db->setQuery("UPDATE #__nwm_security_policies SET enabled=0,state='paused',reason='security_scope_changed'")->execute();
        $db->setQuery('UPDATE #__nwm_security_feed SET enabled=0')->execute();
        $db->setQuery("UPDATE #__nwm_quality_jobs SET state='cancelled',stop_requested=1 WHERE state='queued'")->execute();
        $db->setQuery("UPDATE #__nwm_quality_jobs SET resume_state=state,state='paused',stop_requested=1 WHERE state IN ('polling','fetching')")->execute();
        $db->setQuery("UPDATE #__nwm_quality_jobs SET stop_requested=1 WHERE state='starting'")->execute();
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
            ? 'Nicode Web Monitor — Central: no se puede instalar. Requisitos incumplidos: '.implode(', ',$missing).'. Joomla detectado: '.JVERSION.'; PHP: '.PHP_VERSION.'.'
            : 'Nicode Web Monitor — Central: cannot install. Missing requirements: '.implode(', ',$missing).'. Detected Joomla: '.JVERSION.'; PHP: '.PHP_VERSION.'.';
        if(version_compare(PHP_VERSION,'8.3.0','<'))$message.=$spanish?' Selecciona PHP 8.3 o posterior en el alojamiento.':' Select PHP 8.3 or newer in the hosting settings.';
        if($php)$message.=$spanish
            ? ' Activa las extensiones indicadas en el PHP que utiliza esta web desde el alojamiento y vuelve a instalar el paquete.'
            : ' Enable the listed extensions in the PHP used by this website through your hosting settings, then install the package again.';
        if((version_compare(JVERSION,'5.4.0','<')||version_compare(JVERSION,'7.0.0','>=')))$message.=$spanish?' Se necesita Joomla 5.4 o Joomla 6.':' Joomla 5.4 or Joomla 6 is required.';
        $app->enqueueMessage($message,'error');
        return false;
    }
}
