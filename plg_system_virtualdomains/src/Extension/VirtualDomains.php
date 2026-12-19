<?php

namespace Joomla\Plugin\System\VirtualDomains\Extension;

defined('_JEXEC') or die;

use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Router\SiteRouter;
use Joomla\Event\Event;
use Joomla\Event\SubscriberInterface;
use Joomla\Plugin\System\VirtualDomains\Routing\VirtualDomainRule;
use VirtualDomains\Internal\Menu\MenuRepository;
use VirtualDomains\Service\VirtualDomainsService;

final class VirtualDomains extends CMSPlugin implements SubscriberInterface
{
    protected VirtualDomainsService $virtualDomains;

    /**
     * Get the subscribed events for this plugin.
     *
     * @return array The events this plugin subscribes to.
     */
    public static function getSubscribedEvents(): array
    {
        return [
            'onAfterInitialise' => 'onAfterInitialise',
            'onAfterRoute'      => 'onAfterRoute'
        ];
    }

    /**
     * Set the VirtualDomainsService instance.
     *
     * @param VirtualDomainsService $service
     * @return void
     */
    public function setVirtualDomainsService(
        VirtualDomainsService $service
    ): void {
        $this->virtualDomains = $service;
    }

    /**
     * Handle the initialisation of the plugin.
     *
     * @return void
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

        // Store runtime data
        $this->virtualDomains->setCurrentDomain($domain);

        if (!$this->virtualDomains->hasSiteStructure()) {
            throw new \RuntimeException('Virtual Domain configuration is incomplete or invalid', 500);
        }

        $this->registerRouting();

        // Apply template override
        $this->applyTemplate($domain);

        // Apply domain-specific homepage
        $this->applyHomePage($domain);

        // Apply config overrides
        $this->applyConfiguration($domain);

        PluginHelper::importPlugin('virtualdomains');
        $app->getDispatcher()->dispatch('onVirtualDomainReady', new Event('onVirtualDomainReady'));
    }

    /**
     * Handle the routing after the application has routed.
     *
     * @return void
     */
    public function onAfterRoute(): void
    {
        /** @var SiteApplication */
        $app = Factory::getApplication();

        if (!$app->isClient('site')) {
            return;
        }

        $domain = $this->virtualDomains->getCurrentDomain();

        if (!$domain) {
            return;
        }

        // Domain config sanity check
        if (!$this->virtualDomains->hasSiteStructure()) {
            throw new \RuntimeException('Virtual Domain configuration is incomplete', 500);
        }

        // Enforce site boundaries
        $active = $app->getMenu()->getActive();

        if (!$active) {
            return;
        }

        // Store runtime data
        if(!$this->virtualDomains->belongsToCurrentDomainOrGlobal($active->id)) {
            throw new \RuntimeException('Page not found', 404);
        }
    }

    /**
     * Apply the domain-specific configuration overrides.
     *
     * @param object $domain The domain object.
     *
     * @return void
     */
    protected function applyConfiguration(object $domain): void
    {
        $config = Factory::getConfig();

        $options = ['sitename'];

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
     * Apply the domain-specific template.
     *
     * @param object $domain The domain object.
     *
     * @return void
     */
    protected function applyTemplate(object $domain): void
    {
        /** @var SiteApplication */
        $app = Factory::getApplication();

        $styleId = (int) ($domain->template_style_id ?? 0);

        if ($styleId > 0) {
            $styles = $app->bootComponent('templates')->getMVCFactory()
                ->createModel('Style', 'Administrator')->getSiteTemplates();

            if (!isset($styles[$styleId])) {
                throw new \RuntimeException('The Virtual Domain template style is unavailable.', 500);
            }

            $app->setTemplate($styles[$styleId]);
        } elseif (!empty($domain->template)) {
            $app->setTemplate($domain->template);
        }
    }

    /**
     * Load the domain object based on the current host.
     *
     * @return object|null The domain object if found, null otherwise.
     */
    protected function loadDomain(): ?object
    {
        return $this->virtualDomains->findByHost($_SERVER['HTTP_HOST'] ?? '');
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

        $languageTags = array_keys(LanguageHelper::getLanguages('lang_code'));

        foreach ($this->virtualDomains->getCurrentLanguageRoots() as $root) {
            $rootItem = MenuRepository::getMenuItem((int) $root->vdroot_menuid);
            $home     = MenuRepository::getMenuItem((int) $root->home_menuid);

            if (!$rootItem || !$home) {
                continue;
            }

            // A root for all languages is the home for every language
            $tags = in_array($rootItem->language, ['*', '', null], true)
                ? array_merge(['*'], $languageTags)
                : [$rootItem->language];

            foreach ($tags as $tag) {
                $menu->setDefault((int) $home->id, $tag);
            }
        }

        $requested = $this->virtualDomains->getLanguageRoot(
            $this->getRequestedLanguageTag($domain)
        );

        if ($requested) {
            $menu->setDefault((int) $requested->home_menuid, '*');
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
