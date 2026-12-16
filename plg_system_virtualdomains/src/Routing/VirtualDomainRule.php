<?php

namespace Joomla\Plugin\System\VirtualDomains\Routing;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Router\SiteRouter;
use Joomla\CMS\Uri\Uri;
use VirtualDomains\Internal\Menu\MenuClassifier;
use VirtualDomains\Internal\Menu\MenuRepository;
use VirtualDomains\Internal\Routing\RouteService;
use VirtualDomains\Service\VirtualDomainsService;

class VirtualDomainRule
{
    /**
     * Parse Virtual Domains route to add VD root alias for internal processing
     *
     * @param SiteRouter $router
     * @param Uri $uri
     * @return void
     */
    public function parse(&$router, &$uri): void
    {
        $vd = VirtualDomainsService::getInstance();
        $domain = $vd->getCurrentDomainOrFail();

        $path = trim($uri->getPath(), '/');

        if ($path === '') {
            return;
        }

        $path = preg_replace('#\.html$#', '', $path);

        $segments = explode('/', $path);

        $currentRoot = $vd->getCurrentLanguageRoot();

        if (!$currentRoot) {
            return;
        }

        $result = RouteService::getMenuItemByVisibleSegmentsPrefix(
            (int) $currentRoot->vdroot_menuid,
            $segments
        );

        // If item isn't found in VD Root tree, search in VD Global descendants
        if (!$result) {

            foreach (
                MenuRepository::getVirtualGlobalRoots()
                as $globalRoot
            ) {
                $result = RouteService::getMenuItemByVisibleSegmentsPrefix(
                    (int) $globalRoot->id,
                    $segments,
                    Factory::getLanguage()->getTag()
                );

                if ($result) {
                    break;
                }
            }
        }

        if (!$result) {
            // A raw Joomla path (including infrastructure aliases) must not
            // duplicate the clean visible URL
            if (Factory::getApplication()->getMenu()->getItems('route', $path, true)) {
                throw new \RuntimeException('Page not found', 404);
            }

            return;
        }

        $item = $result['item'];
        $remaining = $result['remaining'];

        // Restore original path for Joomla to continue parsing
        // $uri->setPath('');
        $uri->setPath(
            $item->path .'/' . implode('/', $remaining)
        );

        $uri->setVar('Itemid', (int) $item->id);

        if (!empty($item->link))
        {
            parse_str(
                parse_url($item->link, PHP_URL_QUERY),
                $query
            );

            foreach ($query as $key => $value)
            {
                $uri->setVar($key, $value);
            }
        }
    }

    /**
     * Build URLs without Virtual Domains infrastructure nodes.
     *
     * @param SiteRouter $router
     * @param Uri $uri
     *
     * @return void
     */
    public function build(&$router, &$uri): void
    {
        $vd = VirtualDomainsService::getInstance();

        $segments = explode(
            '/',
            trim($uri->getPath(), '/')
        );

        $filtered = [];
        $menuPath = [];

        foreach ($segments as $segment) {

            // Entry point and language prefix are not part of Joomla menu paths
            $isMenuSegment = $segment !== 'index.php'
                && !isset(LanguageHelper::getLanguages('sef')[$segment]);

            if ($isMenuSegment) {
                $menuPath[] = $segment;

                // Match the full menu path so unrelated items sharing an alias are never stripped
                $item = MenuRepository::getMenuItemByPath(implode('/', $menuPath));

                if (
                    $item
                    && MenuClassifier::isInfrastructureNode($item)
                ) {
                    continue;
                }
            }

            $filtered[] = $segment;
        }

        $path = self::collapseHomePath(implode('/', $filtered), $vd);

        // Keep the trailing slash added by the language filter (e.g. "mi/"),
        // otherwise buildFormat() treats it as a page and appends ".html".
        if ($path !== '' && str_ends_with($uri->getPath(), '/')) {
            $path .= '/';
        }

        $uri->setPath($path);
    }

    /**
     * A configured language home is always a clean root URL ("" or "mi/"),
     * even when Joomla's home flag is not set on the menu item.
     */
    private static function collapseHomePath(string $path, VirtualDomainsService $vd): string
    {
        if ($path === '') {
            return $path;
        }

        $entry    = str_starts_with($path, 'index.php/') ? 'index.php/' : '';
        $prefixes = [$entry];

        foreach (LanguageHelper::getLanguages('sef') as $sef => $language) {
            $prefixes[] = $entry . $sef . '/';
        }

        foreach ($vd->getCurrentLanguageRoots() as $root) {
            $home = implode('/', RouteService::getVisibleSegments((int) ($root->home_menuid ?? 0)));

            if ($home === '') {
                continue;
            }

            foreach ($prefixes as $prefix) {
                if ($path === $prefix . $home) {
                    return $prefix;
                }
            }
        }

        return $path;
    }
}
