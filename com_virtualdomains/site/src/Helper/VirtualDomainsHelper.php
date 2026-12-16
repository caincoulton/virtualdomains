<?php

namespace Janguo\Component\VirtualDomains\Site\Helper;

defined('_JEXEC') or die;

use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Router\Route;
use stdClass;
use VirtualDomains\Internal\Menu\MenuClassifier;
use VirtualDomains\Internal\Menu\MenuTreeService;
use VirtualDomains\Service\VirtualDomainsService;

abstract class VirtualDomainsHelper
{
    /**
     * Retrieves absolute URL for menu item that belongs to a menu tree associated with another domain, but that domain is
     * contained within the current multi-site Joomla installation
     * 
     * @param int $itemId Menu item id
     *
     * @return string
     * @throws \RuntimeException if the item or its owning domain cannot be determined.
     */
    public static function getCrossDomainLink($itemId) {
        /** @var SiteApplication */
        $app = Factory::getApplication();

        $item = $app->getMenu()->getItem((int) $itemId);

        if (!$item) {
            throw new \RuntimeException('The requested menu item does not exist or is unpublished.');
        }

        $vd = VirtualDomainsService::getInstance();
        $root = null;

        foreach (array_reverse(MenuTreeService::getPathToRoot((int) $item->id)) as $ancestor) {
            if (
                $ancestor->type !== 'component'
                || !is_string(parse_url($ancestor->link ?? '', PHP_URL_QUERY))
            ) {
                continue;
            }

            if (MenuClassifier::isVirtualGlobal($ancestor)) {
                return Route::link('site', 'index.php?Itemid=' . (int) $item->id);
            }

            if (MenuClassifier::isVirtualDomainRoot($ancestor)) {
                $root = $ancestor;
                break;
            }
        }

        if (!$root) {
            throw new \RuntimeException('The requested menu item does not belong to a Virtual Domain root.');
        }

        $db = Factory::getDbo();
        $query = $db->getQuery(true)
            ->select('*')
            ->from($db->quoteName('#__virtualdomains'))
            ->where($db->quoteName('state') . ' = 1');
        $domains = $db->setQuery($query)->loadObjectList();
        $domain = null;

        foreach ($domains as $candidate) {
            foreach ($vd->getLanguageRoots($candidate) as $definition) {
                if ((int) $definition->vdroot_menuid === (int) $root->id) {
                    if ($domain !== null) {
                        throw new \RuntimeException('Multiple Virtual Domains own the requested menu item.');
                    }

                    $domain = $candidate;
                    break;
                }
            }
        }

        if (!$domain || empty($domain->domain)) {
            throw new \RuntimeException('No published Virtual Domain owns the requested menu item.');
        }

        $url = 'index.php?Itemid=' . (int) $item->id;
        $language = in_array($item->language, ['*', '', null], true)
            ? $root->language
            : $item->language;

        if ($app->getLanguageFilter() && !in_array($language, ['*', '', null], true)) {
            $url .= '&lang=' . rawurlencode($language);
        }

        $currentDomain = $vd->getCurrentDomain();
        $vd->setCurrentDomain($domain);

        try {
            $route = Route::link('site', $url);
        } finally {
            $vd->setCurrentDomain($currentDomain);
        }

        return '//' . $domain->domain . $route;
    }

    /**
     * Gets all the menu items for the current menu based on the current domain.
     *
     * @return MenuItem[]
     */
    public static function getCurrentMenuItems() {
        $home = VirtualDomainsService::getInstance()->getCurrentHome();

        if (!$home) {
            throw new \RuntimeException('No homepage is configured for the current Virtual Domain.');
        }

        /** @var SiteApplication */
        $app = Factory::getApplication();
        $menu = $app->getMenu('site');
        return $menu->getItems('menutype', $home->menutype);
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