<?php

namespace SimpleCMP\WpSimpleCmp\Frontend;

use SimpleCMP\WpSimpleCmp\Service\LibraryMatcher;

class Rewriter
{
    private static bool $active = false;

    public static function startBufferingHeader(): void
    {
        if (self::$active) return;

        // Only pages for visitors. Not under WP-CLI either: a command that
        // deletes the plugin would leave the buffer callback without its
        // classes at shutdown.
        if (is_admin() || wp_doing_ajax() || wp_doing_cron() || (\defined('WP_CLI') && \WP_CLI)) {
            return;
        }

        // Blocking without a banner would leave visitors no way to consent.
        if (!LiveConfig::setting('simplecmp_enabled', false) && !Preview::active() && !Discover::active()) {
            return;
        }
        if (!LiveConfig::setting('simplecmp_universal_blocking_enabled', false)) {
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

        $allowlistStr = (string) LiveConfig::setting('simplecmp_universal_blocking_allowlist', '');
        $allowlist = array_filter(array_map('trim', explode("\n", str_replace("\r", '', $allowlistStr))));
        $blockStylesheets = (bool) LiveConfig::setting('simplecmp_universal_blocking_block_stylesheets', false);

        $siteHost = strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST));

        $allowedStylesheetHosts = LiveConfig::stylesheetHosts();
        $registryServices = LiveConfig::services();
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
            if (!$host || strtolower($host) === $siteHost || self::isAllowed($host, $allowlist)) continue;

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
            if (!$host || strtolower($host) === $siteHost || self::isAllowed($host, $allowlist)) continue;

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

        // Third-party <img>: tagged ones (data-name set by hand) and images
        // from a host of a registered service, e.g. a static map. `srcset`
        // would still load in the browser, and the engine restores only
        // `src` on consent — so it is taken out (kept in data-srcset).
        foreach (iterator_to_array($dom->getElementsByTagName('img')) as $el) {
            if ($el->hasAttribute('data-src') || $el->hasAttribute('data-no-rewrite')) continue;
            $src = $el->getAttribute('src');
            if (empty($src) || str_starts_with($src, 'data:') || $src === 'about:blank') continue;
            $host = wp_parse_url($src, PHP_URL_HOST);
            if (!$host || strtolower($host) === $siteHost || self::isAllowed($host, $allowlist)) continue;

            if (!$el->getAttribute('data-name')) {
                $resolution = self::resolveService($host, self::urlPath($src), $registryServices);
                if (!$resolution) continue;
                $el->setAttribute('data-name', $resolution['service_id']);
            }
            $el->setAttribute('data-src', $src);
            $el->setAttribute('data-blocked-source', $host);
            // No src at all: `about:blank` is no image URL and browsers
            // log a failed request for it.
            $el->removeAttribute('src');
            if ($el->hasAttribute('srcset')) {
                $el->setAttribute('data-srcset', $el->getAttribute('srcset'));
                $el->removeAttribute('srcset');
            }
            if ($discover) {
                Discover::recordBlocked('image', $src, $host);
            }
        }

        // Resource hints (preconnect, dns-prefetch, preload, …) to a
        // service host open a connection before consent; neutralised like
        // in the TYPO3 extension. Stylesheets, icons and canonical links are
        // not touched here.
        foreach (iterator_to_array($dom->getElementsByTagName('link')) as $el) {
            $rels = preg_split('/\s+/', strtolower(trim($el->getAttribute('rel')))) ?: [];
            if (array_intersect($rels, ['preconnect', 'dns-prefetch', 'preload', 'prefetch', 'modulepreload', 'prerender']) === []) continue;
            if ($el->hasAttribute('data-name') || $el->hasAttribute('data-href') || $el->hasAttribute('data-no-rewrite')) continue;
            $href = $el->getAttribute('href');
            if (empty($href)) continue;
            // dns-prefetch/preconnect hrefs are often protocol-relative ("//host").
            $host = wp_parse_url(str_starts_with($href, '//') ? 'https:' . $href : $href, PHP_URL_HOST);
            if (!$host || strtolower($host) === $siteHost || self::isAllowed($host, $allowlist)) continue;

            $resolution = self::resolveService($host, self::urlPath($href), $registryServices);
            if (!$resolution) continue;

            // The engine restores a <link> from data-href on consent.
            $el->setAttribute('data-name', $resolution['service_id']);
            $el->setAttribute('data-href', $href);
            $el->setAttribute('data-blocked-source', $host);
            $el->removeAttribute('href');
            if ($discover) {
                Discover::recordBlocked('link', $href, $host);
            }
        }

        // Rewrite third-party <link rel="stylesheet"> (opt-in)
        if ($blockStylesheets) {
            foreach (iterator_to_array($dom->getElementsByTagName('link')) as $el) {
                if ($el->getAttribute('rel') !== 'stylesheet') continue;
                $href = $el->getAttribute('href');
                if (empty($href) || $el->hasAttribute('data-href') || $el->hasAttribute('data-no-rewrite')) continue;
                $host = wp_parse_url($href, PHP_URL_HOST);
                if (!$host || strtolower($host) === $siteHost || self::isAllowed($host, $allowlist)) continue;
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
        $host = strtolower($host);
        foreach ($allowlist as $allowed) {
            $allowed = strtolower(trim($allowed));
            if ($allowed === '') continue;
            if ($host === $allowed) return true;
            // "*.example.com" covers example.com and its subdomains — but not
            // "evilexample.com", hence the dot.
            if (str_starts_with($allowed, '*.')) {
                $base = substr($allowed, 2);
                if ($host === $base || str_ends_with($host, '.' . $base)) return true;
            }
        }
        return false;
    }
}
