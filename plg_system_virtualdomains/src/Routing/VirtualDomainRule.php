<?php

namespace Joomla\Plugin\System\VirtualDomains\Routing;

use Joomla\CMS\Factory;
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
        $segments = explode(
            '/',
            trim($uri->getPath(), '/')
        );

        $filtered = [];

        foreach ($segments as $segment) {

            $item = MenuRepository::getMenuItemByAlias(
                $segment
            );

            if (
                $item
                && MenuClassifier::isInfrastructureNode($item)
            ) {
                continue;
            }

            $filtered[] = $segment;
        }

        $path = implode('/', $filtered);

        // Keep the trailing slash added by the language filter (e.g. "mi/"),
        // otherwise buildFormat() treats it as a page and appends ".html".
        if ($path !== '' && str_ends_with($uri->getPath(), '/')) {
            $path .= '/';
        }

        $uri->setPath($path);
    }
}