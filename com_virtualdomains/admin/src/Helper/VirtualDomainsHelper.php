<?php

namespace Janguo\Component\VirtualDomains\Administrator\Helper;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;

abstract class VirtualDomainsHelper
{
	protected static array $cache = [];
	protected static array $routeIndex = [];
	protected static array $visibleSegmentsCache = [];

	/**
     * Get menu item by id.
     */
    public static function getMenuItem(int $id): ?object
    {
        if (isset(self::$cache[$id])) {
            return self::$cache[$id];
        }

        $db = Factory::getDbo();

        $query = $db->getQuery(true)
            ->select('*')
            ->from($db->quoteName('#__menu'))
            ->where($db->quoteName('id') . ' = ' . (int) $id);

        $db->setQuery($query);

        self::$cache[$id] = $db->loadObject();

        return self::$cache[$id];
    }

    /**
     * Determine whether item is a VD Root.
     */
    public static function isVirtualDomainRoot(object $item): bool
    {
		return self::isMenuItemType(
			$item,
			'vdroot'
		);
    }

    /**
     * Determine whether item is a VD Container.
     */
    public static function isVirtualMenuContainer(object $item): bool
    {
		return self::isMenuItemType(
			$item,
			'vdcontainer'
		);
    }

	/**
	 * 
	 */
	public static function isVirtualGlobal(object $item): bool
	{
		return self::isMenuItemType(
			$item,
			'vdglobal'
		);
	}

    /**
     * Find the VD root for a menu item.
     */
    public static function findVirtualDomainRoot(int $menuId): ?object
    {
        $item = self::getMenuItem($menuId);

        if (!$item) {
            return null;
        }

        while ($item) {

            if (self::isVirtualDomainRoot($item)) {
                return $item;
            }

            if (!$item->parent_id) {
                break;
            }

            $item = self::getMenuItem((int) $item->parent_id);
        }

        return null;
    }

    /**
     * Check whether a menu item belongs to a VD Root.
     */
    public static function belongsToVirtualDomainRoot(
        int $menuId,
        int $rootId
    ): bool {
        $root = self::findVirtualDomainRoot($menuId);

        if (!$root) {
            return false;
        }

        return (int) $root->id === $rootId;
    }

    /**
     * Get all descendants of a root.
     */
    public static function getDescendants(
        int $rootId,
        bool $includeRoot = false
    ): array {
        $root = self::getMenuItem($rootId);

        if (!$root) {
            return [];
        }

        $db = Factory::getDbo();

        $query = $db->getQuery(true)
            ->select('*')
            ->from($db->quoteName('#__menu'))
            ->where('lft >= ' . (int) $root->lft)
            ->where('rgt <= ' . (int) $root->rgt)
            ->order('lft');

        if (!$includeRoot) {
            $query->where('id <> ' . (int) $rootId);
        }

        $db->setQuery($query);

        return (array) $db->loadObjectList();
    }

	/**
	 * Get menu ancestry from root to item.
	 */
	public static function getPathToRoot(int $menuId): array
	{
		$path = [];

		$item = self::getMenuItem($menuId);

		while ($item) {

			$path[] = $item;

			if (!$item->parent_id) {
				break;
			}

			$item = self::getMenuItem(
				(int) $item->parent_id
			);
		}

		return array_reverse($path);
	}

	/**
	 * Get visible ancestors excluding VD Roots and Containers.
	 */
	public static function getVisibleAncestors(int $menuId): array
	{
		return array_values(
			array_filter(
				self::getPathToRoot($menuId),
				function ($item) {

					// Joomla menu root
					if ((int) $item->id === 1) {
						return false;
					}

					if (self::isInfrastructureNode($item)) {
						return false;
					}

					return true;
				}
			)
		);
	}

	/**
	 * Build visible route from menu ancestry.
	 */
	public static function getVisibleRoute(int $menuId, ?string $languageTag = null): string
	{
		$segments = [];

		foreach (self::getVisibleAncestors($menuId) as $item) {

			// Skip home page alias in route
			if ((int) $item->home === 1) {
				continue;
			}

			$segments[] = $item->alias;
		}

		return '/' . implode('/', $segments);
	}

	/**
	 * Get visible route segments from menu ancestry.
	 */
	public static function getVisibleSegments(int $menuId, ?string $languageTag = null): array
    {
		if (isset(self::$visibleSegmentsCache[$menuId])) {
			return self::$visibleSegmentsCache[$menuId];
		}

        $segments = [];

        foreach (self::getVisibleAncestors($menuId) as $item) {
            $segments[] = $item->alias;
        }

        return self::$visibleSegmentsCache[$menuId]
			= $segments;
    }

	/**
	 * Get meny ItemId from path segments
	 */
	public static function getMenuItemByVisibleSegments(
		int $rootId,
		array $segments,
		?string $languageTag = null
	): ?object
	{
		$path = implode('/', $segments);

		return self::getRouteIndex(
			$rootId,
			$languageTag
		)[$path] ?? null;
	}

	/**
	 * 
	 */
	public static function getRouteIndex(
		int $rootId,
		?string $languageTag = null
	): array
	{
		$key = $rootId . ':' . ($languageTag ?? '*');

		if (isset(self::$routeIndex[$key])) {
			return self::$routeIndex[$key];
		}

		$index = [];

		foreach (self::getDescendants($rootId, true) as $item) {
			if (
				$languageTag
				&& !self::belongsToLanguage(
					$item->id,
					$languageTag
				)
			) {
				continue;
			}

			$path = implode(
				'/',
				self::getVisibleSegments(
					$item->id
				)
			);

			if ($path !== '') {
				$index[$path] = $item;
			}
		}

		return self::$routeIndex[$key] = $index;
	}

