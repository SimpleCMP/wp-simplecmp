<?php

namespace SimpleCMP\WpSimpleCmp\Service;

use SimpleCMP\WpSimpleCmp\Database\Repositories\ActiveSettingsRepository;
use SimpleCMP\WpSimpleCmp\Database\Repositories\AllowedStylesheetHostRepository;
use SimpleCMP\WpSimpleCmp\Database\Repositories\ManagedTrackerRepository;
use SimpleCMP\WpSimpleCmp\Database\Repositories\ServiceRepository;
use SimpleCMP\WpSimpleCmp\Database\Repositories\ThemeRepository;
use SimpleCMP\WpSimpleCmp\Database\Repositories\TranslationOverrideRepository;

/**
 * Everything a visitor's banner is built from, as one array.
 *
 * The admin pages edit the tables (the draft). Publishing stores this
 * array as a config snapshot, and the frontend renders from the published
 * snapshot only (see LiveConfig). So every consent decision in the log
 * points at the exact configuration the visitor was shown — services and
 * their texts, the banner settings, the theme and the managed trackers.
 *
 * Operational options (rate limits, upstream URLs, bundle choice) are not
 * part of the state: they change how the site runs, not what a visitor
 * is asked.
 */
final class ConfigState
{
    public const SCHEMA_VERSION = 2;
    public const SITE = 'default';

    /** Service columns that are stored as JSON strings. */
    public const SERVICE_JSON_COLUMNS = ['purposes', 'i18n', 'cookies', 'origins', 'extensions', 'retention'];

    /** Bookkeeping columns: not shown to the visitor, left out of the hash. */
    private const SERVICE_SKIP_COLUMNS = ['id', 'created_at', 'updated_at', 'library_adopted_at', 'status'];

    /**
     * The state of the draft, built from the tables.
     */
    /**
     * What the frontend uses when an option is unset — keep in step with
     * the defaults at the LiveConfig::setting() call sites.
     */
    public const SETTING_DEFAULTS = [
        'simplecmp_enabled' => '0',
        'simplecmp_storage_name' => 'simplecmp-default',
        'simplecmp_cookie_expires_after_days' => '120',
        'simplecmp_floating_trigger_enabled' => '1',
        'simplecmp_respect_gpc' => '0',
        'simplecmp_regime_default' => 'opt-in',
        'simplecmp_hide_decline_all' => '0',
        'simplecmp_universal_blocking_enabled' => '0',
        'simplecmp_universal_blocking_block_stylesheets' => '0',
        'simplecmp_consent_log_enabled' => '0',
        'simplecmp_cms_bridge_enabled' => '0',
    ];

    public static function fromDraft(): array
    {
        global $wpdb;
        $resolver = new EffectiveSettingsResolver();

        $settings = [];
        foreach (EffectiveSettingsResolver::EDITOR_CONTENT_KEYS as $key) {
            if ($key === 'simplecmp_trackers') {
                continue;
            }
            $value = $resolver->get($key, null);
            $value = $value === null ? '' : (string) (is_bool($value) ? ($value ? '1' : '0') : $value);
            // An unset option and its default mean the same: store the
            // default, so a save that changes nothing is no change.
            $settings[$key] = $value === '' ? (self::SETTING_DEFAULTS[$key] ?? '') : $value;
        }

        $services = [];
        foreach ((new ServiceRepository($wpdb))->findAll() as $row) {
            $services[] = self::serviceToState($row);
        }
        usort($services, static fn(array $a, array $b): int => strcmp($a['service_id'], $b['service_id']));

        $theme = (new ThemeRepository($wpdb))->getTokens(self::SITE);
        $overrides = (new TranslationOverrideRepository($wpdb))->getOverrides(self::SITE);

        $trackers = [];
        foreach ((new ManagedTrackerRepository($wpdb))->findBySite(self::SITE) as $row) {
            $trackers[] = [
                'tracker_type' => (string) $row->tracker_type,
                'service_id' => (string) ($row->service_id ?? ''),
                'config' => self::decodeObject($row->config ?? ''),
            ];
        }
        usort($trackers, static fn(array $a, array $b): int => [$a['tracker_type'], $a['service_id']] <=> [$b['tracker_type'], $b['service_id']]);

        $hosts = array_map(
            static fn(object $row): string => strtolower((string) $row->host),
            (new AllowedStylesheetHostRepository($wpdb))->findBySource(self::SITE)
        );
        sort($hosts);

        return [
            'schemaVersion' => self::SCHEMA_VERSION,
            'settings' => $settings,
            'services' => $services,
            'theme' => self::decodeObject($theme ?? ''),
            'translations' => self::decodeObject($overrides ?? ''),
            'managedTrackers' => $trackers,
            'allowedStylesheetHosts' => array_values(array_unique($hosts)),
        ];
    }

