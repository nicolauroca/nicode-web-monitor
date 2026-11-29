<?php
/** @license GPL-2.0-or-later */
defined('_JEXEC') or die;

class PlgSystemNicodewebmonitorInstallerScript
{
    public function preflight(string $type, $parent): bool
    {
        if($type==='uninstall')return true;
        if(!version_compare(JVERSION,'6.0.0','>='))return false;
        // Establish this owner's current security infrastructure on install/update.
        $sql=file_get_contents(__DIR__.'/sql/install.mysql.utf8.sql');
        \Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class)->setQuery($sql)->execute();
        return true;
    }
}
