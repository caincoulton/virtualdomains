<?php

namespace VirtualDomains\Internal\Routing;

use VirtualDomains\Internal\Menu\MenuClassifier;
use VirtualDomains\Internal\Menu\MenuRepository;
use VirtualDomains\Internal\Menu\MenuTreeService;

defined('_JEXEC') or die;

final class RouteService
{
    protected static array $routeIndex = [];
    protected static array $visibleSegmentsCache = [];
    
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
	 * Get visible ancestors excluding VD Roots and Containers.
	 */
	public static function getVisibleAncestors(int $menuId): array
	{
		return array_values(
			array_filter(
				MenuTreeService::getPathToRoot($menuId),
				function ($item) {

					// Joomla menu root
					if ((int) $item->id === 1) {
						return false;
					}

					if (MenuClassifier::isInfrastructureNode($item)) {
						return false;
					}

					return true;
				}
			)
		);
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

		foreach (MenuRepository::getDescendants($rootId, true) as $item) {
			if (
				$languageTag
				&& !MenuTreeService::belongsToLanguage(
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
}