<?php

namespace SimpleCMP\WpSimpleCmp\Service;

/**
 * Validates CMS-bridge payloads (schema v2, as sent by the bundle).
 * Port of t3-simplecmp's WebhookPayloadValidator.
 *
 * Envelope: { schemaVersion: 2, source, sentAt, page: {url, referrer?,
 * userAgent?}, library: {name: "simplecmp", version}, detections: [...] }.
 * Every field the visitor's browser sends has an upper length, so an
 * overlong URL is rejected here instead of failing the INSERT.
 */
final class WebhookPayloadValidator
{
    public const MAX_BODY_BYTES = 16384;
    private const MAX_DETECTIONS_PER_BATCH = 50;
    private const MAX_IDENTIFIER = 256;
    private const MAX_URL = 2048;
    private const MAX_USER_AGENT = 512;
    private const MAX_ORIGIN = 253;
    private const MAX_LIBRARY_VERSION = 32;
    private const MAX_SENT_AT = 40;
    private const MAX_COUNT = 10000;
    private const MAX_MATCHED_SERVICE = 100;
    private const CLOCK_SKEW_FUTURE_MS = 5 * 60 * 1000;
    private const LOOKBACK_MS = 24 * 3600 * 1000;
    public const SOURCE_REGEX = '/^[a-z0-9_-]{1,64}$/';
    private const ALLOWED_KINDS = ['cookie', 'script', 'iframe', 'image', 'link', 'request'];
    private const ALLOWED_STATUSES = ['known', 'unknown'];

    /**
     * @return array{status: int, error: ?string, payload: ?array}
     */
    public function validate(string $body, ?int $nowMs = null): array
    {
        if (strlen($body) > self::MAX_BODY_BYTES) {
            return self::fail(413, 'Payload too large');
        }
        if ($body === '') {
            return self::fail(400, 'Empty request body');
        }
        try {
            $payload = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            return self::fail(400, 'Invalid JSON body');
        }
        if (!is_array($payload)) {
            return self::fail(400, 'Payload must be a JSON object');
        }
        if (($payload['schemaVersion'] ?? null) !== 2) {
            return self::fail(400, 'Unsupported schemaVersion');
        }

        $err = $this->validateSource($payload)
            ?? $this->validateSentAt($payload)
            ?? $this->validateLibrary($payload)
            ?? $this->validatePage($payload)
            ?? $this->validateDetections($payload, $nowMs ?? (int) floor(microtime(true) * 1000));

        if ($err !== null) {
            return self::fail(400, $err);
        }
        return ['status' => 200, 'error' => null, 'payload' => $payload];
    }

    private static function fail(int $status, string $error): array
    {
        return ['status' => $status, 'error' => $error, 'payload' => null];
    }

    private function validateSource(array $p): ?string
    {
        $source = $p['source'] ?? null;
        if (!is_string($source) || preg_match(self::SOURCE_REGEX, $source) !== 1) {
            return 'Invalid source';
        }
        return null;
    }

    private function validateSentAt(array $p): ?string
    {
        $sentAt = $p['sentAt'] ?? null;
        if (!is_string($sentAt) || $sentAt === '' || strlen($sentAt) > self::MAX_SENT_AT || !self::isUtf8($sentAt)) {
            return 'Invalid sentAt';
        }
        return null;
    }

    private function validateLibrary(array $p): ?string
    {
        $lib = $p['library'] ?? null;
        if (!is_array($lib) || ($lib['name'] ?? null) !== 'simplecmp') {
            return 'Invalid library.name';
        }
        $version = $lib['version'] ?? null;
        if (!is_string($version) || $version === '' || strlen($version) > self::MAX_LIBRARY_VERSION) {
            return 'Invalid library.version';
        }
        return null;
    }

