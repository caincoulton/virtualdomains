<?php

namespace Joomla\Plugin\System\VirtualDomains\Routing;

use Janguo\Component\VirtualDomains\Administrator\Helper\VirtualDomainsHelper;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Router\SiteRouter;
use Joomla\CMS\Uri\Uri;
use Joomla\Plugin\System\VirtualDomains\Service\Runtime;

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
        $domain = Runtime::getDomain();

        if (!$domain) {
            return;
        }

        $path = trim($uri->getPath(), '/');

        if ($path === '') {
            return;
        }

        $path = preg_replace('#\.html$#', '', $path);

        $segments = explode('/', $path);

        $result = VirtualDomainsHelper::getMenuItemByVisibleSegmentsPrefix(
            (int) $domain->vdroot_menuid,
            $segments,
            Factory::getLanguage()->getTag()
        );

        // If item isn't found in VD Root tree, search in VD Global descendants
        if (!$result) {

            foreach (
                VirtualDomainsHelper::getVirtualGlobalRoots()
                as $globalRoot
            ) {
                $result = VirtualDomainsHelper::getMenuItemByVisibleSegmentsPrefix(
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

            $item = VirtualDomainsHelper::getMenuItemByAlias(
                $segment
            );

            if (
                $item
                && VirtualDomainsHelper::isInfrastructureNode($item)
            ) {
                continue;
            }

            $filtered[] = $segment;
        }

        $uri->setPath(
            implode('/', $filtered)
        );
    }
}