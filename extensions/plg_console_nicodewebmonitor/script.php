<?php
/** @license GPL-2.0-or-later */
defined('_JEXEC') or die;

class PlgConsoleNicodewebmonitorInstallerScript
{
    public function preflight(string $type, $parent): bool
    {
        return $type === 'uninstall' || (version_compare(PHP_VERSION,'8.3.0','>=') && version_compare(JVERSION, '5.4.0', '>=') && version_compare(JVERSION, '7.0.0', '<'));
    }
}
