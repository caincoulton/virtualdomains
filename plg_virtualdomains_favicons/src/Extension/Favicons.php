<?php

namespace Joomla\Plugin\Virtualdomains\Favicons\Extension;

defined('_JEXEC') or die;

use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\SubscriberInterface;
use VirtualDomains\Helper\MediaUrl;
use VirtualDomains\Service\VirtualDomainsService;

final class Favicons extends CMSPlugin implements SubscriberInterface
{
    private array $iconUrls = [];

    public static function getSubscribedEvents(): array
    {
        return ['onBeforeCompileHead' => 'addIcons', 'onAfterRender' => 'removeDefaultIcons'];
    }

    public function addIcons(): void
    {
        $app = Factory::getApplication();
        $document = $app->getDocument();
        if (!$app->isClient('site') || !$document instanceof HtmlDocument) {
            return;
        }

        $service = VirtualDomainsService::getInstance();
        $settings = $service->getExtensionConfig($service->getCurrentDomainOrFail(), 'favicons', null, []);
        $icons = [
            'ico' => ['icon', ['type' => 'image/vnd.microsoft.icon']],
            'png' => ['icon', ['type' => 'image/png', 'sizes' => '48x48']],
            'svg' => ['icon', ['type' => 'image/svg+xml']],
            'apple' => ['apple-touch-icon', ['sizes' => '180x180']],
        ];
        foreach ($icons as $key => [$relation, $attributes]) {
            $url = MediaUrl::absolute($settings[$key] ?? '');
            if ($url !== '') {
                $this->iconUrls[] = $url;
                $document->addHeadLink(htmlspecialchars($url, ENT_QUOTES, 'UTF-8'), $relation, 'rel', $attributes);
            }
        }
    }

    public function removeDefaultIcons(): void
    {
        $app = Factory::getApplication();
        if (!$app->isClient('site') || !$app->getDocument() instanceof HtmlDocument || !$this->iconUrls) {
            return;
        }

        // Joomla may add a template favicon after onBeforeCompileHead.
        $body = preg_replace_callback('~<link\b[^>]*>~i', function (array $match): string {
            $tag = $match[0];
            if (!preg_match('~\brel\s*=\s*(["\'])(.*?)\1~i', $tag, $rel)
                || !array_intersect(preg_split('/\s+/', strtolower(trim($rel[2]))), ['icon', 'apple-touch-icon', 'mask-icon'])) {
                return $tag;
            }
            if (preg_match('~\bhref\s*=\s*(["\'])(.*?)\1~i', $tag, $href)
                && in_array(html_entity_decode($href[2], ENT_QUOTES, 'UTF-8'), $this->iconUrls, true)) {
                return $tag;
            }
            return '';
        }, $app->getBody());
        if ($body === null) {
            throw new \RuntimeException('Unable to replace default favicons.');
        }
        $app->setBody($body);
    }
}
