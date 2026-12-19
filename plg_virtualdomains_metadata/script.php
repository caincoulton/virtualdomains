<?php

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\Database\DatabaseInterface;

return new class implements InstallerScriptInterface
{
    /**
     * Enable the plugin when it is first installed.
     *
     * @param InstallerAdapter $adapter Joomla installer adapter.
     * @return bool Whether installation succeeded.
     */
    public function install(InstallerAdapter $adapter): bool
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)->update($db->quoteName('#__extensions'))
            ->set($db->quoteName('enabled') . ' = 1')
            ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
            ->where($db->quoteName('folder') . ' = ' . $db->quote('virtualdomains'))
            ->where($db->quoteName('element') . ' = ' . $db->quote('metadata'));
        $db->setQuery($query)->execute();

        return true;
    }

    /**
     * @param InstallerAdapter $adapter Joomla installer adapter.
     * @return bool Whether the update succeeded.
     */
    public function update(InstallerAdapter $adapter): bool
    {
        return true;
    }

    /**
     * @param InstallerAdapter $adapter Joomla installer adapter.
     * @return bool Whether uninstallation succeeded.
     */
    public function uninstall(InstallerAdapter $adapter): bool
    {
        return true;
    }

    /**
     * @param string $type Installer action.
     * @param InstallerAdapter $adapter Joomla installer adapter.
     * @return bool Whether preflight succeeded.
     */
    public function preflight(string $type, InstallerAdapter $adapter): bool
    {
        return true;
    }

    /**
     * @param string $type Installer action.
     * @param InstallerAdapter $adapter Joomla installer adapter.
     * @return bool Whether postflight succeeded.
     */
    public function postflight(string $type, InstallerAdapter $adapter): bool
    {
        return true;
    }
};
