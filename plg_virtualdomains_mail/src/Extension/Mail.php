<?php

namespace Joomla\Plugin\Virtualdomains\Mail\Extension;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Mail\MailHelper;
use Joomla\CMS\Mail\MailerFactoryInterface;
use Joomla\CMS\Mail\MailTemplate;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Session\Session;
use Joomla\Event\EventInterface;
use Joomla\Event\SubscriberInterface;
use Joomla\Plugin\Virtualdomains\Mail\Service\MailSettings;
use VirtualDomains\Service\VirtualDomainsService;

final class Mail extends CMSPlugin implements SubscriberInterface
{
    /**
     * @return array<string, string> Runtime event mapping.
     */
    public static function getSubscribedEvents(): array
    {
        return [
            'onVirtualDomainReady' => 'applyConfiguration',
            'onAjaxVirtualdomainsmail' => 'sendTestMail',
        ];
    }

    /**
     * Apply configured mail overrides before Joomla creates mailers.
     *
     * @return void
     */
    public function applyConfiguration(): void
    {
        $service = VirtualDomainsService::getInstance();
        $settings = $service->getExtensionConfig($service->getCurrentDomainOrFail(), 'mail', null, []);
        $config = Factory::getConfig();
        foreach (MailSettings::overrides($settings) as $name => $value) {
            $config->set($name, $value);
        }
    }

    /**
     * Send Joomla's test mail using the unsaved domain mail settings.
     *
     * @param EventInterface $event Ajax event.
     * @return void
     */
    public function sendTestMail(EventInterface $event): void
    {
        $app = Factory::getApplication();
        $app->getLanguage()->load('plg_virtualdomains_mail', JPATH_ADMINISTRATOR)
            || $app->getLanguage()->load('plg_virtualdomains_mail', JPATH_PLUGINS . '/virtualdomains/mail');
        if (!$app->isClient('administrator') || $app->getInput()->getMethod() !== 'POST'
            || !Session::checkToken('post') || !$app->getIdentity()->authorise('core.admin')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $settings = $app->getInput()->post->get('mail', [], 'array');
        if (!array_key_exists('mailer', $settings)) {
            throw new \UnexpectedValueException(Text::_('PLG_VIRTUALDOMAINS_MAIL_TEST_ERROR'));
        }
        $overrides = MailSettings::overrides($settings);
        foreach (['mailfrom', 'replyto'] as $name) {
            if (isset($overrides[$name]) && !MailHelper::isEmailAddress((string) $overrides[$name])) {
                throw new \UnexpectedValueException(Text::_('PLG_VIRTUALDOMAINS_MAIL_TEST_INVALID_EMAIL'));
            }
        }

        $config = Factory::getConfig();
        $original = [];
        foreach ($overrides as $name => $value) {
            $original[$name] = $config->get($name);
            $config->set($name, $value);
        }
        $mailParams = ComponentHelper::getParams('com_mails');
        $alternative = $mailParams->get('alternative_mailconfig', 0);
        $mailParams->set('alternative_mailconfig', 0);

        try {
            $user = $app->getIdentity();
            $app->getLanguage()->load('com_config', JPATH_ADMINISTRATOR);
            $mailer = Factory::getContainer()->get(MailerFactoryInterface::class)->createMailer();
            $template = new MailTemplate('com_config.test_mail', $user->getParam('language', $app->get('language')), $mailer);
            $template->addTemplateData([
                'sitename' => str_replace(['@', '|'], '', $app->get('sitename')),
                'method' => Text::_('COM_CONFIG_SENDMAIL_METHOD_' . strtoupper($mailer->Mailer)),
            ]);
            $template->addRecipient($user->email, $user->name);
            if ($template->send() !== true) {
                throw new \RuntimeException(Text::_('PLG_VIRTUALDOMAINS_MAIL_TEST_ERROR'));
            }
            $fallback = $mailer->Mailer !== $config->get('mailer');
            $result = [
                'message' => Text::sprintf(
                    $fallback ? 'PLG_VIRTUALDOMAINS_MAIL_TEST_FALLBACK' : 'PLG_VIRTUALDOMAINS_MAIL_TEST_SUCCESS',
                    $user->email,
                    Text::_('COM_CONFIG_SENDMAIL_METHOD_' . strtoupper($mailer->Mailer))
                ),
                'type' => $fallback ? 'warning' : 'success',
            ];
        } finally {
            $mailParams->set('alternative_mailconfig', $alternative);
            foreach ($original as $name => $value) {
                $config->set($name, $value);
            }
        }

        if (method_exists($event, 'addResult')) {
            $event->addResult($result);
        } else {
            $results = $event->getArgument('result', []);
            $results[] = $result;
            $event->setArgument('result', $results);
        }
    }
}
