<?php

namespace SimpleCMP\WpSimpleCmp\Api\Controllers;

use SimpleCMP\WpSimpleCmp\Support\Request;
use SimpleCMP\WpSimpleCmp\Service\BridgeSecretProvider;
use SimpleCMP\WpSimpleCmp\Service\BridgeNonceService;
use SimpleCMP\WpSimpleCmp\Service\BridgeRateLimiter;
use SimpleCMP\WpSimpleCmp\Service\CanonicalJsonEncoder;
use SimpleCMP\WpSimpleCmp\Service\ConsentLogPayloadValidator;
use SimpleCMP\WpSimpleCmp\Service\VisitorUuidHasher;
use SimpleCMP\WpSimpleCmp\Database\Repositories\ConsentLogRepository;

/**
 * Receives visitor consent decisions from the bundle's ConsentLogger.
 * Same order and auth as the CMS-bridge webhook: secret, rate limit,
 * validation, source-bound Bearer nonce. The visitor UUID is stored only
 * as HMAC (VisitorUuidHasher), which the Art. 15 lookup reproduces.
 */
class ConsentLogController
{
    public static function registerRoutes(): void
    {
        register_rest_route('simplecmp/v1', '/consent-log', [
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
        if (!$limiter->isAllowed('consent_log', $ip, 50)) {
            return self::error(429, 'rate_limit_exceeded');
        }

        $result = (new ConsentLogPayloadValidator())->validate((string) $request->get_body());
        if ($result['error'] !== null) {
            return self::error($result['status'], $result['error']);
        }
        $payload = $result['payload'];

        $token = (string) $request->get_header('authorization');
        if (str_starts_with($token, 'Bearer ')) {
            $token = substr($token, 7);
        }
        if ($token === '') {
            return self::error(401, 'Missing bridge nonce');
        }
        if (!(new BridgeNonceService())->verify($token, (string) $payload['source'])) {
            return self::error(401, 'Invalid bridge nonce');
        }

        $decisionsJson = (new CanonicalJsonEncoder())->encode($payload['decisions']);

        global $wpdb;
        $inserted = (new ConsentLogRepository($wpdb))->upsert([
            // Single-site install: snapshots and Auskunft use 'default' too.
            'site' => 'default',
            'version_hash' => $payload['versionHash'],
            'visitor_id_sha256' => (new VisitorUuidHasher())->hash($payload['visitorUuid']),
            'decision_hash' => hash('sha256', $decisionsJson),
            'decisions_json' => $decisionsJson,
            'decision_type' => $payload['decisionType'],
            'ua_family' => isset($payload['uaFamily']) && is_string($payload['uaFamily']) ? strtolower($payload['uaFamily']) : null,
            'page_url_host' => isset($payload['pageHost']) && is_string($payload['pageHost']) ? strtolower($payload['pageHost']) : null,
        ]);

        return new \WP_REST_Response(['ok' => true, 'recorded' => $inserted], 200);
    }

    private static function error(int $status, string $message): \WP_REST_Response
    {
        return new \WP_REST_Response(['error' => $message], $status);
    }
}
