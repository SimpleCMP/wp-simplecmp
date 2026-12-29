<?php

namespace SimpleCMP\WpSimpleCmp\Frontend;

use SimpleCMP\WpSimpleCmp\Database\Repositories\DetectionRepository;
use SimpleCMP\WpSimpleCmp\Service\DetectionSanitizer;

/**
 * "Discover trackers" sweep (SimpleCMP → Detections → Discover Trackers).
 *
 * The admin page loads the site's pages one by one in a hidden iframe with
 * `?simplecmp_discover=1`. For a logged-in administrator such a request
 *
 * - records every element the Rewriter blocks as a detection, server side
 *   — blocked scripts/iframes carry only `data-src`, so the browser
 *   recorder never sees them;
 * - reports cookies and requests from the browser through this site's
 *   own webhook, even when no bridge URL is configured, with sampling and
 *   de-duplication off (the bundle does that for `simplecmp_discover=1`).
 *
 * Visitors cannot trigger either: the capability check runs on the
 * request's own login cookie.
 */
final class Discover
{
    public const PARAM = 'simplecmp_discover';

    /** @var array<string, true> */
    private static array $recorded = [];

    public static function active(): bool
    {
        return isset($_GET[self::PARAM]) && $_GET[self::PARAM] === '1'
            && function_exists('current_user_can') && current_user_can('manage_options');
    }

    /** Detection source for this site (same as the bridge envelope's). */
    public static function source(): string
    {
        $resolver = new \SimpleCMP\WpSimpleCmp\Service\EffectiveSettingsResolver();
        return Assets::bridgeSource((string) ($resolver->get('simplecmp_storage_name', 'simplecmp-default') ?: 'simplecmp-default'));
    }

    /** Records one element the Rewriter blocked. */
    public static function recordBlocked(string $kind, string $url, string $host): void
    {
        $identifier = DetectionSanitizer::identifier($kind, $url, $host);
        if ($identifier === null || isset(self::$recorded[$kind . ':' . $identifier])) {
            return;
        }
        self::$recorded[$kind . ':' . $identifier] = true;

        $scheme = is_ssl() ? 'https://' : 'http://';
        $page = DetectionSanitizer::stripQuery($scheme . ($_SERVER['HTTP_HOST'] ?? '') . ($_SERVER['REQUEST_URI'] ?? '/'));

        global $wpdb;
        (new DetectionRepository($wpdb))->upsert([
            'source' => DetectionSanitizer::fit(self::source(), 100),
            'kind' => $kind,
            'identifier' => DetectionSanitizer::fit($identifier, 500),
            'origin' => DetectionSanitizer::fit($host, 255),
            'page_url' => DetectionSanitizer::fit($page, 500),
            'first_seen_on' => DetectionSanitizer::fit((string) wp_parse_url((string) $page, PHP_URL_PATH), 500),
            'payload' => wp_json_encode(['via' => 'discover', 'kind' => $kind, 'identifier' => $identifier, 'origin' => $host]),
        ]);
    }

    /**
     * Pages to sweep: front page, then published pages and posts of public
     * post types, newest first.
     *
     * @return list<string>
     */
    public static function urls(int $limit = 200): array
    {
        $urls = [home_url('/')];
        $types = array_values(array_diff(get_post_types(['public' => true]), ['attachment']));
        $ids = get_posts([
            'post_type' => $types,
            'post_status' => 'publish',
            'has_password' => false,
            'numberposts' => $limit,
            'orderby' => 'modified',
            'fields' => 'ids',
            'suppress_filters' => false,
        ]);
        foreach ($ids as $id) {
            $url = get_permalink($id);
            if (is_string($url) && $url !== '') {
                $urls[] = $url;
            }
        }
        return array_values(array_unique($urls));
    }
}
