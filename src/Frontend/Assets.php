<?php

namespace SimpleCMP\WpSimpleCmp\Frontend;


use SimpleCMP\WpSimpleCmp\Tracker\TrackerRegistry;
use SimpleCMP\WpSimpleCmp\Service\BridgeNonceService;
use SimpleCMP\WpSimpleCmp\Service\BridgeSecretProvider;

class Assets
{
    public static function enqueue(): void
    {
        if (is_admin()) return;

        // A preview shows the banner before SimpleCMP is switched on, so the
        // setup assistant can show what visitors will get; its site scan
        // needs the engine to report cookies and requests.
        if (!LiveConfig::setting('simplecmp_enabled', false) && !Preview::active() && !Discover::active()) {
            return;
        }

        $trackers = self::collectTrackers();
        $initConfig = self::buildInitConfig();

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
        $useSlim = LiveConfig::setting('simplecmp_use_slim_bundle', false);

        if ($useSlim && file_exists(WP_SIMPLECMP_DIR . 'assets/js/frontend/simplecmp.core.global.js')) {
            $bundleUrl = WP_SIMPLECMP_URL . 'assets/js/frontend/simplecmp.core.global.js';
            // The slim build ships English only; other languages need their
            // pack in config.translations. Admin overrides win over the pack.
            $lang = substr(get_locale(), 0, 2);
            $pack = $lang !== 'en' ? self::loadTranslationPack($lang) : null;
            if ($pack !== null) {
                $initConfig['translations'][$lang] = array_replace_recursive(
                    $pack,
                    $initConfig['translations'][$lang] ?? []
                );
            }
        }

        // Preload bundle
        if (LiveConfig::setting('simplecmp_preload_bundle', true)) {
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

        wp_add_inline_script('simplecmp', Shortcodes::SCRIPT, 'after');

        // Compliance check for the admin overview: the preview iframe runs
        // the engine's own audit (config + rendered banner) and reports to
        // the parent window, which must be the same origin.
        if (Preview::checking()) {
            wp_add_inline_script('simplecmp', ComplianceAudit::script($initConfig), 'after');
        }

        // Theme Designer colours and banner position (shadow-DOM sheet).
        $themeTokens = LiveConfig::theme();
        $themeRules = $themeTokens !== [] ? ThemeStyles::rules($themeTokens) : [];
        if ($themeRules !== []) {
            wp_add_inline_script('simplecmp', ThemeStyles::script($themeRules), 'after');
        }

        if ($trackers !== []) {
            add_action('wp_footer', static function () use ($trackers) {
                self::printTrackers($trackers);
            }, 20);
        }
    }

    private static function buildInitConfig(): array
    {
        // The site scan is an admin's preview too: fresh storage, no log.
        $preview = Preview::active() || Discover::active();
        $currentLang = substr(get_locale(), 0, 2);

        $cookieDays = (int) LiveConfig::setting('simplecmp_cookie_expires_after_days', 120);
        $cookieDays = $cookieDays > 0 ? min($cookieDays, 395) : 120;
        $config = [
            'storageName' => LiveConfig::setting('simplecmp_storage_name', 'simplecmp-default') ?: 'simplecmp-default',
            'cookieExpiresAfterDays' => $cookieDays,
            'respectGPC' => (bool) LiveConfig::setting('simplecmp_respect_gpc', false),
            // An empty or unknown value makes the engine show no banner.
            'regimeDefault' => in_array(LiveConfig::setting('simplecmp_regime_default', 'opt-in'), \SimpleCMP\WpSimpleCmp\Admin\Pages\SettingsPage::REGIMES, true)
                ? LiveConfig::setting('simplecmp_regime_default', 'opt-in')
                : 'opt-in',
            'hideDeclineAll' => (bool) LiveConfig::setting('simplecmp_hide_decline_all', false),
        ];
        if ($preview) {
            // A fresh name per page view in sessionStorage: the banner opens
            // every time, and the manager's real consent stays untouched.
            $config['storageName'] = 'simplecmp-preview-' . wp_generate_password(8, false);
            $config['storageMethod'] = 'sessionStorage';
        }
        // The bundle reads `privacyPolicy` / `imprint` (string or per-language
        // map); `privacyPolicyUrl` / `imprintUrl` are only translation keys.
        $privacy = trim((string) LiveConfig::setting('simplecmp_privacy_policy_url', ''));
        if ($privacy === '' && function_exists('get_privacy_policy_url')) {
            $privacy = (string) get_privacy_policy_url();
        }
        if ($privacy !== '') {
            $config['privacyPolicy'] = $privacy;
        }
        $imprint = trim((string) LiveConfig::setting('simplecmp_imprint_url', ''));
        if ($imprint !== '') {
            $config['imprint'] = $imprint;
        }

        // The floating button is how visitors withdraw consent later
        // (Art. 7(3) GDPR); on unless switched off in the settings.
        if (LiveConfig::setting('simplecmp_floating_trigger_enabled', '1') === '1') {
            $triggerLabel = trim((string) LiveConfig::setting('simplecmp_floating_trigger_label', ''));
            $config['floatingTrigger'] = $triggerLabel !== '' ? ['label' => $triggerLabel] : true;
        }

        // Universal Blocking, browser side: the runtime patches gate scripts,
        // iframes and pixels injected by JavaScript, which the server-side
        // Rewriter never sees. Same allowlist as the Rewriter.
        if (LiveConfig::setting('simplecmp_universal_blocking_enabled', false)) {
            $allowlist = array_values(array_filter(array_map(
                'trim',
                explode("\n", str_replace("\r", '', (string) LiveConfig::setting('simplecmp_universal_blocking_allowlist', '')))
            )));
            $config['interceptRuntime'] = [
                'universalBlock' => true,
                'sameOriginHosts' => $allowlist,
            ];
        }

        // CMS bridge config. Only with a bridge secret: without it the
        // receiver refuses every POST, so the bridge would fail silently.
        // An explicit URL (WP-CLI option) wins; the settings switch uses
        // this site's own webhook.
        $bridgeUrl = LiveConfig::setting('simplecmp_cms_bridge_url', '');
        if (!$bridgeUrl && LiveConfig::setting('simplecmp_cms_bridge_enabled', false)) {
            $bridgeUrl = rest_url('simplecmp/webhook');
        }
        // Discover sweep (admin only): report to this site's own webhook
        // even when no bridge is configured for visitors.
        if (!$bridgeUrl && Discover::active()) {
            $bridgeUrl = rest_url('simplecmp/webhook');
        }
        // A preview is not a visitor: nothing it sees is reported.
        if ($preview && !Discover::active()) {
            $bridgeUrl = '';
        }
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

        // Consent log: every decision is POSTed with the hash of the banner
        // configuration it was made on. Same source-bound token as the bridge.
        $consentLogUrl = LiveConfig::setting('simplecmp_consent_log_url', '');
        if (!$consentLogUrl && LiveConfig::setting('simplecmp_consent_log_enabled', false)) {
            $consentLogUrl = rest_url('simplecmp/v1/consent-log');
        }
        // The decision is logged with the hash of the published configuration
        // it was made on. A preview or discover request renders the draft,
        // which has no such version: no log entry.
        $configVersion = LiveConfig::version();
        if ($consentLogUrl && $configVersion !== '' && (new BridgeSecretProvider())->hasSecret()) {
            $source = self::bridgeSource((string) $config['storageName']);
            $nonce = (new BridgeNonceService())->issue($source);
            if (isset($nonce['token'])) {
                $config['consentLog'] = [
                    'url' => $consentLogUrl,
                    'source' => $source,
                    'auth' => [
                        'token' => $nonce['token'],
                        'refreshUrl' => add_query_arg('source', $source, rest_url('simplecmp/v1/bridge-nonce')),
                    ],
                    'configVersion' => $configVersion,
                ];
            }
        }

        // Services: name = service id (the consent key), texts as translations.
        [$services, $serviceTranslations] = RuntimeServices::build(LiveConfig::services());
        [$services, $serviceTranslations] = RuntimeServices::withConsentCookie(
            $services,
            $serviceTranslations,
            (string) $config['storageName'],
            $cookieDays
        );
        $config['services'] = $services;
        $config['translations'] = $serviceTranslations;

        // Theme Designer. The bundle's `theme` is the name of a framework
        // adapter, not the token set; the informal register ("Du") is a
        // per-language flag in `tones`. Colours and position are applied
        // as shadow-DOM CSS, see ThemeStyles.
        $tokens = LiveConfig::theme();
        if ($tokens !== []) {
            $preset = (string) ($tokens['preset'] ?? 'default');
            $preset = $preset === 'tailwind' ? 'tailwind4' : $preset; // designer key vs adapter name
            if (in_array($preset, ['bootstrap5', 'tailwind4', 'bulma', 'pico'], true)) {
                $config['theme'] = $preset;
            }
            if (($tokens['tone'] ?? '') === 'du') {
                $config['tones'] = [$currentLang => 'informal'];
            }
        }

        // Translation overrides
        $overrides = LiveConfig::translations();
        if ($overrides !== []) {
            $config['translations'][$currentLang] = array_replace_recursive(
                $config['translations'][$currentLang] ?? [],
                $overrides
            );
        }
        if ($config['translations'] === []) {
            unset($config['translations']);
        }

        return $config;
    }

    /**
     * Translation pack of the upstream engine for the slim bundle, or null.
     */
    private static function loadTranslationPack(string $lang): ?array
    {
        if (preg_match('/^[a-z]{2}$/', $lang) !== 1) {
            return null;
        }
        $path = WP_SIMPLECMP_DIR . 'assets/js/frontend/translations/' . $lang . '.json';
        if (!is_file($path)) {
            return null;
        }
        $pack = json_decode((string) file_get_contents($path), true);
        return is_array($pack) ? $pack : null;
    }

    /**
     * Bridge source that passes the receiver's `^[a-z0-9_-]{1,64}$` check.
     * The nonce is bound to this exact string. `storageName` (the consent
     * cookie name) is left as it is.
     */
    public static function bridgeSource(string $storageName): string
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
        $registry = new TrackerRegistry();

        $entries = [];
        foreach (LiveConfig::trackers() as $tracker) {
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
                // The engine's consent key is the service id (RuntimeServices).
                'serviceName' => $serviceId !== '' ? $serviceId : $provider->getDefaultServiceId(),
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
