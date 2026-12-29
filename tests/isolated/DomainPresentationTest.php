<?php

declare(strict_types=1);

namespace VirtualDomains\Tests\Isolated;

use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Document\FactoryInterface as DocumentFactoryInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageFactoryInterface;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Session\Session;
use Joomla\Database\DatabaseInterface;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use VirtualDomains\Tests\Fixture;

final class DomainPresentationTest extends TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testDomainIconsSocialMetadataAndTracking(): void
    {
        define('_JEXEC', 1);
        define('JPATH_BASE', dirname(__DIR__) . '/.runtime/site/administrator');
        $_SERVER['HTTP_HOST'] = 'vd-regression.ddev.site';
        require JPATH_BASE . '/includes/defines.php';
        $handler = set_error_handler(static fn (): bool => false);
        restore_error_handler();
        require JPATH_BASE . '/includes/framework.php';
        if ($handler !== null) {
            set_error_handler($handler);
        }
        $container = Factory::getContainer();
        $container->alias('session.web', 'session.web.administrator')
            ->alias('session', 'session.web.administrator')
            ->alias(Session::class, 'session.web.administrator')
            ->alias(\Joomla\Session\Session::class, 'session.web.administrator')
            ->alias(\Joomla\Session\SessionInterface::class, 'session.web.administrator');
        Factory::$application = $container->get(AdministratorApplication::class);
        Factory::$application->createExtensionNamespaceMap();
        Factory::$application->loadDocument($container->get(DocumentFactoryInterface::class)->createDocument('html'));
        Factory::$language = $container->get(LanguageFactoryInterface::class)->createLanguage('en-GB');
        Factory::getApplication()->loadLanguage(Factory::$language);
        define('JPATH_COMPONENT', JPATH_BASE . '/components/com_virtualdomains');
        define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_COMPONENT);

        $db = $container->get(DatabaseInterface::class);
        $plugins = $db->setQuery(
            "SELECT extension_id, enabled FROM #__extensions WHERE type = 'plugin' AND folder = 'virtualdomains'"
            . " AND element IN ('favicons', 'opengraph', 'analytics')"
        )->loadObjectList();
        self::assertCount(3, $plugins);
        $host = Fixture::host('alpha');
        $params = $db->setQuery('SELECT params FROM #__virtualdomains WHERE domain = ' . $db->quote($host))->loadResult();
        $images = $db->setQuery('SELECT images FROM #__content WHERE id = 211')->loadResult();
        self::assertIsString($params);
        self::assertIsString($images);
        try {
            foreach ($plugins as $plugin) {
                $db->setQuery('UPDATE #__extensions SET enabled = 1 WHERE extension_id = ' . (int) $plugin->extension_id)->execute();
            }
            Factory::getCache('com_plugins')->clean();
            (new \ReflectionProperty(PluginHelper::class, 'plugins'))->setValue(null, null);
            Factory::getApplication()->createExtensionNamespaceMap();

            $model = Factory::getApplication()->bootComponent('com_virtualdomains')->getMVCFactory()
                ->createModel('Virtualdomain', 'Administrator', ['ignore_request' => true]);
            $form = $model->getForm();
            self::assertNotFalse($form);
            foreach (['favicons' => 'svg', 'opengraph' => 'image', 'analytics' => 'gtm'] as $element => $field) {
                self::assertNotNull($form->getField($field, 'params.plugins.' . $element));
            }
            $form->setValue('gtm', 'params.plugins.analytics', 'GTM-TEST123');
            $form->setValue('ga4', 'params.plugins.analytics', 'G-TEST123');
            self::assertTrue($form->validate(['params' => ['plugins' => ['analytics' => ['gtm' => 'GTM-TEST123', 'ga4' => 'G-TEST123']]]], 'params.plugins.analytics'));
            self::assertFalse($form->validate(['params' => ['plugins' => ['analytics' => ['gtm' => 'GTM-<script>', 'ga4' => 'G-TEST123']]]], 'params.plugins.analytics'));

            $settings = json_decode($params, true, 512, JSON_THROW_ON_ERROR);
            $settings['plugins']['favicons'] = [
                'svg' => 'images/alpha.svg#joomlaImage://local-images/alpha.svg',
                'png' => 'images/alpha-48.png',
                'apple' => 'images/alpha-180.png',
            ];
            $settings['plugins']['opengraph'] = ['image' => 'images/social.png'];
            $settings['plugins']['analytics'] = ['gtm' => 'GTM-TEST123', 'ga4' => 'G-TEST123'];
            $db->setQuery('UPDATE #__virtualdomains SET params = ' . $db->quote(json_encode($settings, JSON_THROW_ON_ERROR))
                . ' WHERE domain = ' . $db->quote($host))->execute();
            $db->setQuery('UPDATE #__content SET images = ' . $db->quote('{"image_fulltext":"images/article.jpg"}') . ' WHERE id = 211')->execute();
            sleep(3);

            $home = $this->request($host, '/');
            self::assertStringContainsString('href="https://' . $host . '/images/alpha.svg" rel="icon"', $home);
            self::assertStringContainsString('sizes="48x48"', $home);
            self::assertStringContainsString('sizes="180x180"', $home);
            self::assertStringNotContainsString('favicon.ico', $home);
            self::assertStringContainsString('property="og:image" content="https://' . $host . '/images/social.png"', $home);
            self::assertStringContainsString('name="twitter:image" content="https://' . $host . '/images/social.png"', $home);
            self::assertStringContainsString('GTM-TEST123', $home);
            self::assertStringContainsString('G-TEST123', $home);
            self::assertMatchesRegularExpression('~<body\b[^>]*><noscript><iframe src="https://www\.googletagmanager\.com/ns\.html\?id=GTM-TEST123"~', $home);

            $article = $this->request($host, '/blog/blog-only.html');
            self::assertStringContainsString('property="og:type" content="article"', $article);
            self::assertStringContainsString('property="og:image" content="https://' . $host . '/images/article.jpg"', $article);
            $db->setQuery('UPDATE #__content SET images = '
                . $db->quote('{"image_fulltext":"","image_intro":"images/intro.jpg"}') . ' WHERE id = 211')->execute();
            $article = $this->request($host, '/blog/blog-only.html');
            self::assertStringContainsString('property="og:image" content="https://' . $host . '/images/intro.jpg"', $article);
            $other = $this->request(Fixture::host('beta'), '/');
            self::assertStringNotContainsString('alpha.svg', $other);
            self::assertStringNotContainsString('social.png', $other);
            self::assertStringNotContainsString('GTM-TEST123', $other);
            self::assertStringNotContainsString('G-TEST123', $other);
            foreach ($plugins as $plugin) {
                $db->setQuery('UPDATE #__extensions SET enabled = 0 WHERE extension_id = ' . (int) $plugin->extension_id)->execute();
            }
            Factory::getCache('com_plugins')->clean();
            $disabled = $this->request($host, '/');
            self::assertStringNotContainsString('alpha.svg', $disabled);
            self::assertStringNotContainsString('social.png', $disabled);
            self::assertStringNotContainsString('GTM-TEST123', $disabled);
        } finally {
            $db->setQuery('UPDATE #__virtualdomains SET params = ' . $db->quote($params) . ' WHERE domain = ' . $db->quote($host))->execute();
            $db->setQuery('UPDATE #__content SET images = ' . $db->quote($images) . ' WHERE id = 211')->execute();
            foreach ($plugins as $plugin) {
                $db->setQuery('UPDATE #__extensions SET enabled = ' . (int) $plugin->enabled
                    . ' WHERE extension_id = ' . (int) $plugin->extension_id)->execute();
            }
            Factory::getCache('com_plugins')->clean();
        }
    }

    private function request(string $host, string $path): string
    {
        $curl = curl_init('https://' . $host . $path);
        self::assertNotFalse($curl);
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_TIMEOUT => 30]);
        $body = curl_exec($curl);
        self::assertIsString($body, curl_error($curl));
        self::assertSame(200, curl_getinfo($curl, CURLINFO_RESPONSE_CODE), $body);
        curl_close($curl);
        return $body;
    }
}
