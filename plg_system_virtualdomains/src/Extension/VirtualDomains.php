<?php

namespace Joomla\Plugin\System\VirtualDomains\Extension;

defined('_JEXEC') or die;

use Janguo\Component\VirtualDomains\Administrator\Helper\VirtualDomainsHelper;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Router\SiteRouter;
use Joomla\Event\SubscriberInterface;
use Joomla\Plugin\System\VirtualDomains\Routing\VirtualDomainRule;
use Joomla\Plugin\System\VirtualDomains\Service\DomainService;
use Joomla\Plugin\System\VirtualDomains\Service\Runtime;

final class VirtualDomains extends CMSPlugin implements SubscriberInterface
{
    /**
     * 
     */
    public static function getSubscribedEvents(): array
    {
        return [
            'onAfterInitialise' => 'onAfterInitialise',
            'onAfterRoute'      => 'onAfterRoute'
        ];
    }

    /**
     * 
     */
    public function onAfterInitialise(): void
    {
        /** @var SiteApplication */
        $app = Factory::getApplication();

        if (!$app->isClient('site')) {
            return;
        }

        $this->handleHostCheck();

        // Detect domain
        $domain = $this->loadDomain();

        if (!$domain) {
            return;
        }

        $this->registerRouting();

        // Store runtime data
        Runtime::setDomain($domain);

        // Apply template override
        $this->applyTemplate($domain);

        // Apply domain-specific homepage
        $this->applyHomePage($domain);

        // Apply config overrides
        $this->applyConfiguration($domain);
    }

    /**
     * 
     */
    public function onAfterRoute(): void
    {
        /** @var SiteApplication */
        $app = Factory::getApplication();

        if (!$app->isClient('site')) {
            return;
        }

        $domain = Runtime::getDomain();

        if (!$domain) {
            return;
        }

        // Domain config sanity check
        if (empty($domain->vdroot_menuid) || empty($domain->menuid)) {
            throw new \RuntimeException('Virtual Domain configuration is incomplete', 500);
        }

        // Enforce site boundaries
        $active = $app->getMenu()->getActive();

        if (!$active) {
            return;
        }

        if(!VirtualDomainsHelper::belongsToVirtualDomainRoot($active->id, $domain->vdroot_menuid)
                && !VirtualDomainsHelper::belongsToVirtualGlobal($active->id)) {
            throw new \RuntimeException('Page not found', 404);
        }
    }

    /**
     * 
     */
    protected function applyConfiguration(object $domain): void
    {
        $config = Factory::getConfig();

        $options = [
            'MetaDesc',
            'robots',
            'sitename',
            'mailfrom',
            'fromname'
        ];

        // Specific overrides
        $domainParams = json_decode($domain->params);

        foreach ($options as $option) {

            $property = strtolower($option);

            if (
                isset($domainParams->$property)
                && trim((string) $domainParams->$property) !== ''
            ) {
                $config->set(
                    $option,
                    $domainParams->$property
                );
            }
        }
    }

    /**
     * 
     */
    protected function applyTemplate(object $domain): void
    {
        if (empty($domain->template)) {
            return;
        }

        /** @var SiteApplication */
        $app = Factory::getApplication();

        $app->setTemplate($domain->template);
    }

    /**
     * 
     */
    protected function loadDomain(): ?object
    {
        $host = $_SERVER['HTTP_HOST'] ?? '';

        $service = new DomainService();

        return $service->findByHost($host);
    }

    /**
     * Respond to Virtual Domains health checks.
     */
    protected function handleHostCheck(): void
    {
        /** @var SiteApplication */
        $app = Factory::getApplication();

        $path = trim(
            parse_url(
                $_SERVER['REQUEST_URI'] ?? '/',
                PHP_URL_PATH
            ),
            '/'
        );

        if ($path !== '_vd/hostcheck') {
            return;
        }

        header('Content-Type: application/json');
        header('Access-Control-Allow-Origin: *');

        echo json_encode([
            'success'  => true,
            'hostname' => $_SERVER['HTTP_HOST'] ?? '',
        ]);

        $app->close();
    }

    /**
     * Determine the requested language before Joomla's routing process
     * has completed.
     *
     * Virtual Domains must set the correct language-specific home menu
     * item during onAfterInitialise(). At this point Joomla has not yet
     * resolved the active site language, so Factory::getLanguage()->getTag()
     * will still return the default site language.
     *
     * To support multilingual home pages, we inspect the first URL segment
     * and match it against Joomla's configured SEF language codes.
     *
     * Examples:
     *
     *   /              => Default language
     *   /mi/           => mi-NZ
     *   /mi/about      => mi-NZ
     *   /de/contact    => de-DE
     *
     * If no language prefix is present, the supplied default language
     * is returned.
     *
     * @param object $domain
     *
     * @return string
     */
    protected function getRequestedLanguageTag(
        object $domain
    ): string
    {
        $domainParams = json_decode(
            $domain->params ?? '{}'
        );

        $defaultLanguage = trim(
            (string) ($domainParams->language ?? '')
        );

        if ($defaultLanguage === '') {
            $defaultLanguage = Factory::getLanguage()->getTag();
        }

        $path = trim(
            parse_url(
                $_SERVER['REQUEST_URI'] ?? '/',
                PHP_URL_PATH
            ),
            '/'
        );

        $segments = explode('/', $path);

        $prefix = $segments[0] ?? '';

        if ($prefix === '') {
            return $defaultLanguage;
        }

        foreach (
            LanguageHelper::getLanguages('lang_code')
            as $language
        ) {
            if ($language->sef === $prefix) {
                return $language->lang_code;
            }
        }

        return $defaultLanguage;
    }

    /**
     * Set the default homepage for the current request.
     *
     * Virtual Domains overrides Joomla's default homepage resolution
     * so that each domain can provide its own home page. For multilingual
     * sites, the appropriate language-specific home page is selected.
     *
     * @param object $domain
     *
     * @return void
     */
    protected function applyHomePage(object $domain): void
    {
        /** @var SiteApplication */
        $app = Factory::getApplication();

        $menu = $app->getMenu();

        $lang = $this->getRequestedLanguageTag(
            $domain
        );

        $home = VirtualDomainsHelper::getLanguageHomeMenuItem(
            (int) $domain->menuid,
            $lang
        );

        if ($home) {
            $menu->setDefault(
                (int) $home->id,
                $lang
            );
        }
    }

    /**
     * 
     */
    protected function registerRouting(): void
    {
        $router = Factory::getContainer()->get(SiteRouter::class);
        
        $rule = new VirtualDomainRule();

        $router->attachParseRule(
            [$rule, 'parse'],
            SiteRouter::PROCESS_BEFORE
        );

        $router->attachBuildRule(
            [$rule, 'build']
        );
    }
}
