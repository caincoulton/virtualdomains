<?php

defined('_JEXEC') or die;

use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Plugin\System\VirtualDomains\Extension\VirtualDomains;
use VirtualDomains\Service\VirtualDomainsService;

return new class implements ServiceProviderInterface
{
    public function register(Container $container): void
    {
        /*
         * Register plugin
         */
        $container->set(
            PluginInterface::class,
            function (Container $container) {
                $plugin = new VirtualDomains(
                    (array) PluginHelper::getPlugin(
                        'system',
                        'virtualdomains'
                    )
                );

                $plugin->setVirtualDomainsService(
                    VirtualDomainsService::getInstance()
                );

                return $plugin;
            }
        );
    }
};