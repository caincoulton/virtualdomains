<?php

namespace Joomla\Plugin\Virtualdomains\Example\Extension;

defined('_JEXEC') or die;

use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Factory;
use Joomla\CMS\Mail\MailerFactoryInterface;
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
            $mailer = Factory::getContainer()->get(MailerFactoryInterface::class)->createMailer();
            $app = Factory::getApplication();
            $app->setHeader('X-VD-Test-Mailer', $mailer->Mailer);
            $app->setHeader('X-VD-Test-From', $mailer->From);
            $app->setHeader('X-VD-Test-From-Name', $mailer->FromName);
            $app->setHeader('X-VD-Test-Smtp-Host', $mailer->Host);
            $app->setHeader('X-VD-Test-Smtp-Port', (string) $mailer->Port);
            $app->setHeader('X-VD-Test-Smtp-Auth', $mailer->SMTPAuth ? 'yes' : 'no');
            $app->setHeader('X-VD-Test-Smtp-User', $mailer->Username);
            $app->setHeader('X-VD-Test-Smtp-Password', $mailer->Password === 'fixture-password' ? 'matched' : 'not-matched');
            $app->setHeader('X-VD-Test-Smtp-Security', $mailer->SMTPSecure);
            $config = Factory::getConfig();
            $staleTransport = $config->get('smtphost') === 'stale.example.test'
                || $config->get('sendmail') === '/stale/sendmail';
            $app->setHeader('X-VD-Test-Stale-Transport', $staleTransport ? 'yes' : 'no');
            $app->setHeader('X-VD-Test-Meta-Description', (string) $app->get('MetaDesc'));
            $app->setHeader('X-VD-Test-Robots', (string) $app->get('robots'));
            $app->setHeader('X-VD-Test-Meta-Rights', (string) $app->get('MetaRights', ''));
            $app->setHeader('X-VD-Test-Meta-Author', $app->get('MetaAuthor', 0) ? '1' : '0');
            $app->setHeader('X-VD-Test-Meta-Version', $app->get('MetaVersion', 0) ? '1' : '0');
        }
    }
}
