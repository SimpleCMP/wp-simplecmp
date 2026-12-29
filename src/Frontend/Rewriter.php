<?php

namespace SimpleCMP\WpSimpleCmp\Frontend;

use SimpleCMP\WpSimpleCmp\Service\EffectiveSettingsResolver;
use SimpleCMP\WpSimpleCmp\Service\LibraryMatcher;
use SimpleCMP\WpSimpleCmp\Database\Repositories\AllowedStylesheetHostRepository;
use SimpleCMP\WpSimpleCmp\Database\Repositories\ServiceRepository;

class Rewriter
{
    private static bool $active = false;

    public static function startBufferingHeader(): void
    {
        if (self::$active) return;

        if (is_admin() || wp_doing_ajax() || wp_doing_cron()) {
            return;
        }

        $resolver = new EffectiveSettingsResolver();
        if (!$resolver->get('simplecmp_universal_blocking_enabled', false)) {
            return;
        }

        self::$active = true;
        ob_start([self::class, 'rewriteCallback']);
    }

    public static function rewriteCallback(string $buffer): string
    {
        return self::rewrite($buffer);
    }

    public static function rewrite(string $buffer): string
    {
        $startTime = microtime(true);

        if (!preg_match('#<html|<body#i', $buffer)) {
            return $buffer;
        }

        $resolver = new EffectiveSettingsResolver();
        $allowlistStr = $resolver->get('simplecmp_universal_blocking_allowlist', '');
        $allowlist = array_filter(array_map('trim', explode("\n", str_replace("\r", '', $allowlistStr))));
        $blockStylesheets = $resolver->get('simplecmp_universal_blocking_block_stylesheets', false);

        $siteHost = wp_parse_url(home_url(), PHP_URL_HOST);

        global $wpdb;
        $stylesheetRepo = new AllowedStylesheetHostRepository($wpdb);
        $allowedStylesheetHosts = array_map(fn($row) => $row->host, $stylesheetRepo->findBySource('default'));

        $serviceRepo = new ServiceRepository($wpdb);
        $registryServices = $serviceRepo->findAll();
        $discover = Discover::active();

        [$masked, $rawTextBodies] = self::maskRawTextElements($buffer);

        $dom = new \DOMDocument();
        $internalErrors = libxml_use_internal_errors(true);

        // Without an encoding hint libxml's HTML parser reads the buffer as
        // ISO-8859-1 and every umlaut reaches the browser as mojibake.
        $doc = $dom->loadHTML(
            '<?xml encoding="utf-8"?>' . $masked,
            LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT
        );
        libxml_clear_errors();
        libxml_use_internal_errors($internalErrors);

        if (!$doc) return $buffer;

        // Rewrite third-party <script src="..."> → type="text/plain" + data-name + data-src
        foreach (iterator_to_array($dom->getElementsByTagName('script')) as $el) {
            $src = $el->getAttribute('src');
            if (empty($src) || $el->hasAttribute('data-name') || $el->hasAttribute('data-no-rewrite')) continue;
            $host = wp_parse_url($src, PHP_URL_HOST);
            if (!$host || $host === $siteHost || self::isAllowed($host, $allowlist)) continue;

            $resolution = self::resolveService($host, self::urlPath($src), $registryServices);
            if (!$resolution) continue;

            $el->setAttribute('data-name', $resolution['service_id']);
            $el->setAttribute('data-src', $src);
            $el->setAttribute('data-blocked-source', $host);
            $el->setAttribute('type', 'text/plain');
            $el->removeAttribute('src');
            if ($discover) {
                Discover::recordBlocked('script', $src, $host);
            }
        }

        // Rewrite third-party <iframe src="..."> → src="about:blank" + data-name + data-src
        foreach (iterator_to_array($dom->getElementsByTagName('iframe')) as $el) {
            $src = $el->getAttribute('src');
            if (empty($src) || $src === 'about:blank' || $el->hasAttribute('data-name') || $el->hasAttribute('data-no-rewrite')) continue;
            $host = wp_parse_url($src, PHP_URL_HOST);
            if (!$host || $host === $siteHost || self::isAllowed($host, $allowlist)) continue;

            $resolution = self::resolveService($host, self::urlPath($src), $registryServices);
            if (!$resolution) continue;

            $el->setAttribute('data-name', $resolution['service_id']);
            $el->setAttribute('data-src', $src);
            $el->setAttribute('data-blocked-source', $host);
            $el->setAttribute('src', 'about:blank');
            if ($discover) {
                Discover::recordBlocked('iframe', $src, $host);
            }
        }

        // Rewrite tagged <img data-name="..."> images
        foreach (iterator_to_array($dom->getElementsByTagName('img')) as $el) {
            $dataName = $el->getAttribute('data-name');
            if (!$dataName || $el->hasAttribute('data-src')) continue;
            $src = $el->getAttribute('src');
            if (empty($src) || $src === 'about:blank') continue;
            $host = wp_parse_url($src, PHP_URL_HOST);
            if (!$host || $host === $siteHost || self::isAllowed($host, $allowlist)) continue;

            $el->setAttribute('data-src', $src);
            $el->setAttribute('data-blocked-source', $host);
            $el->setAttribute('src', 'about:blank');
        }

        // Rewrite third-party <link rel="stylesheet"> (opt-in)
        if ($blockStylesheets) {
            foreach (iterator_to_array($dom->getElementsByTagName('link')) as $el) {
                if ($el->getAttribute('rel') !== 'stylesheet') continue;
                $href = $el->getAttribute('href');
                if (empty($href) || $el->hasAttribute('data-href') || $el->hasAttribute('data-no-rewrite')) continue;
                $host = wp_parse_url($href, PHP_URL_HOST);
                if (!$host || $host === $siteHost || self::isAllowed($host, $allowlist)) continue;
                if (in_array($host, $allowedStylesheetHosts, true)) continue;

                $resolution = self::resolveService($host, self::urlPath($href), $registryServices);
                if (!$resolution) continue;

                $el->setAttribute('data-name', $resolution['service_id']);
                $el->setAttribute('data-href', $href);
                $el->setAttribute('data-blocked-source', $host);
                $el->removeAttribute('href');
                if ($discover) {
                    Discover::recordBlocked('link', $href, $host);
                }
            }
        }

        // Strip our encoding hint. libxml >= 2.14 parses the PI as a bogus
        // comment and serializes it as `<!--?xml …?-->`, so match both.
        // Limit 1, not anchored: with an xml-PI of its own in the input,
        // saveHTML emits the DOCTYPE first and our PI further in.
        $result = (string) $dom->saveHTML();
        $result = preg_replace('/<(?:\?xml encoding="utf-8"\?|!--\?xml encoding="utf-8"\?--)>\s*/', '', $result, 1) ?? $result;
        $result = strtr($result, $rawTextBodies);

        $duration = (int) ((microtime(true) - $startTime) * 1000);
        @header("Server-Timing: rewriter;dur={$duration}", false);

        return $result;
    }

