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

        $uri->setPath('');

        $uri->setVar('Itemid', (int) $item->id);
        /** @var SiteApplication */
        $app = Factory::getApplication();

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
     * Build URL's without VD Root alias
     *
     * @param SiteRouter $router
     * @param Uri $uri
     * @return void
     */
    public function build(&$router, &$uri): void
    {
        $domain = Runtime::getDomain();

        if (!$domain) {
            return;
        }

        $root = VirtualDomainsHelper::getMenuItem(
            (int) $domain->vdroot_menuid
        );

        if (!$root) {
            return;
        }

        $path = trim($uri->getPath(), '/');

        $segments = explode('/', $path);

        if (
            count($segments) >= 3
            && $segments[0] === 'index.php'
        ) {
            $infrastructureAliases = [];

            $domain = Runtime::getDomain();

            if ($domain) {
                $root = VirtualDomainsHelper::getMenuItem(
                    (int) $domain->vdroot_menuid
                );

                if ($root) {
                    $infrastructureAliases[] = $root->alias;
                }
            }

            foreach (
                VirtualDomainsHelper::getVirtualGlobalRoots()
                as $globalRoot
            ) {
                $infrastructureAliases[] = $globalRoot->alias;
            }

            if (
                in_array(
                    $segments[1],
                    $infrastructureAliases,
                    true
                )
            ) {
                unset($segments[1]);

                $uri->setPath(
                    implode(
                        '/',
                        array_values($segments)
                    )
                );
            }
        }
    }
}