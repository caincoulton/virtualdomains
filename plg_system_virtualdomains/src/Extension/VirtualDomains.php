<?php

namespace Joomla\Plugin\System\VirtualDomains\Extension;

defined('_JEXEC') or die;

use Janguo\Component\VirtualDomains\Administrator\Helper\VirtualDomainsHelper;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Factory;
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

        $router = Factory::getContainer()->get(SiteRouter::class);
        

        $rule = new VirtualDomainRule();

        $router->attachParseRule(
            [$rule, 'parse'],
            SiteRouter::PROCESS_BEFORE
        );

        $router->attachBuildRule(
            [$rule, 'build']
        );

        // Store runtime data
        Runtime::setDomain($domain);

        // Apply template override
        $this->applyTemplate($domain);

        // Replace default menu item with domain home page
        $menu = $app->getMenu();

        if (!empty($domain->menuid)) {

            $lang = Factory::getLanguage()->getTag();

            $menu->setDefault(
                (int) $domain->menuid,
                $lang
            );

            $menu->setDefault(
                (int) $domain->menuid,
                '*'
            );

            $menu->setDefault(
                (int) $domain->menuid
            );
        }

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
}
