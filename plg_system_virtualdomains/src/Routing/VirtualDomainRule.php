<?php

namespace Joomla\Plugin\System\VirtualDomains\Routing;

use Janguo\Component\VirtualDomains\Administrator\Helper\VirtualDomainsHelper;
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

        $item = VirtualDomainsHelper::getMenuItemByVisibleSegments(
            (int) $domain->vdroot_menuid,
            $segments
        );

        if (!$item) {
            return;
        }

        $uri->setPath('');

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

        $prefix = 'index.php/' . $root->alias . '/';

        if (str_starts_with($path, $prefix)) {
            $path = substr(
                $path,
                strlen($prefix)
            );

            $uri->setPath(
                'index.php/' . $path
            );
        }
    }
}