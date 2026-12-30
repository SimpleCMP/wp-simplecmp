<?php

namespace SimpleCMP\WpSimpleCmp\Frontend;

use SimpleCMP\WpSimpleCmp\Service\ConfigState;
use SimpleCMP\WpSimpleCmp\Service\EffectiveSettingsResolver;
use SimpleCMP\WpSimpleCmp\Service\PublishService;

/**
 * The configuration the frontend renders from.
 *
 * Visitors get the published snapshot — never the draft an editor is
 * still working on — so the version hash sent with each consent decision
 * names exactly what the visitor was shown. Previews and the discover
 * sweep (requests of a SimpleCMP manager) render the draft instead.
 */
final class LiveConfig
{
    private static ?array $state = null;
    private static ?bool $draft = null;

    public static function reset(): void
    {
        self::$state = null;
        self::$draft = null;
    }

    /** True when this request renders the draft (preview or discover). */
    public static function isDraft(): bool
    {
        if (self::$draft === null) {
            self::$draft = Preview::active() || Discover::active();
        }
        return self::$draft;
    }

    public static function state(): array
    {
        if (self::$state !== null) {
            return self::$state;
        }
        if (self::isDraft()) {
            self::$state = ConfigState::fromDraft();
            return self::$state;
        }
        $hash = PublishService::liveHash();
        $state = $hash !== '' ? wp_cache_get($hash, 'simplecmp_live') : false;
        if (!is_array($state)) {
            $state = $hash !== '' ? PublishService::loadState($hash) : null;
            if ($state !== null) {
                wp_cache_set($hash, $state, 'simplecmp_live');
            }
        }
        // Nothing published yet: the banner is off, nothing is blocked.
        self::$state = $state ?? ['schemaVersion' => ConfigState::SCHEMA_VERSION, 'settings' => [], 'services' => [], 'theme' => [], 'translations' => [], 'managedTrackers' => [], 'allowedStylesheetHosts' => []];
        return self::$state;
    }

    /** Hash of the rendered configuration, '' for a draft or when nothing is published. */
    public static function version(): string
    {
        return self::isDraft() ? '' : PublishService::liveHash();
    }

    /**
     * A banner setting. Keys outside the published state (operational
     * options such as rate limits) are read from the options as before.
     */
    public static function setting(string $key, $default = null)
    {
        if (in_array($key, EffectiveSettingsResolver::EDITOR_CONTENT_KEYS, true)) {
            $value = self::state()['settings'][$key] ?? '';
            return $value === '' ? $default : $value;
        }
        return (new EffectiveSettingsResolver())->get($key, $default);
    }

    /** @return object[] service rows as the repositories return them */
    public static function services(): array
    {
        return array_map([ConfigState::class, 'serviceToRowObject'], self::state()['services'] ?? []);
    }

    public static function theme(): array
    {
        return self::state()['theme'] ?? [];
    }

    public static function translations(): array
    {
        return self::state()['translations'] ?? [];
    }

    /** @return object[] rows with tracker_type, service_id and config (JSON string) */
    public static function trackers(): array
    {
        return array_map(static fn(array $t): object => (object) [
            'tracker_type' => $t['tracker_type'],
            'service_id' => $t['service_id'],
            'config' => (string) wp_json_encode($t['config'] === [] ? new \stdClass() : $t['config']),
        ], self::state()['managedTrackers'] ?? []);
    }

    /** @return string[] */
    public static function stylesheetHosts(): array
    {
        return self::state()['allowedStylesheetHosts'] ?? [];
    }
}
