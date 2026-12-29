<?php

namespace SimpleCMP\WpSimpleCmp\Frontend;

/**
 * Turns registry rows into the `services` and `translations` the engine
 * expects (as t3-simplecmp RegisterAssets::buildRuntimeServices does).
 *
 * - `name` is the service id: it is the consent key the engine stores
 *   decisions under and what `data-name` on blocked elements refers to.
 *   The display name is the `title` translation, so renaming a service
 *   does not invalidate visitors' consent.
 * - Texts go under the engine's fallback language `zz`, per-language
 *   variants from the row's `i18n` under their language.
 * - Vendor fields feed the "provider information" block of the settings
 *   dialog (controller, country, address, third-country transfer).
 */
final class RuntimeServices
{
    public const CONSENT_COOKIE_SERVICE = 'simplecmp-consent';

    private const VENDOR_FIELDS = [
        'vendor' => 'vendor',
        'vendorCountry' => 'vendor_country',
        'vendorAddress' => 'vendor_address',
        'vendorOptOutUrl' => 'vendor_opt_out_url',
        'vendorPartner' => 'vendor_partner',
        'vendorDescription' => 'vendor_description',
    ];

    /**
     * @param list<object> $rows registry rows
     * @return array{0: list<array<string, mixed>>, 1: array<string, array<string, array<string, string>>>}
     */
    public static function build(array $rows): array
    {
        $services = [];
        $translations = [];

        foreach ($rows as $row) {
            $id = (string) $row->service_id;
            if ($id === '') {
                continue;
            }

            $service = [
                'name' => $id,
                'purposes' => self::jsonList($row->purposes ?? null),
            ];
            if (!empty($row->required)) {
                $service['required'] = true;
            }
            $cookies = self::jsonList($row->cookies ?? null);
            if ($cookies !== []) {
                $service['cookies'] = $cookies;
            }
            $origins = self::jsonList($row->origins ?? null);
            if ($origins !== []) {
                $service['origins'] = $origins;
            }
            if (!empty($row->privacy_policy_url)) {
                $service['privacyPolicyUrl'] = (string) $row->privacy_policy_url;
            }
            foreach (self::VENDOR_FIELDS as $key => $column) {
                $value = self::text($row->{$column} ?? null);
                if ($value !== '') {
                    $service[$key] = $value;
                }
            }
            $services[] = $service;

            $translations['zz'][$id]['title'] = (string) $row->name;
            foreach (['description' => 'description', 'placeholderTitle' => 'placeholder_title', 'placeholderDescription' => 'placeholder_description'] as $field => $column) {
                $value = self::text($row->{$column} ?? null);
                if ($value !== '' && !($field === 'placeholderTitle' && $value === (string) $row->name)) {
                    $translations['zz'][$id][$field] = $value;
                }
            }

            $i18n = json_decode((string) ($row->i18n ?? ''), true);
            if (is_array($i18n)) {
                foreach (['title', 'description', 'placeholderTitle', 'placeholderDescription'] as $field) {
                    foreach ((array) ($i18n[$field] ?? []) as $lang => $value) {
                        if (is_string($lang) && preg_match('/^[a-z]{2}$/', $lang) && is_string($value) && $value !== '') {
                            $translations[$lang][$id][$field] = $value;
                        }
                    }
                }
            }
        }

        return [$services, $translations];
    }

    /**
     * Lists the consent cookie itself as a technically necessary service
     * (name and lifetime stay in sync with the settings). Skipped when a
     * curated service already claims the cookie.
     *
     * @param list<array<string, mixed>> $services
     * @param array<string, mixed> $translations
     * @return array{0: list<array<string, mixed>>, 1: array<string, mixed>}
     */
    public static function withConsentCookie(array $services, array $translations, string $cookieName, int $days): array
    {
        foreach ($services as $service) {
            if (\SimpleCMP\WpSimpleCmp\Service\LibraryMatcher::cookieMatches($cookieName, $service['cookies'] ?? [])) {
                return [$services, $translations];
            }
        }

        $services[] = [
            'name' => self::CONSENT_COOKIE_SERVICE,
            'purposes' => ['functional'],
            'required' => true,
            'cookies' => [$cookieName],
        ];
        $texts = [
            'zz' => ['Cookie consent', sprintf('Stores your choices in this cookie banner (cookie "%s", lifetime %d days).', $cookieName, $days)],
            'en' => ['Cookie consent', sprintf('Stores your choices in this cookie banner (cookie "%s", lifetime %d days).', $cookieName, $days)],
            'de' => ['Cookie-Einwilligung', sprintf('Speichert Ihre Auswahl in diesem Cookie-Banner (Cookie „%s“, Laufzeit %d Tage).', $cookieName, $days)],
        ];
        foreach ($texts as $lang => [$title, $description]) {
            $translations[$lang][self::CONSENT_COOKIE_SERVICE]['title'] ??= $title;
            $translations[$lang][self::CONSENT_COOKIE_SERVICE]['description'] ??= $description;
        }

        return [$services, $translations];
    }

    private static function jsonList(mixed $json): array
    {
        $value = is_string($json) ? json_decode($json, true) : null;
        return is_array($value) ? array_values($value) : [];
    }

    /** Plain text; vendor address/partner may be stored as JSON strings. */
    private static function text(mixed $value): string
    {
        if (!is_string($value) || $value === '') {
            return '';
        }
        if ($value[0] === '"') {
            $decoded = json_decode($value, true);
            if (is_string($decoded)) {
                return $decoded;
            }
        }
        return $value;
    }
}
