<?php

namespace Joomla\Plugin\System\VirtualDomains\Service;

defined('_JEXEC') or die;

class Runtime
{
    protected static ?object $domain = null;

    public static function setDomain(object $domain): void
    {
        self::$domain = $domain;
    }

    public static function getDomain(): ?object
    {
        return self::$domain;
    }

    public static function getRootMenuId(): ?int
    {
        return self::$domain?->vdroot_menuid;
    }

    public static function getHomeMenuId(): ?int
    {
        return self::$domain?->menuid;
    }
}