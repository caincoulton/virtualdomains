<?php

declare(strict_types=1);

namespace VirtualDomains\Tests\Isolated;

use Janguo\Component\VirtualDomains\Site\Helper\VirtualDomainsHelper;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Event\Application\AfterInitialiseEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageFactoryInterface;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Router\SiteRouter;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\User;
use Joomla\Plugin\System\LanguageFilter\Extension\LanguageFilter;
use Joomla\Plugin\System\VirtualDomains\Routing\VirtualDomainRule;
use Joomla\Plugin\System\VirtualDomains\Extension\VirtualDomains;
use Joomla\Database\DatabaseInterface;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;
use PHPUnit\Framework\TestCase;
use VirtualDomains\Service\VirtualDomainsService;
use VirtualDomains\Tests\Fixture;

final class SiteHelperTest extends TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[WithoutErrorHandler]
    public function testSitemapLinksCanRouteInfrastructureMenuItems(): void
    {
        self::bootSite();
        $service = VirtualDomainsService::getInstance();
        $service->setCurrentDomain($service->findByHost(Fixture::host('alpha')));
        $router = Factory::getContainer()->get(SiteRouter::class);
        $rule = new VirtualDomainRule();
        $router->attachBuildRule([$rule, 'build']);

        foreach ([201, 203, 240] as $id) {
            $item = Factory::getApplication()->getMenu()->getItem($id);
            self::assertNotNull($item);
            $url = Route::link('site', $item->link . '&Itemid=' . $id, false);
            self::assertStringNotContainsString('alpha-root', $url);
            self::assertStringNotContainsString('alpha-container', $url);
            self::assertStringNotContainsString('global-root', $url);
        }
        self::assertSame('/alpha-page.html', Route::link('site', 'index.php?Itemid=204', false));

        $componentRouter = $router->getComponentRouter('com_virtualdomains');
        $query = ['option' => 'com_virtualdomains', 'view' => 'vdcontainer', 'Itemid' => 203];
        self::assertSame($query, $componentRouter->preprocess($query));
        self::assertSame([], $componentRouter->build($query));
        self::assertSame('vdcontainer', $query['view']);
        $segments = ['unknown'];
        self::assertSame([], $componentRouter->parse($segments));
        self::assertSame(['unknown'], $segments);
    }

    /**
     * Verify plugin namespaces, nested values and defaults.
     *
     * @return void
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[WithoutErrorHandler]
    public function testExtensionConfigReadsNamespacesAndNestedValues(): void
    {
        self::bootSite();
        $service = VirtualDomainsService::getInstance();
        $first = (object) ['params' => '{"plugins":{"example":{"nested":{"enabled":false},"empty":null},"custom":{"colour":"blue"}}}'];
        $second = (object) ['params' => '{"plugins":{"example":{"nested":{"enabled":true}}}}'];

        self::assertSame(['nested' => ['enabled' => false], 'empty' => null], $service->getExtensionConfig($first, 'example'));
        self::assertFalse($service->getExtensionConfig($first, 'example', 'nested.enabled', true));
        self::assertTrue($service->getExtensionConfig($second, 'example', 'nested.enabled', false));
        self::assertNull($service->getExtensionConfig($first, 'example', 'empty', 'fallback'));
        self::assertSame('fallback', $service->getExtensionConfig($first, 'missing', 'value', 'fallback'));
        self::assertSame('fallback', $service->getExtensionConfig($first, 'example', 'missing', 'fallback'));
        self::assertSame('fallback', $service->getExtensionConfig((object) ['params' => '{}'], 'example', null, 'fallback'));
        $service->setCurrentDomain($first);
        self::assertSame('blue', VirtualDomainsHelper::getTemplateCustomConfigValue('colour'));
        self::assertSame('fallback', VirtualDomainsHelper::getTemplateCustomConfigValue('missing', 'fallback'));
    }

    /**
     * Verify invalid stored plugin configuration is rejected.
     *
     * @return void
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[WithoutErrorHandler]
    public function testExtensionConfigRejectsInvalidStoredData(): void
    {
        self::bootSite();
        $service = VirtualDomainsService::getInstance();
        foreach (['{', '{"plugins":false}', '{"plugins":{"example":"bad"}}'] as $params) {
            try {
                $service->getExtensionConfig((object) ['params' => $params], 'example');
                self::fail('Invalid plugin configuration must be rejected.');
            } catch (\UnexpectedValueException $exception) {
                self::assertNotSame('', $exception->getMessage());
            }
        }
    }

    /**
     * Verify current menu items follow the active domain's home.
     *
     * @return void
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[WithoutErrorHandler]
    public function testCurrentMenuItemsUseTheCurrentDomainsConfiguredHome(): void
    {
        self::bootSite();

        $service = VirtualDomainsService::getInstance();
        $service->setCurrentDomain((object) [
            'language_roots' => '{"root":{"vdroot_menuid":201,"home_menuid":202}}',
        ]);
        $alphaIds = array_column(VirtualDomainsHelper::getCurrentMenuItems(), 'id');
        self::assertContains(202, $alphaIds);
        self::assertContains(204, $alphaIds);
        self::assertNotContains(211, $alphaIds);

        $service->setCurrentDomain((object) [
            'language_roots' => '{"root":{"vdroot_menuid":210,"home_menuid":211}}',
        ]);
        $betaIds = array_column(VirtualDomainsHelper::getCurrentMenuItems(), 'id');
        self::assertContains(211, $betaIds);
        self::assertNotContains(202, $betaIds);
    }

    /**
     * Verify invalid domain root configurations are rejected.
     *
     * @return void
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[WithoutErrorHandler]
    public function testInvalidRootConfigurationsAreRejected(): void
    {
        self::bootSite();
        $service = VirtualDomainsService::getInstance();

        foreach (['', '{}', '[]'] as $empty) {
            $service->setCurrentDomain((object) ['language_roots' => $empty]);
            self::assertFalse($service->hasSiteStructure());
        }

        $service->setCurrentDomain((object) ['language_roots' => []]);
        self::assertFalse($service->hasSiteStructure());

        foreach ([
            '{',
            'null',
            '{"root":null}',
            '{"root":{"vdroot_menuid":[],"home_menuid":202}}',
            '{"root":{"vdroot_menuid":999999,"home_menuid":202}}',
            '{"root":{"vdroot_menuid":201,"home_menuid":999999}}',
            '{"root":{"vdroot_menuid":201,"home_menuid":211}}',
            '{"root":{"vdroot_menuid":202,"home_menuid":204}}',
            '{"valid":{"vdroot_menuid":201,"home_menuid":202},"invalid":{"vdroot_menuid":210}}',
        ] as $invalid) {
            $service->setCurrentDomain((object) ['language_roots' => $invalid]);
            self::assertFalse($service->hasSiteStructure(), $invalid);
            try {
                $service->getCurrentLanguageRoots();
                self::fail('Expected an invalid configuration error: ' . $invalid);
            } catch (\UnexpectedValueException $exception) {
                self::assertNotSame('', $exception->getMessage());
            }
        }

        $service->setCurrentDomain((object) [
            'language_roots' => '{"root":{"vdroot_menuid":"201","home_menuid":"202"}}',
        ]);
        self::assertTrue($service->hasSiteStructure());
        self::assertSame('201', $service->getLanguageRoot('fr-FR')->vdroot_menuid);
    }

    /**
     * Verify links cannot target an unpublished domain owner.
     *
     * @return void
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[WithoutErrorHandler]
    public function testCrossDomainLinkRejectsAnUnpublishedOwner(): void
    {
        self::bootSite();
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $domains = $db->quoteName('#__virtualdomains');
        $db->setQuery(
            "CREATE TEMPORARY TABLE $domains (domain VARCHAR(200), state INT, language_roots TEXT)"
        )->execute();
        $db->setQuery(
            "INSERT INTO $domains VALUES (" . $db->quote(Fixture::host('beta')) . ", 0, "
            . '\'{\"root\":{\"vdroot_menuid\":210,\"home_menuid\":211}}\')'
        )->execute();

        $service = VirtualDomainsService::getInstance();
        $original = (object) ['language_roots' => '{"root":{"vdroot_menuid":201,"home_menuid":202}}'];
        $service->setCurrentDomain($original);

        try {
            VirtualDomainsHelper::getCrossDomainLink(212);
            self::fail('An unpublished domain must not be used as a link target.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('No published Virtual Domain', $exception->getMessage());
        }

        self::assertSame($original, $service->getCurrentDomain());
    }

    /**
     * Verify domain ownership follows the root rather than menu type.
     *
     * @return void
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[WithoutErrorHandler]
    public function testCrossDomainOwnerIsDeterminedByRootNotMenuType(): void
    {
        self::bootSite();
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $menu = $db->quoteName('#__menu');
        $copy = $db->quoteName('vd_test_menu_copy');
        $db->setQuery("CREATE TEMPORARY TABLE $copy AS SELECT * FROM $menu")->execute();
        $db->setQuery("CREATE TEMPORARY TABLE $menu AS SELECT * FROM $copy")->execute();
        $db->setQuery("UPDATE $menu SET menutype = 'vd-alpha' WHERE id = 212")->execute();

        $service = VirtualDomainsService::getInstance();
        $service->setCurrentDomain($service->findByHost(Fixture::host('alpha')));
        self::assertStringStartsWith('//' . Fixture::host('beta') . '/', VirtualDomainsHelper::getCrossDomainLink(212));
    }

    /**
     * Verify cross-domain links use the target root and language.
     *
     * @return void
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[WithoutErrorHandler]
    public function testCrossDomainLinksUseTheTargetRootAndLanguage(): void
    {
        self::bootSite();
        $app = Factory::getApplication();
        $app->setLanguageFilter(true);
        $router = Factory::getContainer()->get(SiteRouter::class);
        $config = (array) PluginHelper::getPlugin('system', 'languagefilter');
        $languageFactory = Factory::getContainer()->get(LanguageFactoryInterface::class);
        $filter = class_exists(AfterInitialiseEvent::class)
            ? new LanguageFilter($config, $app, $languageFactory)
            : new LanguageFilter($app->getDispatcher(), $config, $app, $languageFactory);
        $filter->setSiteRouter($router);
        if (class_exists(AfterInitialiseEvent::class)) {
            $filter->onAfterInitialise(new AfterInitialiseEvent('onAfterInitialise', ['subject' => $app]));
        } else {
            $filter->onAfterInitialise();
        }
        $uri = new Uri('https://' . Fixture::host('alpha') . '/alpha-page');
        $uri->setPath('alpha-page');
        $filter->parseRule($router, $uri);
        if (method_exists($filter, 'setLanguageApplicationState')) {
            $filter->setLanguageApplicationState($router, $uri);
        }
        $rule = new VirtualDomainRule();
        $router->attachBuildRule([$rule, 'build']);

        $service = VirtualDomainsService::getInstance();
        $original = $service->findByHost(Fixture::host('alpha'));
        $service->setCurrentDomain($original);

        $cases = [
            212 => ['//' . Fixture::host('beta') . '/beta-page.html', 'Beta Page Marker'],
            211 => ['//' . Fixture::host('beta') . '/', 'Beta Home Marker'],
            222 => ['//' . Fixture::host('multi') . '/english-page.html', 'English Page Marker'],
            221 => ['//' . Fixture::host('multi') . '/', 'English Home Marker'],
            232 => ['//' . Fixture::host('multi') . '/fr/french-page.html', 'French Page Marker'],
            231 => ['//' . Fixture::host('multi') . '/fr/', 'French Home Marker'],
        ];

        foreach ($cases as $id => [$expected, $marker]) {
            $link = VirtualDomainsHelper::getCrossDomainLink($id);
            self::assertSame($expected, $link);
            $curl = curl_init('https:' . $link);
            curl_setopt_array($curl, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_USERAGENT => 'VirtualDomainsRegression/1.0',
            ]);
            $body = curl_exec($curl);
            self::assertNotFalse($body, curl_error($curl));
            self::assertSame(200, curl_getinfo($curl, CURLINFO_RESPONSE_CODE), $link);
            self::assertStringContainsString($marker, $body);
        }

        self::assertSame('/shared.html', VirtualDomainsHelper::getCrossDomainLink(241));
        self::assertSame($original, $service->getCurrentDomain());
    }

    /**
     * Verify the selected template style supplies domain parameters.
     *
     * @return void
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[WithoutErrorHandler]
    public function testDomainTemplateUsesTheSelectedStylesParameters(): void
    {
        self::bootSite();
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $domains = $db->quoteName('#__virtualdomains');
        $styles = $db->quoteName('#__template_styles');
        $stylesCopy = $db->quoteName('vd_test_styles_copy');

        $db->setQuery(
            "CREATE TEMPORARY TABLE $domains (domain VARCHAR(200), state INT, language_roots TEXT, "
            . 'params TEXT, template VARCHAR(100), template_style_id INT)'
        )->execute();
        $db->setQuery(
            "INSERT INTO $domains VALUES (" . $db->quote(Fixture::host('alpha')) . ", 1, "
            . '\'{\"root\":{\"vdroot_menuid\":201,\"home_menuid\":202}}\', \'{}\', \'cassiopeia\', 9901)'
        )->execute();
        $db->setQuery("CREATE TEMPORARY TABLE $stylesCopy LIKE $styles")->execute();
        $db->setQuery("CREATE TEMPORARY TABLE $styles LIKE $stylesCopy")->execute();
        $db->setQuery(
            "INSERT INTO $styles (id, client_id, home, template, params, inheritable, parent) "
            . "VALUES (9901, 0, '0', 'cassiopeia', '{\"siteTitle\":\"Distinct style\"}', 1, '')"
        )->execute();

        $_SERVER['REQUEST_URI'] = '/';
        $plugin = self::createVirtualDomainsPlugin();
        $plugin->setVirtualDomainsService(VirtualDomainsService::getInstance());
        $plugin->onAfterInitialise();

        $template = Factory::getApplication()->getTemplate(true);
        self::assertSame('cassiopeia', $template->template);
        self::assertSame('Distinct style', $template->params->get('siteTitle'));
        self::assertSame(1, (int) $template->inheritable);

        $db->setQuery("UPDATE $domains SET template_style_id = 9999")->execute();
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('The Virtual Domain template style is unavailable.');
        $plugin->onAfterInitialise();
    }

    /**
     * Verify missing site structure prevents domain initialisation.
     *
     * @return void
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[WithoutErrorHandler]
    public function testMissingSiteStructureFailsDuringInitialisation(): void
    {
        self::bootSite();
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $domains = $db->quoteName('#__virtualdomains');
        $db->setQuery(
            "CREATE TEMPORARY TABLE $domains (domain VARCHAR(200), state INT, language_roots TEXT)"
        )->execute();
        $db->setQuery("INSERT INTO $domains VALUES (" . $db->quote(Fixture::host('alpha')) . ", 1, '{}')")->execute();

        $plugin = self::createVirtualDomainsPlugin();
        $plugin->setVirtualDomainsService(VirtualDomainsService::getInstance());
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Virtual Domain configuration is incomplete or invalid');
        $plugin->onAfterInitialise();
    }

    /**
     * Construct the system plugin for the installed Joomla version.
     *
     * @return VirtualDomains Plugin instance.
     */
    private static function createVirtualDomainsPlugin(): VirtualDomains
    {
        $config = (array) PluginHelper::getPlugin('system', 'virtualdomains');
        if (version_compare(JVERSION, '5.0', '<')) {
            $dispatcher = Factory::getApplication()->getDispatcher();
            return new VirtualDomains($dispatcher, $config);
        }

        return new VirtualDomains($config);
    }

    /**
     * Bootstrap the isolated Joomla site application.
     *
     * @return void
     */
    private static function bootSite(): void
    {
        define('_JEXEC', 1);
        define('JPATH_BASE', dirname(__DIR__) . '/.runtime/site');
        $_SERVER['HTTP_HOST'] = Fixture::host('alpha');
        $_SERVER['REQUEST_METHOD'] = 'GET';
        require JPATH_BASE . '/includes/defines.php';
        require JPATH_BASE . '/includes/framework.php';

        $container = Factory::getContainer();
        $container->alias('session.web', 'session.web.site')
            ->alias('session', 'session.web.site')
            ->alias(Session::class, 'session.web.site')
            ->alias(\Joomla\Session\Session::class, 'session.web.site')
            ->alias(\Joomla\Session\SessionInterface::class, 'session.web.site');
        Factory::$application = $container->get(SiteApplication::class);
        Factory::$application->createExtensionNamespaceMap();
        Factory::$application->loadIdentity(new User());
        Factory::$application->loadLanguage();
    }
}
