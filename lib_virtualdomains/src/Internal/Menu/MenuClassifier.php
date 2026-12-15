<?php

namespace VirtualDomains\Internal\Menu;

defined('_JEXEC') or die;

final class MenuClassifier
{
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
}