    public static function encode(array $state): string
    {
        return (new CanonicalJsonEncoder())->encode($state);
    }

    public static function hash(array $state): string
    {
        return hash('sha256', self::encode($state));
    }

    /**
     * Whether a stored snapshot can be rendered and restored. Snapshots
     * written before 0.1.0 held the service list only.
     */
    public static function isComplete(?array $state): bool
    {
        return is_array($state)
            && (int) ($state['schemaVersion'] ?? 0) >= self::SCHEMA_VERSION
            && isset($state['settings'], $state['services']);
    }

    /**
     * Replaces the draft with $state: used to discard unpublished changes
     * and to go back to an earlier published version.
     */
    public static function applyToDraft(array $state): void
    {
        if (!self::isComplete($state)) {
            throw new \InvalidArgumentException('Incomplete configuration snapshot.');
        }
        global $wpdb;

        (new ActiveSettingsRepository($wpdb))->upsert(
            self::SITE,
            (string) wp_json_encode($state['settings'], JSON_UNESCAPED_UNICODE),
            get_current_user_id()
        );

        $serviceRepo = new ServiceRepository($wpdb);
        $keep = [];
        foreach ($state['services'] as $service) {
            $data = self::serviceToRow($service);
            $keep[] = $data['service_id'];
            $existing = $serviceRepo->findByServiceId($data['service_id']);
            if ($existing) {
                $serviceRepo->update((int) $existing->id, $data);
            } else {
                $serviceRepo->insert($data);
            }
        }
        foreach ($serviceRepo->findAll() as $row) {
            if (!in_array((string) $row->service_id, $keep, true)) {
                $serviceRepo->delete((int) $row->id);
            }
        }

        $themeRepo = new ThemeRepository($wpdb);
        if ($state['theme'] === []) {
            $themeRepo->deleteBySite(self::SITE);
        } else {
            $themeRepo->upsert(self::SITE, (string) wp_json_encode($state['theme'], JSON_UNESCAPED_UNICODE));
        }
        (new TranslationOverrideRepository($wpdb))->upsert(
            self::SITE,
            $state['translations'] === [] ? '' : (string) wp_json_encode($state['translations'], JSON_UNESCAPED_UNICODE)
        );

        $trackerRepo = new ManagedTrackerRepository($wpdb);
        foreach ($trackerRepo->findBySite(self::SITE) as $row) {
            $trackerRepo->softDelete((int) $row->id);
        }
        foreach ($state['managedTrackers'] as $tracker) {
            $trackerRepo->insert([
                'site' => self::SITE,
                'tracker_type' => (string) $tracker['tracker_type'],
                'service_id' => (string) $tracker['service_id'],
                'config' => (string) wp_json_encode($tracker['config'] === [] ? new \stdClass() : $tracker['config'], JSON_UNESCAPED_UNICODE),
            ]);
        }

        $hostRepo = new AllowedStylesheetHostRepository($wpdb);
        foreach ($hostRepo->findBySource(self::SITE) as $row) {
            $hostRepo->delete(self::SITE, (string) $row->host);
        }
        foreach ($state['allowedStylesheetHosts'] as $host) {
            $hostRepo->insert(self::SITE, (string) $host);
        }
    }

    /**
     * A service row as the frontend code expects it (object, JSON columns
     * as strings), built from the state form.
     */
    public static function serviceToRowObject(array $service): object
    {
        return (object) self::serviceToRow($service);
    }

    private static function serviceToState(object $row): array
    {
        $service = [];
        foreach (get_object_vars($row) as $column => $value) {
            if (in_array($column, self::SERVICE_SKIP_COLUMNS, true)) {
                continue;
            }
            if (in_array($column, self::SERVICE_JSON_COLUMNS, true)) {
                $decoded = is_string($value) && $value !== '' ? json_decode($value, true) : null;
                $service[$column] = $decoded ?? ($value === null || $value === '' ? null : $value);
                continue;
            }
            $service[$column] = $column === 'required' ? (int) $value : ($value === null ? null : (string) $value);
        }
        return $service;
    }

    private static function serviceToRow(array $service): array
    {
        $row = [];
        foreach ($service as $column => $value) {
            if (in_array($column, self::SERVICE_JSON_COLUMNS, true)) {
                $row[$column] = $value === null ? null : (is_string($value) ? $value : (string) wp_json_encode($value, JSON_UNESCAPED_UNICODE));
                continue;
            }
            $row[$column] = $value;
        }
        return $row;
    }

    private static function decodeObject(string $json): array
    {
        $decoded = $json !== '' ? json_decode($json, true) : null;
        return is_array($decoded) ? $decoded : [];
    }
}
