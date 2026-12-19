<?php

namespace VirtualDomains\Service;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use VirtualDomains\Contract\VirtualDomainsInterface;
use VirtualDomains\Internal\Core\DomainService;
use VirtualDomains\Internal\Menu\MenuClassifier;
use VirtualDomains\Internal\Menu\MenuRepository;
use VirtualDomains\Internal\Menu\MenuTreeService;
use VirtualDomains\Internal\Routing\RouteService;
use VirtualDomains\Exception\DomainNotFoundException;

final class VirtualDomainsService
    implements VirtualDomainsInterface
{
    protected ?object $currentDomain = null;

    /**
     * Get the singleton instance of the VirtualDomainsService.
     *
     * @return self
     */
    public static function getInstance(): self
    {
        static $instance = null;

        if ($instance === null) {
            $instance = new self();
        }

        return $instance;
    }

    /**
     * Set current Virtual Domain.
     *
     * Called by the Virtual Domains plugin during bootstrap.
     */
    public function setCurrentDomain(
        ?object $domain
    ): void {
        $this->currentDomain = $domain;
    }

    /**
     * Get current Virtual Domain.
     */
    public function getCurrentDomain(): ?object
    {
        return $this->currentDomain;
    }

    /**
     * Read a plugin namespace or a dot-separated value from an already loaded domain.
     *
     * @param object $domain Loaded Virtual Domain.
     * @param string $extension Plugin element name.
     * @param string|null $key Dot-separated key, or null for the namespace.
     * @param mixed $default Value returned when the namespace or key is absent.
     * @return mixed Stored configuration or the default.
     */
    public function getExtensionConfig(object $domain, string $extension, ?string $key = null, mixed $default = null): mixed
    {
        if (!preg_match('/^[a-z][a-z0-9_]*$/D', $extension)) {
            throw new \InvalidArgumentException('Invalid Virtual Domains plugin name.');
        }

        $params = $domain->params ?? '{}';
        if (is_string($params)) {
            try {
                $params = json_decode($params, true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException $exception) {
                throw new \UnexpectedValueException('Invalid Virtual Domain parameters JSON.', 0, $exception);
            }
        }
        if (!is_array($params)) {
            throw new \UnexpectedValueException('Virtual Domain parameters must be an object.');
        }

        if (!isset($params['plugins'])) {
            return $default;
        }
        if (!is_array($params['plugins'])) {
            throw new \UnexpectedValueException('Virtual Domain plugin configuration must be an object.');
        }
        if (!array_key_exists($extension, $params['plugins'])) {
            return $default;
        }
        $value = $params['plugins'][$extension];
        if (!is_array($value)) {
            throw new \UnexpectedValueException('Virtual Domain plugin namespace must be an object.');
        }
        if ($key === null) {
            return $value;
        }
        foreach (explode('.', $key) as $segment) {
            if ($segment === '' || !is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }

        return $value;
    }

    /**
     * Get the current Virtual Domain or throw an exception if none is available.
     *
     * @return object
     */
    public function getCurrentDomainOrFail(): object
    {
        if (!$this->currentDomain) {
            throw new DomainNotFoundException(
                'No Virtual Domain is available for the current request.'
            );
        }
    
        return $this->currentDomain;
    }

    /**
     * Get current Virtual Domain Root menu item.
     */
    public function getCurrentRoot(): ?object
    {
        $definition = $this->getCurrentLanguageRoot();

        return $definition
            ? MenuRepository::getMenuItem((int) $definition->vdroot_menuid)
            : null;
    }

    /**
     * Get the current language-specific homepage.
     */
    public function getCurrentHome(): ?object
    {
        $definition = $this->getCurrentLanguageRoot();

        return $definition
            ? MenuRepository::getMenuItem((int) $definition->home_menuid)
            : null;
    }

    /**
     * Generate visible route for a menu item.
     */
    public function getVisibleRoute(
        int $menuId
    ): string {
        return RouteService::getVisibleRoute(
            $menuId
        );
    }

    /**
     * Get visible route segments for a menu item.
     */
    public function getVisibleSegments(
        int $menuId
    ): array {
        return RouteService::getVisibleSegments(
            $menuId
        );
    }

    /**
     * Find Virtual Domain Root for a menu item.
     */
    public function findRoot(
        int $menuId
    ): ?object {
        return MenuTreeService::findVirtualDomainRoot(
            $menuId
        );
    }

    /**
     * Find Virtual Language branch for a menu item.
     */
    public function findLanguage(
        int $menuId
    ): ?object {
        return MenuTreeService::findVirtualLanguage(
            $menuId
        );
    }

    /**
     * Determine whether a menu item belongs to the current domain.
     */
    public function belongsToCurrentDomain(
        int $menuId
    ): bool {
        if (!$this->currentDomain) {
            return false;
        }

        foreach (
            $this->getCurrentLanguageRoots()
            as $root
        ) {
            if (
                MenuTreeService::belongsToVirtualDomainRoot(
                    $menuId,
                    $root->vdroot_menuid
                )
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Determine whether a menu item belongs to the virtual global domain.
     */
    public function belongsToVirtualGlobal(
        int $menuId
    ): bool {
        return MenuTreeService::belongsToVirtualGlobal(
            $menuId
        );
    }

    /**
     * Find a domain by its host.
     *
     * @param string $host
     * @return object|null
     */
    public function findByHost(
        string $host
    ): ?object {
        $service = new DomainService();

        return $service->findByHost($host);
    }

    /**
     * Determine whether a menu item belongs to the current domain or the virtual global domain.
     *
     * @param integer $menuId
     * @return boolean
     */
    public function belongsToCurrentDomainOrGlobal(
        int $menuId
    ): bool {
        return $this->belongsToCurrentDomain($menuId)
            || $this->belongsToVirtualGlobal($menuId);
    }

    /**
     * Get all configured Virtual Domain Roots for the current domain.
     *
     * @return array
     */
    public function getCurrentLanguageRoots(): array
    {
        if (!$this->currentDomain) {
            return [];
        }

        return $this->getLanguageRoots($this->currentDomain);
    }

    /**
     * Get and validate the configured roots and homepages for a domain.
     *
     * @throws \UnexpectedValueException if the configuration is invalid.
     */
    public function getLanguageRoots(object $domain): array
    {
        $configuration = $domain->language_roots ?? '';

        if ($configuration === '') {
            return [];
        }

        if (!is_string($configuration)) {
            throw new \UnexpectedValueException('Virtual Domain language roots must be JSON.');
        }

        try {
            $roots = json_decode($configuration, false, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new \UnexpectedValueException('Invalid Virtual Domain language roots JSON.', 0, $exception);
        }

        if (!is_array($roots) && !is_object($roots)) {
            throw new \UnexpectedValueException('Virtual Domain language roots must be a collection.');
        }

        foreach ($roots as $root) {
            if (
                !is_object($root)
                || !isset($root->vdroot_menuid, $root->home_menuid)
                || (!is_string($root->vdroot_menuid) && !is_int($root->vdroot_menuid))
                || (!is_string($root->home_menuid) && !is_int($root->home_menuid))
                || !ctype_digit((string) $root->vdroot_menuid)
                || !ctype_digit((string) $root->home_menuid)
                || (int) $root->vdroot_menuid < 1
                || (int) $root->home_menuid < 1
            ) {
                throw new \UnexpectedValueException('Each Virtual Domain root must specify valid root and homepage IDs.');
            }

            $rootItem = MenuRepository::getMenuItem((int) $root->vdroot_menuid);
            $home = MenuRepository::getMenuItem((int) $root->home_menuid);

            if (
                !$rootItem || !$home
                || (int) $rootItem->client_id !== 0 || (int) $home->client_id !== 0
                || (int) $rootItem->published !== 1 || (int) $home->published !== 1
                || $rootItem->type !== 'component'
                || !is_string(parse_url($rootItem->link ?? '', PHP_URL_QUERY))
                || !MenuClassifier::isVirtualDomainRoot($rootItem)
                || (int) $home->id === (int) $rootItem->id
                || (int) $home->lft <= (int) $rootItem->lft
                || (int) $home->rgt >= (int) $rootItem->rgt
            ) {
                throw new \UnexpectedValueException('A Virtual Domain root or its homepage is missing or invalid.');
            }

            $homeRootId = 0;

            foreach (array_reverse(MenuTreeService::getPathToRoot((int) $home->id)) as $ancestor) {
                if (
                    $ancestor->type === 'component'
                    && is_string(parse_url($ancestor->link ?? '', PHP_URL_QUERY))
                    && MenuClassifier::isVirtualDomainRoot($ancestor)
                ) {
                    $homeRootId = (int) $ancestor->id;
                    break;
                }
            }

            if ($homeRootId !== (int) $rootItem->id) {
                throw new \UnexpectedValueException('A Virtual Domain homepage belongs to a different root.');
            }
        }

        return (array) $roots;
    }

    /**
     * Get the current language root for the active language.
     *
     * @return object|null
     */
    public function getCurrentLanguageRoot(): ?object
    {
        return $this->getLanguageRoot(Factory::getLanguage()->getTag());
    }

    /**
     * Get the language root for an explicit language tag.
     */
    public function getLanguageRoot(string $language): ?object
    {
        $roots    = [];
        $fallback = null;

        foreach ($this->getCurrentLanguageRoots() as $root) {
            $rootItem = MenuRepository::getMenuItem((int) $root->vdroot_menuid);

            $roots[] = $root;

            if ($rootItem->language === $language) {
                return $root;
            }

            if ($fallback === null && in_array($rootItem->language, ['*', '', null], true)) {
                $fallback = $root;
            }
        }

        // Single-language domains: the only root serves every language
        return $fallback ?? (count($roots) === 1 ? $roots[0] : null);
    }

    /**
     * Determine whether the current domain
     * has a valid site structure configuration.
     */
    public function hasSiteStructure(): bool
    {
        if (!$this->currentDomain) {
            return false;
        }

        try {
            return $this->getCurrentLanguageRoots() !== [];
        } catch (\UnexpectedValueException $exception) {
            return false;
        }
    }
}