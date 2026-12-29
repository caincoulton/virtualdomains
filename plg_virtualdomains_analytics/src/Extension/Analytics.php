<?php

namespace Joomla\Plugin\Virtualdomains\Analytics\Extension;

defined('_JEXEC') or die;

use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\SubscriberInterface;
use VirtualDomains\Service\VirtualDomainsService;

final class Analytics extends CMSPlugin implements SubscriberInterface
{
    private string $gtm = '';

    public static function getSubscribedEvents(): array
    {
        return ['onBeforeCompileHead' => 'addTags', 'onAfterRender' => 'addNoscript'];
    }

    public static function isValidId(string $kind, string $value): bool
    {
        if ($value === '') {
            return in_array($kind, ['gtm', 'ga4'], true);
        }
        return match ($kind) {
            'gtm' => (bool) preg_match('/^GTM-[A-Z0-9]+$/D', $value),
            'ga4' => (bool) preg_match('/^G-[A-Z0-9]+$/D', $value),
            default => false,
        };
    }

    public function addTags(): void
    {
        $app = Factory::getApplication();
        $document = $app->getDocument();
        if (!$app->isClient('site') || !$document instanceof HtmlDocument) {
            return;
        }
        $service = VirtualDomainsService::getInstance();
        $settings = $service->getExtensionConfig($service->getCurrentDomainOrFail(), 'analytics', null, []);
        foreach (['gtm', 'ga4'] as $name) {
            $id = $settings[$name] ?? '';
            if (!is_string($id) || !self::isValidId($name, $id)) {
                throw new \UnexpectedValueException('Invalid Virtual Domain analytics ID: ' . $name);
            }
        }
        $this->gtm = $settings['gtm'] ?? '';
        if ($this->gtm !== '') {
            $id = json_encode($this->gtm, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
            $document->addCustomTag("<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':"
                . "new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],"
                . "j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;"
                . "j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);"
                . "})(window,document,'script','dataLayer'," . $id . ");</script>");
        }
        $ga4 = $settings['ga4'] ?? '';
        if ($ga4 !== '') {
            $id = json_encode($ga4, JSON_THROW_ON_ERROR);
            $document->addCustomTag('<script async src="https://www.googletagmanager.com/gtag/js?id=' . $ga4 . '"></script>');
            $document->addCustomTag("<script>window.dataLayer=window.dataLayer||[];"
                . "function gtag(){dataLayer.push(arguments);}gtag('js',new Date());gtag('config'," . $id . ");</script>");
        }
    }

    public function addNoscript(): void
    {
        $app = Factory::getApplication();
        if (!$app->isClient('site') || !$app->getDocument() instanceof HtmlDocument || $this->gtm === '') {
            return;
        }
        $snippet = '<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=' . $this->gtm
            . '" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>';
        $body = preg_replace_callback('~<body\b[^>]*>~i', static fn (array $match): string => $match[0] . $snippet, $app->getBody(), 1);
        if ($body === null) {
            throw new \RuntimeException('Unable to insert the GTM noscript element.');
        }
        $app->setBody($body);
    }
}
