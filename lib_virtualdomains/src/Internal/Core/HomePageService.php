<?php

namespace VirtualDomains\Internal\Core;

use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Factory;
use VirtualDomains\Internal\Menu\MenuRepository;
use VirtualDomains\Internal\Menu\MenuTreeService;

defined('_JEXEC') or die;

final class HomePageService
{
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
		$home = MenuRepository::getMenuItem($homeMenuId);

		if (!$home) {
			return null;
		}

		// Exact language match
		if (in_array($home->language, [$languageTag, '*', '', null], true)) {
			return $home;
		}

		// Search Joomla language defaults
        /** @var SiteApplication $app */
        $app = Factory::getApplication();
		$menu = $app->getMenu();

		$languageHome = $menu->getDefault($languageTag);

		if (
			$languageHome
			&& MenuTreeService::belongsToVirtualDomainRoot(
				$languageHome->id,
				MenuTreeService::findVirtualDomainRoot($homeMenuId)?->id ?? 0
			)
		) {
			return $languageHome;
		}

		return $home;
	}
}