	/**
	 * 
	 */
	public static function findVirtualGlobalRoot(
		int $menuId
	): ?object
	{
		$item = self::getMenuItem($menuId);

		while ($item) {

			if (self::isVirtualGlobal($item)) {
				return $item;
			}

			if (!$item->parent_id) {
				break;
			}

			$item = self::getMenuItem(
				(int) $item->parent_id
			);
		}

		return null;
	}

	/**
	 * 
	 */
	public static function belongsToVirtualGlobal(
		int $menuId
	): bool
	{
		return (bool) self::findVirtualGlobalRoot(
			$menuId
		);
	}

	/**
	 * 
	 */
	public static function getVirtualGlobalRoots(): array
	{
		$db = Factory::getDbo();

		$query = $db->getQuery(true)
			->select('*')
			->from('#__menu')
			->where("link LIKE '%view=vdglobal%'");

		$db->setQuery($query);

		return (array) $db->loadObjectList();
	}

	/**
	 * 
	 */
	public static function getMenuItemByVisibleSegmentsPrefix(
		int $rootId,
		array $segments,
		?string $languageTag = null
	): array|null
	{
		for (
			$length = count($segments);
			$length > 0;
			$length--
		) {
			$candidate = array_slice(
				$segments,
				0,
				$length
			);

			$item = self::getMenuItemByVisibleSegments(
				$rootId,
				$candidate,
				$languageTag
			);

			if ($item) {
				return [
					'item' => $item,
					'remaining' => array_slice(
						$segments,
						$length
					)
				];
			}
		}

		return null;
	}

	/**
	 * Find the Virtual Language container for a menu item.
	 *
	 * @param int $menuId
	 *
	 * @return object|null
	 */
	public static function findVirtualLanguage(int $menuId): ?object
	{
		foreach (self::getPathToRoot($menuId) as $item) {
			if (self::isVirtualLanguage($item)) {
				return $item;
			}
		}

		return null;
	}

	/**
	 * Get the language represented by a Virtual Language node.
	 *
	 * @param int $menuId
	 *
	 * @return string|null
	 */
	public static function getVirtualLanguageTag(int $menuId): ?string
	{
		$language = self::findVirtualLanguage($menuId);

		if (!$language) {
			return null;
		}

		return $language->language ?: null;
	}

	/**
	 * Determine if a menu item belongs to the specified language tree.
	 *
	 * @param int $menuId
	 * @param string $languageTag
	 *
	 * @return bool
	 */
	public static function belongsToLanguage(
		int $menuId,
		string $languageTag
	): bool
	{
		$itemLanguage = self::getVirtualLanguageTag($menuId);

		if (!$itemLanguage) {
			return true;
		}

		return $itemLanguage === $languageTag;
	}

	/**
	 * Determine if a menu item is a Virtual Language container.
	 *
	 * @param object $item
	 *
	 * @return bool
	 */
	public static function isVirtualLanguage(object $item): bool
	{
		return self::isMenuItemType(
			$item,
			'vdlanguage'
		);
	}

	/**
	 * 
	 */
	protected static function isMenuItemType(
		object $item,
		string $view
	): bool
	{
		parse_str(
			parse_url($item->link, PHP_URL_QUERY),
			$query
		);

		return ($query['view'] ?? '') === $view 
			&& $item->type === 'component' 
			&& ($query['option'] ?? '') === 'com_virtualdomains';
	}

	/**
	 * Determine if a menu item is a Virtual Domains infrastructure node.
	 *
	 * @param object $item
	 *
	 * @return bool
	 */
	public static function isInfrastructureNode(object $item): bool
	{
		return
			self::isVirtualDomainRoot($item)
			|| self::isVirtualLanguage($item)
			|| self::isVirtualMenuContainer($item)
			|| self::isVirtualGlobal($item);
	}

	/**
	 * Get the homepage menu item for the specified language.
	 *
	 * For multilingual sites, attempts to locate a language-specific
	 * homepage underneath the configured Virtual Domain homepage.
	 *
	 * For single-language sites, or if no language-specific homepage
	 * exists, the configured domain homepage is returned.
	 *
	 * @param int $homeMenuId
	 * @param string $languageTag
	 *
	 * @return object|null
	 */
	public static function getLanguageHomeMenuItem(
		int $homeMenuId,
		string $languageTag
	): ?object
	{
		$home = self::getMenuItem($homeMenuId);

		if (!$home) {
			return null;
		}

		// Exact language match
		if ($home->language === $languageTag) {
			return $home;
		}

		// Search Joomla language defaults
		$menu = Factory::getApplication()->getMenu();

		$languageHome = $menu->getDefault($languageTag);

		if (
			$languageHome
			&& self::belongsToVirtualDomainRoot(
				$languageHome->id,
				self::findVirtualDomainRoot($homeMenuId)?->id ?? 0
			)
		) {
			return $languageHome;
		}

		return $home;
	}

	/**
	 * Find a menu item by alias.
	 *
	 * @param string $alias
	 *
	 * @return object|null
	 */
	public static function getMenuItemByAlias(
		string $alias
	): ?object
	{
		static $cache = [];

		if (isset($cache[$alias])) {
			return $cache[$alias];
		}

		$db = Factory::getDbo();

		$query = $db->getQuery(true)
			->select('*')
			->from('#__menu')
			->where('alias = ' . $db->quote($alias));

		$db->setQuery($query);

		return $cache[$alias] = $db->loadObject();
	}
}
