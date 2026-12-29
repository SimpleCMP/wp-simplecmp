<?php

namespace SimpleCMP\WpSimpleCmp\Frontend;

use SimpleCMP\WpSimpleCmp\Service\EffectiveSettingsResolver;
use SimpleCMP\WpSimpleCmp\Database\Repositories\ServiceRepository;
use SimpleCMP\WpSimpleCmp\Database\Repositories\ThemeRepository;
use SimpleCMP\WpSimpleCmp\Database\Repositories\TranslationOverrideRepository;
use SimpleCMP\WpSimpleCmp\Database\Repositories\ManagedTrackerRepository;
use SimpleCMP\WpSimpleCmp\Tracker\TrackerRegistry;
use SimpleCMP\WpSimpleCmp\Service\BridgeNonceService;
use SimpleCMP\WpSimpleCmp\Service\BridgeSecretProvider;

class Assets
{
    public static function enqueue(): void
    {
        if (is_admin()) return;

        $resolver = new EffectiveSettingsResolver();

        if (!$resolver->get('simplecmp_enabled', false)) {
            return;
        }

        $trackers = self::collectTrackers();
        $initConfig = self::buildInitConfig($resolver);

        // Consent Mode is emitted by the engine (default + update), for
        // every vendor a managed tracker asks for.
        $vendors = [];
        foreach ($trackers as $entry) {
            $vendor = $entry['provider']->wantsConsentMode() ? $entry['provider']->getConsentVendor() : null;
            if ($vendor !== null && !in_array($vendor, $vendors, true)) {
                $vendors[] = $vendor;
            }
        }
        if ($vendors !== []) {
            $initConfig['consentMode'] = ['vendors' => $vendors];
        }

        $bundleUrl = WP_SIMPLECMP_URL . 'assets/js/frontend/simplecmp.global.js';
        $useSlim = $resolver->get('simplecmp_use_slim_bundle', false);

        if ($useSlim && file_exists(WP_SIMPLECMP_DIR . 'assets/js/frontend/simplecmp.core.global.js')) {
            $bundleUrl = WP_SIMPLECMP_URL . 'assets/js/frontend/simplecmp.core.global.js';
        }

        // Preload bundle
        if ($resolver->get('simplecmp_preload_bundle', true)) {
            add_action('wp_head', function () use ($bundleUrl) {
                echo '<link rel="preload" as="script" href="' . esc_url($bundleUrl) . '">' . "\n";
            }, 1);
        }

        wp_enqueue_script(
            'simplecmp',
            $bundleUrl,
            [],
            WP_SIMPLECMP_VERSION,
            ['strategy' => 'defer']
        );

        wp_add_inline_script(
            'simplecmp',
            'SimpleCMP.init(' . wp_json_encode($initConfig, JSON_UNESCAPED_UNICODE) . ');',
            'after'
        );

        if ($trackers !== []) {
            add_action('wp_footer', static function () use ($trackers) {
                self::printTrackers($trackers);
            }, 20);
        }
    }

    private static function buildInitConfig(EffectiveSettingsResolver $resolver): array
    {
        global $wpdb;
        $serviceRepo = new ServiceRepository($wpdb);
        $themeRepo = new ThemeRepository($wpdb);
        $overrideRepo = new TranslationOverrideRepository($wpdb);

        $site = 'default';
        $currentLang = substr(get_locale(), 0, 2);

        $config = [
            'enabled' => (bool) $resolver->get('simplecmp_enabled', false),
            'storageName' => $resolver->get('simplecmp_storage_name', 'simplecmp-default'),
            'privacyPolicyUrl' => $resolver->get('simplecmp_privacy_policy_url', ''),
            'imprintUrl' => $resolver->get('simplecmp_imprint_url', ''),
            'floatingTriggerLabel' => $resolver->get('simplecmp_floating_trigger_label', ''),
            'respectGPC' => (bool) $resolver->get('simplecmp_respect_gpc', false),
            'regimeDefault' => $resolver->get('simplecmp_regime_default', 'opt-in'),
            'hideDeclineAll' => (bool) $resolver->get('simplecmp_hide_decline_all', false),
        ];

        // Universal blocking config
        if ($resolver->get('simplecmp_universal_blocking_enabled', false)) {
            $config['universalBlocking'] = [
                'enabled' => true,
                'blockStylesheets' => (bool) $resolver->get('simplecmp_universal_blocking_block_stylesheets', false),
                'allowlist' => explode("\n", str_replace("\r", '', $resolver->get('simplecmp_universal_blocking_allowlist', ''))),
            ];
        }

        // CMS bridge config. Only with a bridge secret: without it the
        // receiver refuses every POST, so the bridge would fail silently.
        $bridgeUrl = $resolver->get('simplecmp_cms_bridge_url', '');
        if ($bridgeUrl && (new BridgeSecretProvider())->hasSecret()) {
            $source = self::bridgeSource((string) $config['storageName']);
            $nonce = (new BridgeNonceService())->issue($source);
            if (isset($nonce['token'])) {
                $config['cmsBridgeUrl'] = $bridgeUrl;
                // The bundle sends the token as `Authorization: Bearer …`
                // and fetches a fresh one from refreshUrl on a 401 (page
                // caches keep serving HTML with an expired token).
                $config['cmsBridgeAuth'] = [
                    'token' => $nonce['token'],
                    'refreshUrl' => add_query_arg('source', $source, rest_url('simplecmp/v1/bridge-nonce')),
                ];
                $config['cmsBridge'] = ['source' => $source];
                // The recorder only reports while record mode is on.
                $config['record'] = ['silenceProductionWarning' => true];
            }
        }

        // Consent log URL
        $consentLogUrl = $resolver->get('simplecmp_consent_log_url', '');
        if ($consentLogUrl) {
            $config['consentLogUrl'] = $consentLogUrl;
        }

        // Services array
        $services = $serviceRepo->findAll();
        $config['services'] = array_map(function ($s) {
            return [
                'service_id' => $s->service_id,
                'name' => $s->name,
                'purposes' => json_decode($s->purposes ?? '[]', true),
                'privacyPolicyUrl' => $s->privacy_policy_url,
                'description' => $s->description,
                'cookies' => json_decode($s->cookies ?? '[]', true),
                'origins' => json_decode($s->origins ?? '[]', true),
                'i18n' => json_decode($s->i18n ?? '{}', true),
                'placeholder' => [
                    'title' => $s->placeholder_title,
                    'description' => $s->placeholder_description,
                ],
                'placeholderTitle' => $s->placeholder_title,
                'placeholderDescription' => $s->placeholder_description,
            ];
        }, $services);

        // Theme tokens
        $theme = $themeRepo->findBySite($site);
        if ($theme && $theme->tokens) {
            $config['theme'] = json_decode($theme->tokens, true);
        }

        // Translation overrides
        $overrides = $overrideRepo->getOverrides($site);
        if ($overrides) {
            $config['translations'] = [
                $currentLang => json_decode($overrides, true),
            ];
        }

        return $config;
    }

