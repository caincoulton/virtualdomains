<?php

declare(strict_types=1);

namespace VirtualDomains\Tests;

final class Fixture
{
    public static function joomlaMajor(): int
    {
        $manifest = simplexml_load_file(__DIR__ . '/.runtime/site/administrator/manifests/files/joomla.xml');
        if ($manifest === false || !preg_match('/^([0-9]+)\./', (string) $manifest->version, $match)) {
            throw new \RuntimeException('Cannot determine the Joomla fixture version');
        }

        return (int) $match[1];
    }

    public static function host(string $name): string
    {
        $suffix = getenv('VD_TEST_SUFFIX');
        if ($suffix !== false && $suffix !== '' && !preg_match('/^[a-z0-9]+$/', $suffix)) {
            throw new \RuntimeException('Invalid fixture host suffix');
        }

        return 'vd-' . $name . ($suffix !== false && $suffix !== '' ? '-' . $suffix : '') . '.ddev.site';
    }
}
