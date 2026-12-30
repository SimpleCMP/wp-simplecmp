<?php

namespace SimpleCMP\WpSimpleCmp\Service;

/**
 * What changed between two configuration states, in words an editor
 * understands — shown before publishing.
 */
final class StateDiff
{
    /**
     * @return list<string>
     */
    public static function summary(?array $live, array $draft): array
    {
        if ($live === null) {
            return [__('Nothing has been published yet.', 'simplecmp')];
        }
        $lines = [];

        $liveServices = self::byId($live['services'] ?? []);
        $draftServices = self::byId($draft['services'] ?? []);
        foreach (array_diff_key($draftServices, $liveServices) as $service) {
            /* translators: %s: service name */
            $lines[] = sprintf(__('Service added: %s', 'simplecmp'), $service['name'] ?? $service['service_id']);
        }
        foreach (array_diff_key($liveServices, $draftServices) as $service) {
            /* translators: %s: service name */
            $lines[] = sprintf(__('Service removed: %s', 'simplecmp'), $service['name'] ?? $service['service_id']);
        }
        foreach (array_intersect_key($draftServices, $liveServices) as $id => $service) {
            if (ConfigState::encode($service) !== ConfigState::encode($liveServices[$id])) {
                /* translators: %s: service name */
                $lines[] = sprintf(__('Service changed: %s', 'simplecmp'), $service['name'] ?? $id);
            }
        }

        $labels = SettingLabels::all();
        foreach ($draft['settings'] ?? [] as $key => $value) {
            if ((string) ($live['settings'][$key] ?? '') !== (string) $value) {
                /* translators: %s: name of a setting */
                $lines[] = sprintf(__('Setting changed: %s', 'simplecmp'), $labels[$key] ?? $key);
            }
        }

        if (ConfigState::encode($draft['theme'] ?? []) !== ConfigState::encode($live['theme'] ?? [])) {
            $lines[] = __('Design changed', 'simplecmp');
        }
        if (ConfigState::encode($draft['translations'] ?? []) !== ConfigState::encode($live['translations'] ?? [])) {
            $lines[] = __('Banner texts changed', 'simplecmp');
        }
        if (ConfigState::encode($draft['managedTrackers'] ?? []) !== ConfigState::encode($live['managedTrackers'] ?? [])) {
            $lines[] = __('Analytics and marketing tags changed', 'simplecmp');
        }
        if (ConfigState::encode($draft['allowedStylesheetHosts'] ?? []) !== ConfigState::encode($live['allowedStylesheetHosts'] ?? [])) {
            $lines[] = __('Allowed stylesheet hosts changed', 'simplecmp');
        }
        return $lines;
    }

    /** @return array<string, array> */
    private static function byId(array $services): array
    {
        $out = [];
        foreach ($services as $service) {
            $out[(string) ($service['service_id'] ?? '')] = $service;
        }
        return $out;
    }
}
