<?php

namespace Janguo\Component\VirtualDomains\Site\Helper;

defined('_JEXEC') or die;

use Janguo\Component\VirtualDomains\Site\Model\VirtualDomainModel;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Router\Route;
use stdClass;
use VirtualDomains\Service\VirtualDomainsService;

abstract class VirtualDomainsHelper
{
    /**
     * Retrieves absolute URL for menu item that belongs to a menu tree associated with another domain, but that domain is
     * contained within the current multi-site Joomla installation
     * 
     * @param $itemId Menu item id
     * 
     * @return string
     */
    public static function getCrossDomainLink($itemId) {
        /** @var SiteApplication */
        $app = Factory::getApplication();

        $menu = $app->getMenu();
        $item = $menu->getItem($itemId);

        $db = Factory::getDbo();
        $query = $db->getQuery(true);
        $query->select('`domain`')
            ->from('#__virtualdomains AS vd')
            ->join('INNER', '#__menu AS m ON m.id = vd.menuid')
            ->where('`menutype` = \'' . $item->menutype . '\'')
            ->where('vd.state > 0');

        // echo str_replace('#_', 'j25', $query->__toString());
        
        $db->setQuery($query);
        $domain = $db->loadResult();

        return (strlen($domain) > 0 ? '//' . $domain : '') . Route::_('index.php?Itemid=' . $item->id);
    }

    /**
     * Gets all the menu items for the current menu based on the current domain.
     *
     * @return MenuItem[]
     */
    public static function getCurrentMenuItems() {
        $model = new VirtualDomainModel();
        $vd = $model->getCurrentDomain();

        /** @var SiteApplication */
        $app = Factory::getApplication();
        $menu = $app->getMenu('site');
        $homeMenuItem = $menu->getItem($vd->home_menuid);
        $menuType = $homeMenuItem->menutype;
        return $menu->getItems(array('menutype'), array($menuType));
    }

    /**
     * Gets custom config values for current domain
     *
     * @return Object
     */
    public static function getTemplateCustomConfig() {
        $vd = VirtualDomainsService::getInstance();
        $domain = $vd->getCurrentDomain();

        $config = new stdClass();

        if (!$domain) {
            return $config;
        }

        $customConfig = json_decode(
            $domain->custom_config ?? '{}'
        );

        if (!$customConfig) {
            return $config;
        }

        foreach ($customConfig as $row) {

            if (
                empty($row->key)
                || !isset($row->value)
            ) {
                continue;
            }

            $config->{$row->key} = $row->value;
        }

        return $config;
    }

    /**
     * Gets custom config value for current domain
     *
     * @param string $key
     * @param mixed $default
     * @return mixed
     */
    public static function getTemplateCustomConfigValue(
        string $key,
        mixed $default = null
    ): mixed
    {
        $config = self::getTemplateCustomConfig();

        return $config->{$key} ?? $default;
    }
}