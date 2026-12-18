<?php

declare(strict_types=1);

namespace VirtualDomains\Tests\Isolated;

use PHPUnit\Framework\TestCase;

final class ReleaseTest extends TestCase
{
    public function testGeneratedUpdateFeedMatchesThePackage(): void
    {
        $root = dirname(__DIR__, 2);
        $manifest = simplexml_load_file($root . '/pkg_virtualdomains.xml');
        self::assertNotFalse($manifest);
        $version = (string) $manifest->version;
        $output = [];
        exec(
            escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/scripts/generate-update.php') . ' '
            . escapeshellarg('v' . $version),
            $output,
            $status
        );
        self::assertSame(0, $status);
        $feed = simplexml_load_string(implode("\n", $output));
        self::assertNotFalse($feed);
        self::assertSame('pkg_virtualdomains', (string) $feed->update->element);
        self::assertSame('package', (string) $feed->update->type);
        self::assertSame('site', (string) $feed->update->client);
        self::assertSame($version, (string) $feed->update->version);
        self::assertSame('8.0.0', (string) $feed->update->php_minimum);
        self::assertSame(
            "https://github.com/caincoulton/virtualdomains/releases/download/v$version/pkg_virtualdomains-$version.zip",
            (string) $feed->update->downloads->downloadurl
        );
        $pattern = '/^' . (string) $feed->update->targetplatform['version'] . '/';
        foreach (['4.4.14', '5.4.12', '6.2.2'] as $supported) {
            self::assertSame(1, preg_match($pattern, $supported), $supported);
        }
        foreach (['3.10.12', '7.0.0'] as $unsupported) {
            self::assertSame(0, preg_match($pattern, $unsupported), $unsupported);
        }
    }

    public function testMismatchedAndPrereleaseTagsAreRejected(): void
    {
        $script = escapeshellarg(dirname(__DIR__, 2) . '/scripts/generate-update.php');
        foreach (['v999999.0.0', 'v1.2.3-rc1'] as $tag) {
            $output = [];
            exec(escapeshellarg(PHP_BINARY) . ' ' . $script . ' ' . escapeshellarg($tag) . ' 2>&1', $output, $status);
            self::assertNotSame(0, $status, $tag);
            self::assertNotEmpty($output, $tag);
        }
    }
}
