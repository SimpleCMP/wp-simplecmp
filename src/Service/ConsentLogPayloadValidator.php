<?php

namespace SimpleCMP\WpSimpleCmp\Service;

/**
 * Validates consent-log payloads (schema v1, as sent by the bundle's
 * ConsentLogger since 0.5.0). Port of t3-simplecmp's validator.
 *
 * { schemaVersion: 1, source, versionHash, visitorUuid,
 *   decisions: {<service name>: bool}, decisionType, pageHost?, uaFamily? }
 */
final class ConsentLogPayloadValidator
{
    public const MAX_BODY_BYTES = 4096;
    private const MAX_DECISIONS_COUNT = 200;
    private const HASH_REGEX = '/^[0-9a-f]{64}$/';
    private const UUID_REGEX = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';
    // Keys are the services' init `name`, which in WordPress is the
    // display name ("Google Analytics"), so spaces and non-ASCII letters
    // must pass. Control characters do not.
    private const SERVICE_NAME_REGEX = '/^[^\x00-\x1F\x7F]{1,100}$/u';
    private const PAGE_HOST_REGEX = '/^[a-z0-9.-]{1,253}$/';
    private const ALLOWED_DECISION_TYPES = ['accept', 'decline', 'script', 'partial'];
    private const ALLOWED_UA_FAMILIES = ['chrome', 'firefox', 'safari', 'edge', 'opera', 'other'];

    /**
     * @return array{status: int, error: ?string, payload: ?array}
     */
    public function validate(string $body): array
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
        if (($payload['schemaVersion'] ?? null) !== 1) {
            return self::fail(400, 'Unsupported schemaVersion');
        }

        $err = self::matches($payload, 'source', WebhookPayloadValidator::SOURCE_REGEX)
            ?? self::matches($payload, 'versionHash', self::HASH_REGEX)
            ?? self::matches($payload, 'visitorUuid', self::UUID_REGEX)
            ?? $this->validateDecisions($payload)
            ?? $this->validateDecisionType($payload)
            ?? $this->validateOptional($payload, 'pageHost', fn (string $v) => preg_match(self::PAGE_HOST_REGEX, strtolower($v)) === 1)
            ?? $this->validateOptional($payload, 'uaFamily', fn (string $v) => in_array(strtolower($v), self::ALLOWED_UA_FAMILIES, true));

        if ($err !== null) {
            return self::fail(400, $err);
        }
        return ['status' => 200, 'error' => null, 'payload' => $payload];
    }

    private static function fail(int $status, string $error): array
    {
        return ['status' => $status, 'error' => $error, 'payload' => null];
    }

    private static function matches(array $p, string $field, string $regex): ?string
    {
        $v = $p[$field] ?? null;
        return is_string($v) && preg_match($regex, $v) === 1 ? null : 'Invalid ' . $field;
    }

    private function validateDecisions(array $p): ?string
    {
        $decisions = $p['decisions'] ?? null;
        if (!is_array($decisions)) {
            return 'Invalid decisions';
        }
        if (count($decisions) > self::MAX_DECISIONS_COUNT) {
            return 'Too many decisions';
        }
        foreach ($decisions as $name => $value) {
            if (!is_string($name) || preg_match(self::SERVICE_NAME_REGEX, $name) !== 1) {
                return 'Invalid decisions key';
            }
            if (!is_bool($value)) {
                return 'Invalid decisions value';
            }
        }
        return null;
    }

    private function validateDecisionType(array $p): ?string
    {
        return in_array($p['decisionType'] ?? null, self::ALLOWED_DECISION_TYPES, true) ? null : 'Invalid decisionType';
    }

    private function validateOptional(array $p, string $field, callable $check): ?string
    {
        if (!array_key_exists($field, $p) || $p[$field] === null) {
            return null;
        }
        return is_string($p[$field]) && $check($p[$field]) ? null : 'Invalid ' . $field;
    }
}