    /**
     * Bridge source that passes the receiver's `^[a-z0-9_-]{1,64}$` check.
     * The nonce is bound to this exact string. `storageName` (the consent
     * cookie name) is left as it is.
     */
    private static function bridgeSource(string $storageName): string
    {
        $source = strtolower($storageName);
        $source = (string) preg_replace('/[^a-z0-9_-]+/', '-', $source);
        $source = substr(trim($source, '-'), 0, 64);
        return $source !== '' ? $source : 'simplecmp-default';
    }

    /**
     * @return list<array{provider: \SimpleCMP\WpSimpleCmp\Tracker\TrackerProviderInterface, config: array, serviceName: string}>
     */
    private static function collectTrackers(): array
    {
        global $wpdb;
        $trackerRepo = new ManagedTrackerRepository($wpdb);
        $registry = new TrackerRegistry();

        // The engine identifies services by their init `name`, which is the
        // registry's display name (the rewriter uses the same), so the gate
        // must carry that name, not the service_id.
        $namesById = [];
        foreach ((new ServiceRepository($wpdb))->findAll() as $service) {
            $namesById[(string) $service->service_id] = (string) $service->name;
        }

        $entries = [];
        foreach ($trackerRepo->findBySite('default') as $tracker) {
            $provider = $registry->get((string) $tracker->tracker_type);
            if (!$provider) {
                continue;
            }
            $serviceId = trim((string) ($tracker->service_id ?? ''));
            $entries[] = [
                'provider' => $provider,
                'config' => json_decode($tracker->config ?? '{}', true) ?: [],
                // Not in the registry: the banner cannot ask for it, so the
                // loader stays blocked — never loads without consent.
                'serviceName' => $namesById[$serviceId !== '' ? $serviceId : $provider->getDefaultServiceId()]
                    ?? ($serviceId !== '' ? $serviceId : $provider->getDefaultServiceId()),
            ];
        }
        return $entries;
    }

    /**
     * Prints bootstrap + loader per managed tracker.
     *
     * A server-rendered `<script src>` is fetched by the parser before the
     * engine can intervene, so a gated loader is emitted in the engine's
     * gate shape instead: no `src`, `type="text/plain"`, URL in `data-src`,
     * service in `data-name`. On consent the engine swaps in a live script.
     * `data-no-placeholder` keeps the engine from rendering a contextual
     * notice card for an invisible background script.
     */
    private static function printTrackers(array $trackers): void
    {
        foreach ($trackers as $entry) {
            $provider = $entry['provider'];
            $bootstrap = $provider->getBootstrapInlineScript($entry['config']);
            if ($bootstrap !== '') {
                wp_print_inline_script_tag($bootstrap, ['data-no-rewrite' => '1']);
            }

            $loaderUrl = $provider->getLoaderUrl($entry['config']);
            if ($loaderUrl === null) {
                continue;
            }
            if ($provider->wantsLoadGate()) {
                wp_print_inline_script_tag('', [
                    'type' => 'text/plain',
                    'data-name' => $entry['serviceName'],
                    'data-src' => $loaderUrl,
                    'data-no-placeholder' => '1',
                    'async' => true,
                ]);
            } else {
                // Signal-gate posture: loads at once, Consent Mode gates it.
                wp_print_script_tag(['src' => $loaderUrl, 'async' => true, 'data-no-rewrite' => '1']);
            }
        }
    }
}
