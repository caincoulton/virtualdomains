<?php

namespace Joomla\Plugin\Virtualdomains\Opengraph\Extension;

defined('_JEXEC') or die;

use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Uri\Uri;
use Joomla\Event\SubscriberInterface;
use VirtualDomains\Helper\MediaUrl;
use VirtualDomains\Service\VirtualDomainsService;

final class Opengraph extends CMSPlugin implements SubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return ['onBeforeCompileHead' => 'addMetadata'];
    }

    public function addMetadata(): void
    {
        $app = Factory::getApplication();
        $document = $app->getDocument();
        if (!$app->isClient('site') || !$document instanceof HtmlDocument) {
            return;
        }

        $service = VirtualDomainsService::getInstance();
        $domain = $service->getCurrentDomainOrFail();
        $item = $app->getMenu()->getActive();
        $title = $item->title ?? $document->getTitle();
        $description = $item ? $item->getParams()->get('menu-meta_description', '') : '';
        $image = '';
        $type = 'website';

        // Match the source plugin: article metadata takes priority for articles under category menus.
        if ($item && ($item->query['option'] ?? '') === 'com_content'
            && ($item->query['view'] ?? '') === 'category'
            && $app->input->getCmd('option') === 'com_content'
            && $app->input->getCmd('view') === 'article'
            && $app->input->getInt('id') > 0) {
            $model = $app->bootComponent('com_content')->getMVCFactory()->createModel('Article', 'Site');
            $article = $model->getItem($app->input->getInt('id'));
            if ($article && $article->params->get('access-view')) {
                $type = 'article';
                $title = $article->metadata->get('metatitle') ?: $article->title;
                $description = $article->metadesc ?: $this->description($article->introtext);
                $images = json_decode($article->images ?: '{}', true, 512, JSON_THROW_ON_ERROR);
                $image = MediaUrl::absolute(($images['image_fulltext'] ?? '') ?: ($images['image_intro'] ?? ''));
            }
        }

        if (!$description) {
            $description = $document->getDescription() ?: Factory::getConfig()->get('MetaDesc', '');
        }
        if (!$image) {
            $image = MediaUrl::absolute($service->getExtensionConfig($domain, 'opengraph', 'image', ''));
        }
        $url = Uri::current();
        foreach (['title' => $title, 'description' => $description, 'image' => $image, 'url' => $url, 'type' => $type] as $key => $value) {
            if ($value !== '') {
                $document->setMetaData('og:' . $key, $value, 'property');
            }
        }
        foreach (['title' => $title, 'description' => $description, 'image' => $image] as $key => $value) {
            if ($value !== '') {
                $document->setMetaData('twitter:' . $key, $value);
            }
        }
        $document->setMetaData('twitter:card', 'summary_large_image');
        $document->addHeadLink(htmlspecialchars($url, ENT_QUOTES, 'UTF-8'), 'canonical');
    }

    private function description(string $text): string
    {
        $text = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8')));
        return mb_strlen($text) > 160 ? mb_substr($text, 0, 157) . '...' : $text;
    }
}
