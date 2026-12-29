<?php

namespace SimpleCMP\WpSimpleCmp\Api\Controllers;

use SimpleCMP\WpSimpleCmp\Support\Request;
use SimpleCMP\WpSimpleCmp\Service\BridgeSecretProvider;
use SimpleCMP\WpSimpleCmp\Service\BridgeNonceService;
use SimpleCMP\WpSimpleCmp\Service\BridgeRateLimiter;
use SimpleCMP\WpSimpleCmp\Service\DetectionSanitizer;
use SimpleCMP\WpSimpleCmp\Service\WebhookPayloadValidator;
use SimpleCMP\WpSimpleCmp\Database\Repositories\DetectionRepository;

/**
 * CMS-bridge receiver. Order (as in t3-simplecmp):
 *   1. secret configured, otherwise refuse (no unauthenticated writes)
 *   2. rate limit — before the nonce check, so probing nonces costs quota
 *   3. payload validation (schema v2, length limits)
 *   4. source-bound nonce from `Authorization: Bearer <token>`
 *   5. sanitise + store (no query strings, no batch, no visitor software)
 */
class WebhookController
{
    public static function registerRoutes(): void
    {
        register_rest_route('simplecmp', '/webhook', [
            'methods' => 'POST',
            'callback' => [self::class, 'handle'],
            // Authentication needs the source from the body, see handle().
            'permission_callback' => '__return_true',
        ]);
    }

    public static function handle(\WP_REST_Request $request): \WP_REST_Response
    {
        if (!(new BridgeSecretProvider())->hasSecret()) {
            return self::error(503, 'Bridge secret not configured');
        }

        $limiter = new BridgeRateLimiter();
        $ip = Request::ip();
        if (!$limiter->isAllowed('webhook', $ip, 100)) {
            return self::error(429, 'rate_limit_exceeded');
        }

        $result = (new WebhookPayloadValidator())->validate((string) $request->get_body());
        if ($result['error'] !== null) {
            return self::error($result['status'], $result['error']);
        }
        $envelope = $result['payload'];

        $token = (string) $request->get_header('authorization');
        if (str_starts_with($token, 'Bearer ')) {
            $token = substr($token, 7);
        }
        if ($token === '') {
            return self::error(401, 'Missing bridge nonce');
        }
        if (!(new BridgeNonceService())->verify($token, (string) $envelope['source'])) {
            return self::error(401, 'Invalid bridge nonce');
        }

        global $wpdb;
        $detectionRepo = new DetectionRepository($wpdb);
        $ingested = 0;

        foreach ($envelope['detections'] as $detection) {
            if (self::isWordPressCookie($detection)) {
                continue;
            }
            $row = self::buildRow($envelope, $detection);
            if ($row === null) {
                continue;
            }
            $detectionRepo->upsert($row);
            $ingested++;
        }

        return new \WP_REST_Response([
            'status' => 'ok',
            'ingested' => $ingested,
        ], 200);
    }

    /**
     * One detection, cut to the column widths of the detections table (Core\Activator) and stripped of
     * visitor data. Null when the detection must not be stored at all.
     */
    /**
     * WordPress' own first-party cookies (login, admin UI settings, comment
     * author, language) need no consent and would only clutter the triage —
     * a discover sweep runs logged in and reports them all.
     */
    private static function isWordPressCookie(array $detection): bool
    {
        return ($detection['kind'] ?? '') === 'cookie'
            && preg_match('/^(wordpress_|wordpress_logged_in_|wp-settings-|wp_lang$|comment_author_)/', (string) ($detection['identifier'] ?? '')) === 1;
    }

    private static function buildRow(array $envelope, array $detection): ?array
    {
        $kind = (string) $detection['kind'];
        $origin = isset($detection['origin']) && is_string($detection['origin']) ? $detection['origin'] : null;
        $identifier = DetectionSanitizer::identifier($kind, (string) $detection['identifier'], $origin);
        if ($identifier === null) {
            return null;
        }
        $page = is_array($envelope['page'] ?? null) ? $envelope['page'] : [];
        $str = static fn ($v): ?string => is_string($v) ? $v : null;

        return [
            'source' => DetectionSanitizer::fit((string) $envelope['source'], 100),
            'kind' => DetectionSanitizer::fit($kind, 32),
            'identifier' => DetectionSanitizer::fit($identifier, 500),
            'origin' => DetectionSanitizer::fit($origin, 255),
            'page_url' => DetectionSanitizer::fit(DetectionSanitizer::stripQuery($str($page['url'] ?? null)), 500),
            'first_seen_on' => DetectionSanitizer::fit(DetectionSanitizer::stripQuery($str($detection['firstSeenOn'] ?? null)), 500),
            'referrer' => DetectionSanitizer::fit(DetectionSanitizer::stripQuery($str($page['referrer'] ?? null)), 500),
            'user_agent' => DetectionSanitizer::fit($str($page['userAgent'] ?? null), 500),
            'sent_at' => DetectionSanitizer::fit($str($envelope['sentAt'] ?? null), 40),
            'library_version' => DetectionSanitizer::fit($str($envelope['library']['version'] ?? null), 40),
            'payload' => wp_json_encode(DetectionSanitizer::payload($envelope, $detection, $identifier)),
        ];
    }

    private static function error(int $status, string $message): \WP_REST_Response
    {
        return new \WP_REST_Response(['error' => $message], $status);
    }
}
