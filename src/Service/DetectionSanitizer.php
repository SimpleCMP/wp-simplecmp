<?php

namespace SimpleCMP\WpSimpleCmp\Service;

/**
 * Strips visitor-identifying data from CMS-bridge detections before they
 * are stored. Port of t3-simplecmp's DetectionSanitizer (14.0.11).
 *
 * Newer bundles strip the same data in the browser, but the receiver must
 * not rely on it: cached pages and other integrations keep sending the old
 * shape. Resource URLs carry tracking ids in their query string (Bing
 * `mid`/`msclkid`, GA `cid`), referrers carry campaign click ids (`gclid`,
 * `utm_*`), and software on the visitor's device injects resources with
 * per-install ids (`moz-extension://<uuid>`, Kaspersky `/<guid>/`).
 */
final class DetectionSanitizer
{
    /** Hosts whose resources are injected by software on the visitor's device. */
    private const VISITOR_INJECTED_HOST_SUFFIXES = ['.kaspersky-labs.com'];

    /**
     * Normalised identifier, or null when the detection must not be stored.
     * Cookie names stay as they are; every other kind is a resource URL and
     * is stored without query string and fragment, http(s) only.
     */
    public static function identifier(string $kind, string $identifier, ?string $origin): ?string
    {
        if ($kind === 'cookie') {
            return $identifier;
        }
        if (preg_match('#^https?://#i', $identifier) !== 1) {
            return null;
        }
        if (self::isVisitorInjected($origin) || self::isVisitorInjected(wp_parse_url($identifier, PHP_URL_HOST) ?: null)) {
            return null;
        }
        $stripped = self::stripQuery($identifier);
        return $stripped === '' ? null : $stripped;
    }

    /**
     * Value cut to a varchar column's width; null stays null. MariaDB in
     * strict mode rejects the whole INSERT on "Data too long".
     */
    public static function fit(?string $value, int $length): ?string
    {
        return $value === null ? null : mb_substr($value, 0, $length);
    }

    /** URL-like string without query string and fragment; null stays null. */
    public static function stripQuery(?string $url): ?string
    {
        if ($url === null) {
            return null;
        }
        return substr($url, 0, strcspn($url, '?#'));
    }

    /**
     * What is kept in the `payload` column: the envelope metadata without
     * the other detections of the batch and without the user agent (it has
     * its own column), plus this detection — all URLs stripped.
     */
    public static function payload(array $envelope, array $detection, string $identifier): array
    {
        unset($envelope['detections']);
        if (isset($envelope['page']) && is_array($envelope['page'])) {
            $page = $envelope['page'];
            unset($page['userAgent']);
            foreach (['url', 'referrer'] as $key) {
                if (isset($page[$key]) && is_string($page[$key])) {
                    $page[$key] = self::stripQuery($page[$key]);
                }
            }
            $envelope['page'] = $page;
        }
        $detection['identifier'] = $identifier;
        if (isset($detection['firstSeenOn']) && is_string($detection['firstSeenOn'])) {
            $detection['firstSeenOn'] = self::stripQuery($detection['firstSeenOn']);
        }
        return ['envelope' => $envelope, 'detection' => $detection];
    }

    private static function isVisitorInjected(?string $host): bool
    {
        if ($host === null || $host === '') {
            return false;
        }
        $host = strtolower($host);
        foreach (self::VISITOR_INJECTED_HOST_SUFFIXES as $suffix) {
            if (str_ends_with($host, $suffix)) {
                return true;
            }
        }
        return false;
    }
}
