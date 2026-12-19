<?php

defined('_JEXEC') or die;

use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Event\DispatcherInterface;
use Joomla\Plugin\Virtualdomains\Metadata\Extension\Metadata;

return new class implements ServiceProviderInterface
{
    /**
     * Register the Joomla-version-compatible metadata plugin.
     *
     * @param Container $container Joomla dependency container.
     * @return void
     */
    public function register(Container $container): void
    {
        /**
         * @param Container $container Joomla dependency container.
         * @return Metadata Plugin instance.
         */
        $container->set(PluginInterface::class, static function (Container $container) {
            $config = (array) PluginHelper::getPlugin('virtualdomains', 'metadata');
            if (version_compare(JVERSION, '5.0', '<')) {
                $dispatcher = $container->get(DispatcherInterface::class);
                return new Metadata($dispatcher, $config);
            }
            return new Metadata($config);
        });
    }
};
