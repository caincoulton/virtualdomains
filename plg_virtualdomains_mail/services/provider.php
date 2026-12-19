<?php

defined('_JEXEC') or die;

use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Event\DispatcherInterface;
use Joomla\Plugin\Virtualdomains\Mail\Extension\Mail;

return new class implements ServiceProviderInterface
{
    /**
     * Register the Joomla-version-compatible mail plugin.
     *
     * @param Container $container Joomla dependency container.
     * @return void
     */
    public function register(Container $container): void
    {
        /**
         * @param Container $container Joomla dependency container.
         * @return Mail Plugin instance.
         */
        $container->set(PluginInterface::class, static function (Container $container) {
            $config = (array) PluginHelper::getPlugin('virtualdomains', 'mail');
            if (version_compare(JVERSION, '5.0', '<')) {
                $dispatcher = $container->get(DispatcherInterface::class);
                return new Mail($dispatcher, $config);
            }
            return new Mail($config);
        });
    }
};
