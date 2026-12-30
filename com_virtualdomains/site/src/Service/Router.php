<?php

namespace Janguo\Component\VirtualDomains\Site\Service;

defined('_JEXEC') or die;

use Joomla\CMS\Component\Router\RouterBase;

final class Router extends RouterBase
{
    public function build(&$query): array
    {
        // Infrastructure menu paths are handled by the Virtual Domains system plugin.
        return [];
    }

    public function parse(&$segments): array
    {
        return [];
    }
}
