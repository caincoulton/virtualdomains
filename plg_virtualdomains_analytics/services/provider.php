<?php

defined('_JEXEC') or die;

use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Event\DispatcherInterface;
use Joomla\Plugin\Virtualdomains\Analytics\Extension\Analytics;

return new class implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->set(PluginInterface::class, static function (Container $container) {
            $config = (array) PluginHelper::getPlugin('virtualdomains', 'analytics');
            return version_compare(JVERSION, '5.0', '<')
                ? new Analytics($container->get(DispatcherInterface::class), $config)
                : new Analytics($config);
        });
    }
};
