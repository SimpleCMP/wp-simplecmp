<?php

namespace SimpleCMP\WpSimpleCmp\Service;

/**
 * Pseudonymises visitor UUIDs for the consent log (HMAC-SHA256).
 *
 * The key is its own option, `simplecmp_visitor_hash_key`, and is never
 * rotated: every Art. 15 lookup has to reproduce the hash of a decision
 * stored years ago. It used to be the bridge secret, so "Generate Bridge
 * Secret" silently made every earlier decision unfindable. Upgrader
 * migration 2 seeds the key with the bridge secret of the time, which
 * keeps existing hashes valid.
 */
class VisitorUuidHasher
{
    public const OPTION = 'simplecmp_visitor_hash_key';

    public function hash(string $uuid): string
    {
        return hash_hmac('sha256', $uuid, self::key());
    }

    public static function key(): string
    {
        $key = (string) get_option(self::OPTION, '');
        if ($key === '') {
            $key = bin2hex(random_bytes(32));
            // add_option: a concurrent request that won the race keeps its key.
            add_option(self::OPTION, $key, '', false);
            $key = (string) get_option(self::OPTION, $key);
        }
        return $key;
    }
}
