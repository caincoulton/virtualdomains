<?php

declare(strict_types=1);

namespace VirtualDomains\Tests;

use PHPUnit\Framework\Attributes\Group;

/**
 * Architectural rules for Virtual Domains, asserted over HTTP against a running
 * dev site. Hosts, aliases and global-page details are supplied via VD_* environment variables.
 */
final class ArchitectureInvariantsTest extends SiteTestCase
{
    // ---- SITE BOUNDARIES -------------------------------------------------

    #[Group('critical'), Group('boundaries')]
    public function testOwnPagesAreAccessible(): void
    {
        $host = self::env('VD_SINGLE_HOST');

        foreach (self::samplePages($host) as $page) {
            $this->assertSame(200, self::get($host, $page)['status'], "$host$page");
        }
    }

    #[Group('critical'), Group('boundaries')]
    public function testPagesOfAnotherDomainReturn404(): void
    {
        $single = self::env('VD_SINGLE_HOST');
        $other  = self::env('VD_OTHER_HOST');

        $ownPaths = self::internalLinks(self::get($single, '/')['body']);
        $checked  = 0;

        foreach (self::samplePages($other, 8) as $page) {
            if (in_array($page, $ownPaths, true)) {
                continue;
            }

            $this->assertNotSame(200, self::get($single, $page)['status'], "$single$page leaked from $other");
            $checked++;
        }

        $this->assertGreaterThan(0, $checked, 'No cross-site pages to compare');
    }

    #[Group('critical'), Group('boundaries')]
    public function testSecondaryLanguagePagesAreInsideTheBoundary(): void
    {
        $host   = self::env('VD_MULTI_HOST');
        $prefix = '/' . self::env('VD_SECONDARY_PREFIX');

        $links = array_values(array_filter(
            self::internalLinks(self::get($host, $prefix . '/')['body']),
            static fn (string $p): bool => str_starts_with($p, $prefix . '/') && $p !== $prefix . '/'
        ));

        $this->assertNotEmpty($links);

        // Shallow pages avoid component-level 404s from missing content records
        usort($links, static fn (string $a, string $b): int => substr_count($a, '/') <=> substr_count($b, '/'));

        foreach (array_slice($links, 0, 5) as $page) {
            $this->assertSame(200, self::get($host, $page)['status'], $page);
        }
    }

    // ---- GLOBAL RESOURCES ------------------------------------------------

    #[Group('critical'), Group('global')]
    public function testGlobalPageWorksOnEverySite(): void
    {
        foreach (['VD_SINGLE_HOST', 'VD_OTHER_HOST', 'VD_MULTI_HOST'] as $name) {
            $host = self::env($name);
            $r    = self::get($host, self::env('VD_GLOBAL_PATH'));
            $this->assertSame(200, $r['status'], "Global page missing on $host");
            $this->assertStringContainsString(self::env('VD_GLOBAL_MARKER'), $r['body']);
        }
    }

    #[Group('important'), Group('global')]
    public function testGlobalRoutesWorkUnderSecondaryLanguagePrefix(): void
    {
        $host   = self::env('VD_MULTI_HOST');
        $prefix = '/' . self::env('VD_SECONDARY_PREFIX');

        $response = self::get($host, $prefix . self::env('VD_GLOBAL_PATH'));
        $this->assertSame(200, $response['status']);
        $this->assertStringContainsString(self::env('VD_GLOBAL_MARKER'), $response['body']);
    }

    // ---- ROUTING ---------------------------------------------------------

    #[Group('critical'), Group('routing')]
    public function testEveryLinkOnAPageResolves(): void
    {
        foreach (['VD_SINGLE_HOST', 'VD_MULTI_HOST'] as $name) {
            $host  = self::env($name);
            $links = array_slice(self::internalLinks(self::get($host, '/')['body']), 0, 25);

            $this->assertNotEmpty($links);

            foreach ($links as $link) {
                $this->assertSame(200, self::getFollowing($host, $link)['status'], "Broken link on $host: $link");
            }
        }
    }

    #[Group('important'), Group('routing')]
    public function testUnknownChildSegmentReturns404(): void
    {
        $host = self::env('VD_SINGLE_HOST');
        $page = self::samplePages($host, 1)[0];
        $base = preg_replace('#\.html$#', '', $page);

        $this->assertSame(404, self::get($host, $base . '/does-not-exist-xyz.html')['status']);
    }

    // ---- INFRASTRUCTURE NODES --------------------------------------------

    #[Group('critical'), Group('infrastructure')]
    public function testGeneratedLinksNeverContainInfrastructureAliases(): void
    {
        $forbidden = array_merge(
            self::aliases('VD_MULTI_ROOT_ALIASES'),
            [self::env('VD_SINGLE_ROOT_ALIAS'), self::env('VD_OTHER_ROOT_ALIAS')],
            self::aliases('VD_INFRASTRUCTURE_ALIASES')
        );

        $pages = [
            [self::env('VD_SINGLE_HOST'), '/'],
            [self::env('VD_OTHER_HOST'), '/'],
            [self::env('VD_MULTI_HOST'), '/'],
            [self::env('VD_MULTI_HOST'), '/' . self::env('VD_SECONDARY_PREFIX') . '/'],
        ];

        foreach ($pages as [$host, $path]) {
            foreach (self::internalLinks(self::get($host, $path)['body']) as $link) {
                $this->assertSame(
                    [],
                    array_values(array_intersect(self::segments($link), $forbidden)),
                    "Infrastructure alias exposed on $host$path: $link"
                );
            }
        }
    }