    private function validatePage(array $p): ?string
    {
        $page = $p['page'] ?? null;
        if (!is_array($page)) {
            return 'Invalid page';
        }
        $url = $page['url'] ?? null;
        if (!is_string($url) || $url === '' || strlen($url) > self::MAX_URL || !self::isHttpUrl($url)) {
            return 'Invalid page.url';
        }
        if (isset($page['referrer'])
            && (!is_string($page['referrer']) || strlen($page['referrer']) > self::MAX_URL || !self::isUtf8($page['referrer']))
        ) {
            return 'Invalid page.referrer';
        }
        if (isset($page['userAgent'])
            && (!is_string($page['userAgent']) || strlen($page['userAgent']) > self::MAX_USER_AGENT || !self::isUtf8($page['userAgent']))
        ) {
            return 'Invalid page.userAgent';
        }
        return null;
    }

    private function validateDetections(array $p, int $nowMs): ?string
    {
        $detections = $p['detections'] ?? null;
        if (!is_array($detections) || $detections === []) {
            return 'Invalid detections';
        }
        if (array_values($detections) !== $detections) {
            return 'detections must be a list, not an object';
        }
        if (count($detections) > self::MAX_DETECTIONS_PER_BATCH) {
            return 'Too many detections in batch';
        }
        foreach ($detections as $index => $detection) {
            if (!is_array($detection)) {
                return "Invalid detections[{$index}]";
            }
            $err = $this->validateDetection($detection, $nowMs);
            if ($err !== null) {
                return "detections[{$index}]: {$err}";
            }
        }
        return null;
    }

    private function validateDetection(array $det, int $nowMs): ?string
    {
        if (!in_array($det['kind'] ?? null, self::ALLOWED_KINDS, true)) {
            return 'Invalid kind';
        }
        // Cookie names are short; resources are URLs. Bundles before 0.5
        // send them with query string (a GA collect hit is far over 256
        // bytes), and one rejected detection would drop the whole batch.
        // DetectionSanitizer strips the query and cuts to the column width.
        $id = $det['identifier'] ?? null;
        $maxId = ($det['kind'] ?? null) === 'cookie' ? self::MAX_IDENTIFIER : self::MAX_URL;
        if (!is_string($id) || $id === '' || strlen($id) > $maxId || !self::isUtf8($id)) {
            return 'Invalid identifier';
        }
        if (isset($det['origin'])
            && (!is_string($det['origin']) || strlen($det['origin']) > self::MAX_ORIGIN || !self::isUtf8($det['origin']))
        ) {
            return 'Invalid origin';
        }
        foreach (['firstSeen', 'lastSeen'] as $tsField) {
            $ts = $det[$tsField] ?? null;
            if (!is_int($ts)) {
                return "Invalid {$tsField}";
            }
            if ($ts < $nowMs - self::LOOKBACK_MS || $ts > $nowMs + self::CLOCK_SKEW_FUTURE_MS) {
                return "{$tsField} out of range";
            }
        }
        $count = $det['count'] ?? null;
        if (!is_int($count) || $count < 1 || $count > self::MAX_COUNT) {
            return 'Invalid count';
        }
        if (isset($det['firstSeenOn'])
            && (!is_string($det['firstSeenOn']) || strlen($det['firstSeenOn']) > self::MAX_URL || !self::isUtf8($det['firstSeenOn']))
        ) {
            return 'Invalid firstSeenOn';
        }
        if (!in_array($det['status'] ?? null, self::ALLOWED_STATUSES, true)) {
            return 'Invalid status';
        }
        if (isset($det['matchedService'])
            && (!is_string($det['matchedService'])
                || $det['matchedService'] === ''
                || strlen($det['matchedService']) > self::MAX_MATCHED_SERVICE
                || !self::isUtf8($det['matchedService']))
        ) {
            return 'Invalid matchedService';
        }
        return null;
    }

    private static function isUtf8(string $s): bool
    {
        return preg_match('//u', $s) === 1;
    }

    private static function isHttpUrl(string $s): bool
    {
        if (!self::isUtf8($s)) {
            return false;
        }
        $scheme = wp_parse_url($s, PHP_URL_SCHEME);
        return $scheme === 'http' || $scheme === 'https';
    }
}
