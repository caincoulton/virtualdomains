<?php

namespace VirtualDomains\Internal\Menu;

defined('_JEXEC') or die;

final class MenuTreeService
{
    /**
	 * Get menu ancestry from root to item.
	 */
	public static function getPathToRoot(int $menuId): array
	{
		$path = [];

		$item = MenuRepository::getMenuItem($menuId);

		while ($item) {

			$path[] = $item;

			if (!$item->parent_id) {
				break;
			}

			$item = MenuRepository::getMenuItem(
				(int) $item->parent_id
			);
		}

		return array_reverse($path);
	}

    /**
     * Find the VD root for a menu item.
     */
    public static function findVirtualDomainRoot(int $menuId): ?object
    {
        $item = MenuRepository::getMenuItem($menuId);

        if (!$item) {
            return null;
        }

        while ($item) {

            if (MenuClassifier::isVirtualDomainRoot($item)) {
                return $item;
            }

            if (!$item->parent_id) {
                break;
            }

            $item = MenuRepository::getMenuItem((int) $item->parent_id);
        }

        return null;
    }

    /**
	 * 
	 */
	public static function findVirtualGlobalRoot(
		int $menuId
	): ?object
	{
		$item = MenuRepository::getMenuItem($menuId);

		while ($item) {

			if (MenuClassifier::isVirtualGlobal($item)) {
				return $item;
			}

			if (!$item->parent_id) {
				break;
			}

			$item = MenuRepository::getMenuItem(
				(int) $item->parent_id
			);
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
			if (MenuClassifier::isVirtualLanguage($item)) {
				return $item;
			}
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
}