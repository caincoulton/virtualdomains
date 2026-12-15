<?php

namespace VirtualDomains\Contract;

interface VirtualDomainsInterface
{
    public function getCurrentDomain(): ?object;

    public function getCurrentHome(): ?object;

    public function getCurrentRoot(): ?object;

    public function getVisibleRoute(
        int $menuId
    ): string;
}