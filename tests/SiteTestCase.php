<?php

declare(strict_types=1);

namespace VirtualDomains\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Black-box HTTP helpers for a running Joomla install with Virtual Domains.
 * Tests assert behaviour only, never internal classes.
 */
abstract class SiteTestCase extends TestCase
{
    /** @var array<string, array{status:int,body:string,location:string,type:string}> */
    private static array $cache = [];

    protected static function env(string $name): string
    {
        $value = getenv($name);

        if ($value === false || $value === '') {
            self::markTestSkipped("Missing environment value $name");
        }

        return $value;
    }

    /**
     * @return array{status:int,body:string,location:string,type:string}
     */
    protected static function get(string $host, string $path): array
    {
        $key = $host . $path;

        if (isset(self::$cache[$key])) {
            return self::$cache[$key];
        }

        $ch = curl_init('https://' . $host . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT        => 90,
            CURLOPT_HEADER         => true,
        ]);

        $raw = curl_exec($ch);

        if ($raw === false) {
            throw new \RuntimeException('Request failed for https://' . $host . $path . ': ' . curl_error($ch));
        }

        $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $headers    = substr($raw, 0, $headerSize);

        preg_match('/^location:\s*(\S+)/mi', $headers, $location);

        return self::$cache[$key] = [
            'status'   => (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE),
            'body'     => substr($raw, $headerSize),
            'location' => $location[1] ?? '',
            'type'     => (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE),
        ];
    }

    /**
     * Follow redirects and return the final response.
     *
     * @return array{status:int,body:string,location:string,type:string}
     */
    protected static function getFollowing(string $host, string $path): array
    {
        for ($i = 0; $i < 5; $i++) {
            $response = self::get($host, $path);

            if ($response['status'] < 300 || $response['status'] >= 400 || $response['location'] === '') {
                return $response;
            }

            $target = parse_url($response['location']);
            $host   = $target['host'] ?? $host;
            $path   = ($target['path'] ?? '/') . (isset($target['query']) ? '?' . $target['query'] : '');
        }

        return $response;
    }

    /**
     * Internal, human-facing links from a page (no assets, components or anchors).
     *
     * @return string[]
     */
    protected static function internalLinks(string $html): array
    {
        preg_match_all('/<a\s[^>]*href="([^"#]*)"/i', $html, $matches);

        $links = [];

        foreach ($matches[1] as $href) {
            $href = html_entity_decode($href);

            if (preg_match('#^(https?:)?//#', $href)) {
                if (!str_contains($href, '.ddev.site')) {
                    continue;
                }
            }

            $path = (string) parse_url($href, PHP_URL_PATH);

            if (
                $path === ''
                || $path[0] !== '/'
                || str_contains($href, '?')
                || str_contains($path, '/component/')
                || preg_match('#\.(css|js|png|jpe?g|gif|svg|ico|pdf|xml|webp)$#i', $path)
            ) {
                continue;
            }

            $links[$path] = $path;
        }

        return array_values($links);
    }

    /**
     * Pick a stable sample of pages that are not home links.
     *
     * @return string[]
     */
    protected static function samplePages(string $host, int $limit = 6): array
    {
        $home  = self::get($host, '/');
        $pages = array_values(array_filter(
            self::internalLinks($home['body']),
            static fn (string $p): bool => !in_array($p, ['/', '/home.html'], true)
                && substr_count($p, '/') <= 3
        ));

        sort($pages);

        return array_slice($pages, 0, $limit);
    }

    /** @return string[] */
    protected static function aliases(string $name): array
    {
        return array_filter(array_map('trim', explode(',', self::env($name))));
    }

    /** @return string[] */
    protected static function segments(string $path): array
    {
        return array_values(array_filter(explode('/', preg_replace('#\.html$#', '', $path))));
    }
}