    #[Group('critical'), Group('infrastructure')]
    public function testInfrastructureUrlsAreNotPubliclyRoutable(): void
    {
        $rootAlias = self::env('VD_SINGLE_ROOT_ALIAS');
        $host      = self::env('VD_SINGLE_HOST');

        $this->assertSame(404, self::get($host, "/$rootAlias.html")['status']);
        $this->assertSame(
            404,
            self::get($host, "/$rootAlias/home.html")['status'],
            'Root alias path must not duplicate the home page'
        );
    }

    // ---- MULTILINGUAL ----------------------------------------------------

    #[Group('critical'), Group('multilingual')]
    public function testDefaultLanguageHomeResolvesWithoutPrefix(): void
    {
        $this->assertSame(200, self::get(self::env('VD_MULTI_HOST'), '/')['status']);
    }

    #[Group('critical'), Group('multilingual')]
    public function testSecondaryLanguageHomeUsesPrefixAndSlash(): void
    {
        $prefix = self::env('VD_SECONDARY_PREFIX');
        $r      = self::get(self::env('VD_MULTI_HOST'), "/$prefix/");

        $this->assertSame(200, $r['status']);
        $this->assertMatchesRegularExpression('/<html[^>]*\blang="' . preg_quote($prefix, '/') . '/', $r['body']);
    }

    #[Group('critical'), Group('multilingual')]
    public function testSwitcherOffersEveryLanguageOnTheDefaultHome(): void
    {
        $prefix = self::env('VD_SECONDARY_PREFIX');

        $this->assertContains(
            "/$prefix/",
            self::internalLinks(self::get(self::env('VD_MULTI_HOST'), '/')['body']),
            'Secondary language missing from the switcher on the default-language home'
        );
    }

    #[Group('critical'), Group('multilingual')]
    public function testSwitcherLinksNeverUseFileStyleHomeUrls(): void
    {
        $host   = self::env('VD_MULTI_HOST');
        $prefix = self::env('VD_SECONDARY_PREFIX');

        foreach (['/', "/$prefix/"] as $page) {
            $this->assertNotContains("/$prefix.html", self::internalLinks(self::get($host, $page)['body']), "Bad home URL on $page");
        }
    }

    #[Group('critical'), Group('multilingual')]
    public function testSwitcherTargetsResolve(): void
    {
        $host   = self::env('VD_MULTI_HOST');
        $prefix = self::env('VD_SECONDARY_PREFIX');

        foreach (['/', "/$prefix/"] as $target) {
            $this->assertSame(200, self::getFollowing($host, $target)['status'], $target);
        }
    }

    #[Group('critical'), Group('multilingual')]
    public function testMenusRenderForEachLanguage(): void
    {
        $host   = self::env('VD_MULTI_HOST');
        $prefix = '/' . self::env('VD_SECONDARY_PREFIX');

        $default   = self::internalLinks(self::get($host, '/')['body']);
        $secondary = self::internalLinks(self::get($host, $prefix . '/')['body']);

        $this->assertGreaterThan(5, count($default), 'Default language menus missing');
        $this->assertGreaterThan(
            5,
            count(array_filter($secondary, static fn (string $l): bool => str_starts_with($l, $prefix . '/'))),
            'Secondary language menus missing'
        );
    }

    #[Group('important'), Group('multilingual')]
    public function testLanguageContentIsIsolated(): void
    {
        $host    = self::env('VD_MULTI_HOST');
        $prefix  = '/' . self::env('VD_SECONDARY_PREFIX');
        $english = array_values(array_filter(
            self::internalLinks(self::get($host, '/')['body']),
            static fn (string $l): bool => !str_starts_with($l, $prefix) && substr_count($l, '/') > 1
        ));

        $this->assertNotEmpty($english);
        $this->assertSame(404, self::get($host, $prefix . $english[0])['status']);
    }

    // ---- HOMEPAGES -------------------------------------------------------

    #[Group('critical'), Group('homepages'), Group('single-language')]
    public function testSingleLanguageDomainHomeResolves(): void
    {
        foreach (['VD_SINGLE_HOST', 'VD_OTHER_HOST'] as $name) {
            $this->assertSame(200, self::get(self::env($name), '/')['status'], $name);
        }
    }

    #[Group('critical'), Group('homepages')]
    public function testHomeLinksAreCleanRoots(): void
    {
        foreach (['VD_SINGLE_HOST', 'VD_OTHER_HOST', 'VD_MULTI_HOST'] as $name) {
            $host = self::env($name);

            $this->assertNotContains(
                '/home.html',
                self::internalLinks(self::get($host, '/')['body']),
                "Home generated a page-style URL on $host"
            );
        }
    }

    // ---- CONTENT ROUTING -------------------------------------------------

    #[Group('critical'), Group('content')]
    public function testNestedContentRoutesResolve(): void
    {
        $host = self::env('VD_SINGLE_HOST');
        $deep = array_values(array_filter(
            self::internalLinks(self::get($host, '/')['body']),
            static fn (string $p): bool => substr_count($p, '/') >= 3
        ));

        $this->assertNotEmpty($deep, 'No nested links on the home page');

        foreach (array_slice($deep, 0, 5) as $link) {
            $this->assertSame(200, self::get($host, $link)['status'], $link);
        }
    }
}
