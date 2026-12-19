<?php

defined('_JEXEC') or die;

use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Event\DispatcherInterface;
use Joomla\Plugin\Virtualdomains\Example\Extension\Example;

return new class implements ServiceProviderInterface
{
    /**
     * Register the example Virtual Domains plugin.
     *
     * @param Container $container Joomla dependency container.
     * @return void
     */
    public function register(Container $container): void
    {
        /**
         * Construct the example with Joomla-version-compatible arguments.
         *
         * @param Container $container Joomla dependency container.
         * @return Example Plugin instance.
         */
        $container->set(PluginInterface::class, static function (Container $container) {
            $config = (array) PluginHelper::getPlugin('virtualdomains', 'example');
            if (version_compare(JVERSION, '5.0', '<')) {
                $dispatcher = $container->get(DispatcherInterface::class);
                return new Example($dispatcher, $config);
            }
            return new Example($config);
        });
    }
};
