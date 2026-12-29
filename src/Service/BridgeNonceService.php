<?php

namespace SimpleCMP\WpSimpleCmp\Service;

class BridgeNonceService
{
    private BridgeSecretProvider $secretProvider;
    private const TTL = 3600; // 1 hour

    public function __construct()
    {
        $this->secretProvider = new BridgeSecretProvider();
    }

    public function issue(string $source): array
    {
        $secret = $this->secretProvider->get();

        if (!$secret) {
            return ['error' => 'bridge_secret_unconfigured'];
        }

        // Validate source charset
        if (!preg_match('/^[a-zA-Z0-9._-]+$/', $source)) {
            return ['error' => 'invalid_source'];
        }

        $timestamp = time();
        $nonce = $this->computeNonce($secret, $source, $timestamp);

        return [
            'token' => $nonce,
            'expiresInMs' => self::TTL * 1000,
            'source' => $source,
            'issuedAt' => $timestamp,
        ];
    }

    public function verify(string $nonce, string $source): bool
    {
        $secret = $this->secretProvider->get();
        if (!$secret) return false;

        // Validate source charset (consistent with issue())
        if (!preg_match('/^[a-zA-Z0-9._-]+$/', $source)) {
            return false;
        }

        // Tokens are bound to an hourly interval. Accept the current and
        // the previous one, so a token issued just before the hour turns
        // stays valid for at least one TTL (cached pages refresh via the
        // bridge-nonce endpoint after that).
        $now = time();
        foreach ([$now, $now - self::TTL] as $ts) {
            if (hash_equals($this->computeNonce($secret, $source, $ts), $nonce)) {
                return true;
            }
        }

        return false;
    }

    private function computeNonce(string $secret, string $source, int $timestamp): string
    {
        $interval = floor($timestamp / self::TTL);
        return hash_hmac('sha256', $source . ':' . $interval, $secret);
    }
}
