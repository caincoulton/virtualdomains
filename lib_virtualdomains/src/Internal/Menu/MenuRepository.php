<?php

namespace VirtualDomains\Internal\Menu;

use Joomla\CMS\Factory;

defined('_JEXEC') or die;

final class MenuRepository
{
    protected static array $cache = [];

    protected static array $menuCache = [];
    protected static array $pathCache = [];
    protected static array $aliasCache = [];

    /**
     * Get menu item by id.
     */
    public static function getMenuItem(int $id): ?object
    {
        if (isset(self::$menuCache[$id])) {
            return self::$menuCache[$id];
        }

        $db = Factory::getDbo();

        $query = $db->getQuery(true)
            ->select('*')
            ->from($db->quoteName('#__menu'))
            ->where($db->quoteName('id') . ' = ' . (int) $id);

        $db->setQuery($query);

        self::$menuCache[$id] = $db->loadObject();
    
        return self::$menuCache[$id];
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
		if (isset(self::$aliasCache[$alias])) {
			return self::$aliasCache[$alias];
		}

		$db = Factory::getDbo();

		$query = $db->getQuery(true)
			->select('*')
			->from('#__menu')
			->where('alias = ' . $db->quote($alias));

		$db->setQuery($query);

		return self::$aliasCache[$alias] = $db->loadObject();
	}

    /**
     * Get a site menu item by its full menu path (unique per item).
     */
    public static function getMenuItemByPath(string $path): ?object
    {
        if (array_key_exists($path, self::$pathCache)) {
            return self::$pathCache[$path];
        }

        $db = Factory::getDbo();

        $query = $db->getQuery(true)
            ->select('*')
            ->from('#__menu')
            ->where('client_id = 0')
            ->where('path = ' . $db->quote($path));

        $db->setQuery($query);

        return self::$pathCache[$path] = $db->loadObject();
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
}