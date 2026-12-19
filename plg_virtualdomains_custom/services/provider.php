<?php

defined('_JEXEC') or die;

use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Event\DispatcherInterface;
use Joomla\Plugin\Virtualdomains\Custom\Extension\Custom;

return new class implements ServiceProviderInterface
{
    /**
     * Register the custom configuration plugin.
     *
     * @param Container $container Joomla dependency container.
     * @return void
     */
    public function register(Container $container): void
    {
        /**
         * Construct the plugin with Joomla-version-compatible arguments.
         *
         * @param Container $container Joomla dependency container.
         * @return Custom Plugin instance.
         */
        $container->set(PluginInterface::class, static function (Container $container) {
            $config = (array) PluginHelper::getPlugin('virtualdomains', 'custom');
            if (version_compare(JVERSION, '5.0', '<')) {
                $dispatcher = $container->get(DispatcherInterface::class);
                return new Custom($dispatcher, $config);
            }
            return new Custom($config);
        });
    }
};
