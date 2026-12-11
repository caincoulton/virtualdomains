<?php

namespace Janguo\Component\VirtualDomains\Administrator\Helper;

defined('_JEXEC') or die;

use Joomla\CMS\Access\Access;
use Joomla\CMS\Factory;
use Joomla\CMS\Object\CMSObject;

/**
 * @version		$Id$
 * @package		Virtualdomain
 * @subpackage 	Helpers
 * @copyright	Copyright (C) 2010, . All rights reserved.
 * @author     	Michael Liebler {@link http://www.janguo.de}
 * @copyright	Copyright (C) 2008 - 2013 Open Source Matters. All rights reserved.
 * @license		GNU/GPL, see LICENSE.php
 * Virtualdomains is free software. This version may have been modified pursuant to the
 * GNU General Public License, and as distributed it includes or is derivative
 * of works licensed under the GNU General Public License or other free or open
 * source software licenses. See COPYRIGHT.php for copyright notices and
 * details.
 */
abstract class VirtualDomainsHelper
{
	protected static array $cache = [];
	protected static array $routeIndex = [];
	protected static array $visibleSegmentsCache = [];

    /**
     * Gets a list of the actions that can be performed.
     *
     * @param   integer  The category ID.
     *
     * @return  CMSObject
     * @since   1.6
	 * 
	 * @deprecated 6.0.0 ????
     */
    public static function getActions($categoryId = 0)
    {
    	$user	= Factory::getUser();
    	$result	= new CMSObject;
    
    	if (empty($categoryId))
    	{
    		$assetName = 'com_virtualdomains';
    		$level = 'component';
    	}
    	else
    	{
    		$assetName = 'com_virtualdomains.category.'.(int) $categoryId;
    		$level = 'category';
    	}
    
		$actions = Access::getActionsFromFile(
			JPATH_ADMINISTRATOR . '/components/com_virtualdomains/access.xml',
			"/access/section[@name='$level']/"
		);
    
    	foreach ($actions as $action)
    	{
    		$result->set($action->name,	$user->authorise($action->name, $assetName));
    	}
    
    	return $result;
    }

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
        return (
            $item->type === 'component'
            && str_contains((string) $item->link, 'view=vdroot')
        );
    }

    /**
     * Determine whether item is a VD Container.
     */
    public static function isVirtualMenuContainer(object $item): bool
    {
        return (
            $item->type === 'component'
            && str_contains((string) $item->link, 'view=vdcontainer')
        );
    }

	/**
	 * 
	 */
	public static function isVirtualGlobal(object $item): bool
	{
		return (
			$item->type === 'component'
			&& str_contains((string) $item->link, 'view=vdglobal')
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

					if (self::isVirtualDomainRoot($item)) {
						return false;
					}

					if (self::isVirtualMenuContainer($item)) {
						return false;
					}

					if (self::isVirtualGlobal($item)) {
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
	public static function getVisibleRoute(int $menuId): string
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
	public static function getVisibleSegments(int $menuId): array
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
		array $segments
	): ?object
	{
		$path = implode('/', $segments);

		return self::getRouteIndex($rootId)[$path]
			?? null;
	}

	/**
	 * 
	 */
	public static function getRouteIndex(
		int $rootId
	): array
	{
		if (isset(self::$routeIndex[$rootId])) {
			return self::$routeIndex[$rootId];
		}

		$index = [];

		foreach (self::getDescendants($rootId, true) as $item) {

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

		return self::$routeIndex[$rootId] = $index;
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
		array $segments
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
				$candidate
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
}
