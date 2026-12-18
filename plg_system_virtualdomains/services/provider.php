<?php

defined('_JEXEC') or die;

use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Event\DispatcherInterface;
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
                $config = (array) PluginHelper::getPlugin('system', 'virtualdomains');
                if (version_compare(JVERSION, '5.0', '<')) {
                    $dispatcher = $container->get(DispatcherInterface::class);
                    $plugin = new VirtualDomains($dispatcher, $config);
                } else {
                    $plugin = new VirtualDomains($config);
                }

                $plugin->setVirtualDomainsService(
                    VirtualDomainsService::getInstance()
                );

                return $plugin;
            }
        );
    }
};