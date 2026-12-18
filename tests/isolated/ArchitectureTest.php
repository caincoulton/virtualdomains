<?php

declare(strict_types=1);

namespace VirtualDomains\Tests\Isolated;

use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use VirtualDomains\Tests\Fixture;

final class ArchitectureTest extends TestCase
{
    private const ALPHA = 'vd-alpha.ddev.site';
    private const BETA = 'vd-beta.ddev.site';
    private const MULTI = 'vd-multi.ddev.site';

    /** @return array{status: int, body: string, type: string, location: string} */
    private function request(string $host, string $path): array
    {
        self::assertContains($host, [self::ALPHA, self::BETA, self::MULTI]);
        $host = Fixture::host(match ($host) {
            self::ALPHA => 'alpha',
            self::BETA => 'beta',
            self::MULTI => 'multi',
        });
        $curl = curl_init('https://' . $host . $path);
        self::assertNotFalse($curl);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_USERAGENT => 'VirtualDomainsRegression/1.0',
        ]);
        $raw = curl_exec($curl);
        self::assertNotFalse($raw, 'Fixture request failed: ' . curl_error($curl));
        $headerSize = curl_getinfo($curl, CURLINFO_HEADER_SIZE);
        preg_match('/^location:\s*(\S+)/mi', substr($raw, 0, $headerSize), $location);

        return [
            'status' => curl_getinfo($curl, CURLINFO_RESPONSE_CODE),
            'body' => substr($raw, $headerSize),
            'type' => (string) curl_getinfo($curl, CURLINFO_CONTENT_TYPE),
            'location' => $location[1] ?? '',
        ];
    }

    /** @return array<string, array{string, string, string}> */
    public static function pages(): array
    {
        return [
            'single-language home' => [self::ALPHA, '/', 'Alpha Home Marker'],
            'second domain home' => [self::BETA, '/', 'Beta Home Marker'],
            'default-language home' => [self::MULTI, '/', 'English Home Marker'],
            'secondary-language home' => [self::MULTI, '/fr/', 'French Home Marker'],
            'container descendant' => [self::ALPHA, '/alpha-page.html', 'Alpha Page Marker'],
            'deep descendant' => [self::ALPHA, '/alpha-page/deep/leaf.html', 'Alpha Deep Marker'],
            'second-domain page' => [self::BETA, '/beta-page.html', 'Beta Page Marker'],
            'default-language page' => [self::MULTI, '/english-page.html', 'English Page Marker'],
            'secondary-language page' => [self::MULTI, '/fr/french-page.html', 'French Page Marker'],
            'menu alias' => [self::ALPHA, '/page-alias.html', 'Alpha Page Marker'],
        ];
    }

    #[DataProvider('pages')]
    public function testVisibleUrlsResolveToTheExpectedContent(string $host, string $path, string $marker): void
    {
        $response = $this->request($host, $path);
        self::assertSame(200, $response['status'], "$host$path");
        self::assertStringContainsString($marker, $response['body'], "$host$path");
    }

    public function testAnotherDomainsPageAndItemidAreRejected(): void
    {
        self::assertSame(404, $this->request(self::ALPHA, '/beta-page.html')['status']);
        self::assertSame(404, $this->request(self::ALPHA, '/?Itemid=212')['status']);
        self::assertSame(404, $this->request(self::BETA, '/?Itemid=204')['status']);
    }

    public function testLanguageRootsAreIsolated(): void
    {
        self::assertSame(404, $this->request(self::MULTI, '/fr/english-page.html')['status']);
    }

    public function testInternalMenuLinkResolvesAndCleanUrlWorks(): void
    {
        $response = $this->request(self::ALPHA, '/?Itemid=204');
        if (Fixture::joomlaMajor() === 4 && $response['status'] === 200) {
            self::assertStringContainsString('Alpha Page Marker', $response['body']);
        } else {
            self::assertContains($response['status'], [301, 302, 303]);
            self::assertSame('/alpha-page.html', parse_url($response['location'], PHP_URL_PATH));
        }
        $page = $this->request(self::ALPHA, '/alpha-page.html');
        self::assertSame(200, $page['status']);
        self::assertStringContainsString('Alpha Page Marker', $page['body']);
    }

    public function testInfrastructurePathsAreNotPublicRoutes(): void
    {
        self::assertSame(404, $this->request(self::ALPHA, '/alpha-root/alpha-container/alpha-page.html')['status']);
    }

    public function testContentAliasMatchingAnotherDomainsRootIsPreserved(): void
    {
        $home = $this->request(self::BETA, '/');
        self::assertSame(200, $home['status']);
        self::assertContains('/alpha-root.html', $this->links($home['body'], '//a[@href]'));
        $page = $this->request(self::BETA, '/alpha-root.html');
        self::assertSame(200, $page['status']);
        self::assertStringContainsString('Beta Page Marker', $page['body']);
    }

    public function testGeneratedMenuLinksAreCleanAndResolve(): void
    {
        $home = $this->request(self::ALPHA, '/');
        self::assertSame(200, $home['status']);
        $links = $this->links($home['body'], '//a[@href]');
        self::assertContains('/alpha-page.html', $links);
        self::assertContains('/alpha-page/deep/leaf.html', $links);
        self::assertNotContains('/home.html', $links);

        foreach ($links as $link) {
            $segments = explode('/', (string) parse_url($link, PHP_URL_PATH));
            self::assertEmpty(array_intersect($segments, ['alpha-root', 'alpha-container', 'global-root']), $link);
        }

        self::assertStringContainsString('Alpha Deep Marker', $this->request(self::ALPHA, '/alpha-page/deep/leaf.html')['body']);
    }

    public function testLanguageSwitcherProducesValidHomeLinks(): void
    {
        $english = $this->request(self::MULTI, '/');
        $french = $this->request(self::MULTI, '/fr/');
        self::assertSame(200, $english['status']);
        self::assertSame(200, $french['status']);

        $xpath = '//div[contains(concat(" ", normalize-space(@class), " "), " mod-languages ")]//a[@href]';
        $englishLinks = $this->links($english['body'], $xpath);
        $frenchLinks = $this->links($french['body'], $xpath);
        self::assertContains('/fr/', $englishLinks);
        self::assertNotContains('/fr.html', $englishLinks);
        $englishLink = Fixture::joomlaMajor() >= 6 ? '/' : '/en/';
        self::assertContains($englishLink, $frenchLinks);
        self::assertSame(200, $this->request(self::MULTI, '/fr/')['status']);
        $redirect = $this->request(self::MULTI, '/en/');
        self::assertContains($redirect['status'], [301, 302, 303]);
        self::assertSame('/', parse_url($redirect['location'], PHP_URL_PATH));
    }

    public function testMenusRenderForEachLanguage(): void
    {
        $english = $this->request(self::MULTI, '/');
        $french = $this->request(self::MULTI, '/fr/');
        self::assertStringContainsString('English menu', $english['body']);
        self::assertStringContainsString('/english-page.html', $english['body']);
        self::assertStringContainsString('French menu', $french['body']);
        self::assertStringContainsString('/fr/french-page.html', $french['body']);
    }

    public function testCategoryBlogLinksToAnArticle(): void
    {
        $blog = $this->request(self::ALPHA, '/blog.html');
        self::assertSame(200, $blog['status']);
        self::assertContains('/blog/blog-only.html', $this->links($blog['body'], '//a[@href]'));
        $article = $this->request(self::ALPHA, '/blog/blog-only.html');
        self::assertSame(200, $article['status']);
        self::assertStringContainsString('Blog Only Marker', $article['body']);
    }

    /** @return array<string, array{string, string}> */
    public static function globalDomains(): array
    {
        return [
            'alpha' => [self::ALPHA, ''],
            'beta' => [self::BETA, ''],
            'multilingual default' => [self::MULTI, ''],
            'multilingual secondary' => [self::MULTI, '/fr'],
        ];
    }

    #[DataProvider('globalDomains')]
    public function testGlobalChildrenAreAvailableOnEveryDomain(string $host, string $prefix): void
    {
        foreach (['/shared.html' => 'Global Resource Marker', '/shared-two.html' => 'Global Second Marker'] as $path => $marker) {
            $resource = $this->request($host, $prefix . $path);
            self::assertSame(200, $resource['status'], "$host$prefix$path");
            self::assertStringStartsWith('text/html', $resource['type']);
            self::assertStringContainsString($marker, $resource['body']);
        }
    }

    /** @return list<string> */
    private function links(string $html, string $query): array
    {
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            self::assertTrue($document->loadHTML($html));
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        $nodes = (new DOMXPath($document))->query($query);
        self::assertNotFalse($nodes);
        $links = [];
        foreach ($nodes as $node) {
            $links[] = $node->attributes->getNamedItem('href')->nodeValue;
        }

        return $links;
    }
}
