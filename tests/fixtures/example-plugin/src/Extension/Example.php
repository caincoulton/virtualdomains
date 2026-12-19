<?php

namespace Joomla\Plugin\Virtualdomains\Example\Extension;

defined('_JEXEC') or die;

use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Factory;
use Joomla\Event\SubscriberInterface;
use VirtualDomains\Service\VirtualDomainsService;

final class Example extends CMSPlugin implements SubscriberInterface
{
    /**
     * Declare the runtime event used by the example.
     *
     * @return array<string, string> Event-to-method mapping.
     */
    public static function getSubscribedEvents(): array
    {
        return ['onBeforeCompileHead' => 'onBeforeCompileHead'];
    }

    /**
     * Expose the resolved domain and configuration to the test.
     *
     * @return void
     */
    public function onBeforeCompileHead(): void
    {
        $service = VirtualDomainsService::getInstance();
        $domain = $service->getCurrentDomain();
        if ($domain !== null) {
            Factory::getApplication()->setHeader('X-VD-Test-Domain', $domain->domain);
            Factory::getApplication()->setHeader('X-VD-Test-Config', $service->getExtensionConfig($domain, 'example', 'title', 'not-configured'));
        }
    }
}
