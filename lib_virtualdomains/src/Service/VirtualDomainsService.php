<?php

namespace VirtualDomains\Service;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use VirtualDomains\Contract\VirtualDomainsInterface;
use VirtualDomains\Internal\Core\DomainService;
use VirtualDomains\Internal\Core\HomePageService;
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

        $roots = json_decode(
            $this->currentDomain->language_roots ?? '{}'
        );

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
            if (empty($root->vdroot_menuid) || empty($root->home_menuid)) {
                continue;
            }

            $roots[]  = $root;
            $rootItem = MenuRepository::getMenuItem((int) $root->vdroot_menuid);

            if (!$rootItem) {
                continue;
            }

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

        $roots = json_decode(
            $this->currentDomain->language_roots ?? '{}'
        );

        foreach ($roots as $item) {

            if (
                empty($item->vdroot_menuid)
                || empty($item->home_menuid)
            ) {
                continue;
            }

            return true;
        }

        return false;
    }
}