    /**
     * Replace the body of every inline `<script>` and `<style>` with a
     * placeholder token; rewrite() puts the bodies back verbatim.
     *
     * libxml's HTML4 parser (< 2.14) treats any "</" + letter inside
     * <script> as a stray end tag and drops it, which breaks JSON-LD and
     * script templates. saveHTML() serializes non-ASCII characters as
     * entities, which a browser does not decode inside raw-text elements
     * (icon-font glyphs in `content:"\f10d"`, umlauts in JS strings). The
     * rewriter never touches either body, so both stay out of the parser's
     * reach. Attributes stay in place, so `<script src>` gating still works.
     *
     * HTML comments are matched first and left alone, so a commented-out
     * `<script>` cannot pair with the end tag of a real one.
     *
     * @return array{0: string, 1: array<string, string>}
     */
    private static function maskRawTextElements(string $html): array
    {
        $bodies = [];
        $prefix = 'simplecmp-raw-text-' . bin2hex(random_bytes(8)) . '-';
        $masked = preg_replace_callback(
            '#<!--.*?-->|(<(script|style)\b[^>]*>)(.*?)(</\2\s*>)#is',
            static function (array $m) use (&$bodies, $prefix): string {
                if (!isset($m[3]) || $m[3] === '') {
                    return $m[0];
                }
                $token = $prefix . count($bodies);
                $bodies[$token] = $m[3];
                return $m[1] . $token . $m[4];
            },
            $html
        );
        if ($masked === null) {
            // PCRE limit on a huge page: parse unmasked rather than fail.
            return [$html, []];
        }
        return [$masked, $bodies];
    }

    /**
     * Service name for the data-name attribute of a blocked element.
     *
     * Registry before library. Within each, a path-scoped origin
     * (`www.google.com/maps/`) beats a host-only one (`*.google.com`), so
     * a Maps embed is attributed to Google Maps and not to Google.
     */
    private static function resolveService(string $host, ?string $path, array $registryServices): ?array
    {
        $best = null;
        $bestRank = LibraryMatcher::NONE;
        foreach ($registryServices as $service) {
            $rank = LibraryMatcher::rank($host, $path, json_decode($service->origins ?? '[]', true) ?: []);
            if ($rank > $bestRank) {
                $bestRank = $rank;
                $best = ['service_id' => $service->service_id, 'name' => $service->name, 'source' => $host];
                if ($rank === LibraryMatcher::PATH) {
                    return $best;
                }
            }
        }
        if ($best !== null) {
            return $best;
        }

        $library = new \SimpleCMP\WpSimpleCmp\Library\ServicesLibrary();
        foreach ($library->all() as $entry) {
            $serviceId = $entry['service_id'] ?? null;
            if (!$serviceId) continue;
            $matches = $entry['matches'] ?? [];
            $rank = LibraryMatcher::rank($host, $path, array_merge($matches['origins'] ?? [], $matches['aliasOrigins'] ?? []));
            if ($rank > $bestRank) {
                $bestRank = $rank;
                $best = ['service_id' => $serviceId, 'name' => $entry['name'] ?? $serviceId, 'source' => $host];
                if ($rank === LibraryMatcher::PATH) {
                    return $best;
                }
            }
        }
        if ($best !== null) {
            return $best;
        }

        // No match — use hostname-derived identifier with auto- prefix
        $name = 'auto-' . str_replace('.', '-', preg_replace('/[^a-zA-Z0-9.-]/', '', $host));
        return [
            'service_id' => $name,
            'name' => $name,
            'source' => $host,
        ];
    }

    private static function urlPath(string $url): ?string
    {
        $path = wp_parse_url($url, PHP_URL_PATH);
        return is_string($path) ? $path : null;
    }

    private static function isAllowed(string $host, array $allowlist): bool
    {
        foreach ($allowlist as $allowed) {
            $allowed = trim($allowed);
            if (empty($allowed)) continue;
            if ($host === $allowed) return true;
            if (str_starts_with($allowed, '*.')) {
                if (str_ends_with($host, substr($allowed, 2))) return true;
            }
        }
        return false;
    }
}
