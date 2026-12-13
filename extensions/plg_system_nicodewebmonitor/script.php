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
        if($type==='uninstall')return true;
        if(!version_compare(JVERSION,'6.0.0','>='))return false;
        // Establish this owner's current security infrastructure on install/update.
        $sql=file_get_contents(__DIR__.'/sql/install.mysql.utf8.sql');
        \Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class)->setQuery($sql)->execute();
        return true;
    }
}
