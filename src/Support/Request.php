<?php

namespace SimpleCMP\WpSimpleCmp\Support;

/**
 * Reads request input once, unslashed and sanitized. Callers verify the
 * nonce (and the capability) themselves; values that need their own
 * sanitizing (multi-line text, whole forms) come from raw().
 */
final class Request
{
    public static function isPost(): bool
    {
        return isset($_SERVER['REQUEST_METHOD']) && 'POST' === $_SERVER['REQUEST_METHOD'];
    }

    /** Query-string value as plain text. */
    public static function get(string $key, string $default = ''): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only; actions verify their nonce
        return isset($_GET[$key]) && is_scalar($_GET[$key]) ? sanitize_text_field(wp_unslash((string) $_GET[$key])) : $default;
    }

    /** Form value as plain text. */
    public static function post(string $key, string $default = ''): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- callers verify the nonce
        return isset($_POST[$key]) && is_scalar($_POST[$key]) ? sanitize_text_field(wp_unslash((string) $_POST[$key])) : $default;
    }

    /** Non-negative integer from the query string, else from the form. */
    public static function int(string $key, int $default = 0): int
    {
        $value = self::get($key, self::post($key));
        return $value === '' ? $default : absint($value);
    }

    /** @return list<int> positive ids of a form array such as ids[] */
    public static function postIds(string $key): array
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- callers verify the nonce
        $raw = isset($_POST[$key]) && is_array($_POST[$key]) ? wp_unslash($_POST[$key]) : [];
        return array_values(array_filter(array_map('absint', $raw)));
    }

    /**
     * Unslashed, unsanitized form value — only for callers that sanitize
     * per field (settings form, multi-line lists).
     *
     * @return mixed
     */
    public static function raw(string $key)
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by the caller
        return isset($_POST[$key]) ? wp_unslash($_POST[$key]) : null;
    }

    /** Whole unslashed form for validators that check every field. */
    public static function form(): array
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated field by field by the caller
        return wp_unslash($_POST);
    }

    public static function ip(): string
    {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '127.0.0.1';
    }

    /** Current request URL without query string (for detection records). */
    public static function currentUrl(): string
    {
        $host = isset($_SERVER['HTTP_HOST']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_HOST'])) : '';
        $uri = isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '/';
        return (is_ssl() ? 'https://' : 'http://') . $host . strtok($uri, '?');
    }
}
