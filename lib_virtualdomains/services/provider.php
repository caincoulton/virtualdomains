<?php

defined('_JEXEC') or die;

use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

use VirtualDomains\Service\VirtualDomainsService;

return new class implements ServiceProviderInterface
{
    public function register(Container $container): void
    {
        $container->share(
            VirtualDomainsService::class,
            fn(Container $container)
                => new VirtualDomainsService()
        );
    }
};