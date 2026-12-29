<?php

namespace SimpleCMP\WpSimpleCmp\Service;

/**
 * Matches hosts, paths and cookie names against the `origins` and
 * `cookies` matchers of the services library and the registry.
 *
 * Origins may carry a path prefix (`www.google.com/maps/`) since
 * services-library 2026-10: one host can serve several services (Maps
 * embed and reCAPTCHA on www.google.com). A path-scoped matcher is more
 * specific than a host matcher and wins over it — see rank(). Mirrors
 * OriginMatcher/HostMatcher of t3-simplecmp, with WordPress's existing
 * host leniency (leading `www.` ignored, subdomains of a plain host match).
 *
 * Cookies may be a plain name, a `/regex/` or `{name, requireOrigin}`
 * (the origin condition can only be checked in the browser).
 */
final class LibraryMatcher
{
    public const NONE = 0;
    public const HOST = 1;
    public const PATH = 2;

    /**
     * How specifically $origins match: PATH (a path-scoped matcher),
     * HOST (a host-only matcher) or NONE. With an unknown path a
     * path-scoped matcher counts as a host match.
     */
    public static function rank(string $host, ?string $path, array $origins): int
    {
        $best = self::NONE;
        foreach ($origins as $origin) {
            if (!is_string($origin) || $origin === '') {
                continue;
            }
            [$hostPattern, $pathPrefix] = self::split($origin);
            if (!self::hostMatches($host, $hostPattern)) {
                continue;
            }
            if ($pathPrefix === null || $path === null) {
                $best = max($best, self::HOST);
                continue;
            }
            if (self::pathMatches($path, $pathPrefix)) {
                return self::PATH;
            }
        }
        return $best;
    }

    public static function originMatches(string $host, ?string $path, array $origins): bool
    {
        return self::rank($host, $path, $origins) !== self::NONE;
    }

    /**
     * Host and path of a detection identifier: a URL, or a bare host.
     *
     * @return array{0: string, 1: ?string}
     */
    public static function hostAndPath(string $identifier, ?string $origin = null): array
    {
        // `origin` is a host for bundle-0.5 detections, a URL in older rows.
        if ($origin !== null && str_contains($origin, '://')) {
            $origin = wp_parse_url($origin, PHP_URL_HOST) ?: null;
        }
        $host = wp_parse_url($identifier, PHP_URL_HOST);
        if (is_string($host) && $host !== '') {
            $path = wp_parse_url($identifier, PHP_URL_PATH);
            return [strtolower($origin ?: $host), is_string($path) ? $path : null];
        }
        return [strtolower($origin ?: $identifier), null];
    }

    public static function cookieMatches(string $cookieName, array $matchers): bool
    {
        foreach ($matchers as $matcher) {
            if (is_string($matcher) && self::cookieNameMatches($cookieName, $matcher)) {
                return true;
            }
            if (is_array($matcher) && isset($matcher['name']) && is_string($matcher['name'])
                && self::cookieNameMatches($cookieName, $matcher['name'])
            ) {
                return true;
            }
        }
        return false;
    }

    /** @return array{0: string, 1: ?string} host pattern and path prefix */
    public static function split(string $origin): array
    {
        $slash = strpos($origin, '/');
        if ($slash === false) {
            return [$origin, null];
        }
        $prefix = substr($origin, $slash);
        return [substr($origin, 0, $slash), $prefix === '/' ? null : $prefix];
    }

    public static function hostMatches(string $host, string $hostPattern): bool
    {
        $host = (string) preg_replace('/^www\./', '', strtolower($host));
        $hostPattern = strtolower($hostPattern);

        if (str_starts_with($hostPattern, '*.')) {
            $apex = (string) preg_replace('/^www\./', '', substr($hostPattern, 2));
            return $host === $apex || str_ends_with($host, '.' . $apex);
        }
        $hostPattern = (string) preg_replace('/^www\./', '', $hostPattern);
        return $host === $hostPattern || str_ends_with($host, '.' . $hostPattern);
    }

    public static function pathMatches(string $path, string $pathPrefix): bool
    {
        if ($path === '' || $path[0] !== '/') {
            $path = '/' . $path;
        }
        if (str_starts_with($path, $pathPrefix)) {
            return true;
        }
        return str_ends_with($pathPrefix, '/') && $path === rtrim($pathPrefix, '/');
    }

    private static function cookieNameMatches(string $cookieName, string $matcher): bool
    {
        if (strlen($matcher) >= 2 && $matcher[0] === '/' && $matcher[-1] === '/') {
            return @preg_match('/' . substr($matcher, 1, -1) . '/', $cookieName) === 1;
        }
        return $matcher === $cookieName;
    }
}
