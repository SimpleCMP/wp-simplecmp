<?php

namespace SimpleCMP\WpSimpleCmp\Admin\Pages;

use SimpleCMP\WpSimpleCmp\Support\Request;
use SimpleCMP\WpSimpleCmp\Service\EffectiveSettingsResolver;
use SimpleCMP\WpSimpleCmp\Database\Repositories\ActiveSettingsRepository;

class SettingsPage
{
    /** Fields of the settings form (short key => input type). */
    /** Values the engine understands for regimeDefault. */
    public const REGIMES = ['opt-in', 'opt-out', 'none'];

    private const FORM_FIELDS = [
        'enabled' => 'checkbox',
        'storage_name' => 'text',
        'cookie_expires_after_days' => 'number',
        'privacy_policy_url' => 'url',
        'imprint_url' => 'url',
        'floating_trigger_label' => 'text',
        'respect_gpc' => 'checkbox',
        'regime_default' => 'select',
        'hide_decline_all' => 'checkbox',
        'universal_blocking_enabled' => 'checkbox',
        'consent_log_enabled' => 'checkbox',
        'cms_bridge_enabled' => 'checkbox',
        'universal_blocking_block_stylesheets' => 'checkbox',
        'universal_blocking_allowlist' => 'textarea',
    ];

    public static function render(): void
    {
        global $wpdb;
        $resolver = new EffectiveSettingsResolver();
        $repo = new ActiveSettingsRepository($wpdb);

        $site = 'default';
        $saved = false;

        if (Request::isPost() && wp_verify_nonce(Request::post('_wpnonce'), 'simplecmp_settings_save')) {
            $active = [];

            // Every field of the form is stored, including unchecked boxes
            // ("0") and emptied texts (""): a missing key would fall back to
            // the wp_option, so a setting could never be switched off here.
            foreach (self::FORM_FIELDS as $shortKey => $type) {
                $key = 'simplecmp_' . $shortKey;
                $value = Request::raw($shortKey);
                if ($type === 'checkbox') {
                    $active[$key] = $value === '1' ? '1' : '0';
                    continue;
                }
                $value = is_scalar($value) ? (string) $value : '';
                // An empty or unknown regime would switch the banner off.
                if ($key === 'simplecmp_regime_default') {
                    $active[$key] = in_array($value, self::REGIMES, true) ? $value : 'opt-in';
                    continue;
                }
                if ($key === 'simplecmp_cookie_expires_after_days') {
                    $active[$key] = (string) max(1, min(395, (int) ($value !== '' ? $value : 120)));
                    continue;
                }
                // The allowlist is one host per line; sanitize_text_field()
                // would join the lines into a single unusable entry.
                $active[$key] = $key === 'simplecmp_universal_blocking_allowlist'
                    ? implode("\n", array_filter(array_map('trim', explode("\n", sanitize_textarea_field($value)))))
                    : sanitize_text_field($value);
            }

            $userId = get_current_user_id();
            $repo->upsert($site, wp_json_encode($active, JSON_UNESCAPED_UNICODE), $userId);
            $saved = true;
        }

        if (Request::isPost() && wp_verify_nonce(Request::post('_wpnonce'), 'simplecmp_uninstall_save')) {
            update_option('simplecmp_delete_data_on_uninstall', Request::post('delete_data_on_uninstall') === '1' ? '1' : '0', false);
            $saved = true;
        }

        $activeRow = $repo->findBySite($site);
        $active = $activeRow ? json_decode($activeRow->active_json, true) : [];

        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('SimpleCMP Settings', 'simplecmp') . '</h1>';
        echo '<p class="description">' . esc_html__('After a change, the next page view stores a snapshot of the banner configuration; every consent decision in the log refers to the snapshot that was live when it was made.', 'simplecmp') . '</p>';

        if ($saved) {
            echo '<div class="notice notice-success"><p>' . esc_html__('Settings saved.', 'simplecmp') . '</p></div>';
        }

        if (trim((string) $resolver->get('simplecmp_privacy_policy_url', '')) === '' && get_privacy_policy_url() === '') {
            echo '<div class="notice notice-warning inline"><p>' . esc_html__('No privacy policy URL: the banner shows no link to your privacy policy, which the GDPR requires before consent is asked for. Enter it below or set a privacy policy page under Settings → Privacy.', 'simplecmp') . '</p></div>';
        }

        echo '<form method="post">';
        wp_nonce_field('simplecmp_settings_save');
        echo '<table class="form-table">';

        self::field('enabled', __('Enable SimpleCMP', 'simplecmp'), 'checkbox', $active);
        self::field('storage_name', __('Storage Name', 'simplecmp'), 'text', $active, 'simplecmp-default');
        self::field('cookie_expires_after_days', __('Consent cookie lifetime (days)', 'simplecmp'), 'number', $active, '120');
        self::field('privacy_policy_url', __('Privacy Policy URL', 'simplecmp'), 'url', $active);
        self::field('imprint_url', __('Imprint URL', 'simplecmp'), 'url', $active);
        self::field('floating_trigger_label', __('Floating Trigger Label', 'simplecmp'), 'text', $active);
        self::field('respect_gpc', __('Respect GPC Signal', 'simplecmp'), 'checkbox', $active);
        self::field('regime_default', __('Default Consent Regime', 'simplecmp'), 'select', $active, null, ['opt-in' => 'Opt-in (GDPR)', 'opt-out' => 'Opt-out (CCPA)', 'none' => 'None']);
        self::field('hide_decline_all', __('Hide "Decline All"', 'simplecmp'), 'checkbox', $active);
        self::field('universal_blocking_enabled', __('Universal Blocking', 'simplecmp'), 'checkbox', $active);
        self::field('universal_blocking_block_stylesheets', __('Block Third-Party Stylesheets', 'simplecmp'), 'checkbox', $active);
        self::field('consent_log_enabled', __('Record consent decisions (consent log, proof under Art. 7(1) GDPR)', 'simplecmp'), 'checkbox', $active);
        self::field('cms_bridge_enabled', __('Report unknown cookies and third-party requests seen in visitors\' browsers to Detections', 'simplecmp'), 'checkbox', $active);
        self::field('universal_blocking_allowlist', __('Universal Blocking Allowlist', 'simplecmp'), 'textarea', $active, '', null, __('one host per line, e.g. cdn.example.com', 'simplecmp'));

        echo '</table>';
        submit_button(__('Save Settings', 'simplecmp'));
        echo '</form>';

        // Uninstall behaviour (read by uninstall.php)
        echo '<h2>' . esc_html__('Uninstall', 'simplecmp') . '</h2>';
        echo '<form method="post">';
        wp_nonce_field('simplecmp_uninstall_save');
        echo '<p><label><input type="checkbox" name="delete_data_on_uninstall" value="1"'
            . checked(get_option('simplecmp_delete_data_on_uninstall'), '1', false) . '> '
            . esc_html__('Delete all SimpleCMP data when the plugin is deleted', 'simplecmp') . '</label></p>';
        echo '<p class="description">' . esc_html__('Off by default. The consent log is your proof of consent (Art. 7(1) GDPR); deleting it removes that proof for all past visitors. Export what you need first.', 'simplecmp') . '</p>';
        submit_button(__('Save', 'simplecmp'), 'secondary');
        echo '</form>';

        // Generate bridge secret
        echo '<h2>' . esc_html__('Bridge Secret', 'simplecmp') . '</h2>';
        echo '<p class="description">' . esc_html__('HMAC secret for CMS-bridge webhook authentication.', 'simplecmp') . '</p>';
        $secret = get_option('simplecmp_bridge_secret', '');
        if ($secret) {
            echo '<p><code>' . esc_html(substr($secret, 0, 8)) . '... (64 chars)</code></p>';
        } else {
            echo '<p style="color:red">' . esc_html__('No bridge secret configured. Webhook endpoints are unauthenticated.', 'simplecmp') . '</p>';
        }
        echo '<p><a href="' . esc_url(wp_nonce_url(admin_url('admin.php?page=simplecmp-settings&action=generate_secret'), 'simplecmp_generate_secret')) . '" class="button">' . esc_html__('Generate Bridge Secret', 'simplecmp') . '</a></p>';

        if (Request::get('action') === 'generate_secret' && wp_verify_nonce(Request::get('_wpnonce'), 'simplecmp_generate_secret')) {
            $provider = new \SimpleCMP\WpSimpleCmp\Service\BridgeSecretProvider();
            $newSecret = $provider->generate();
            echo '<div class="notice notice-success"><p>' . esc_html__('Bridge secret generated successfully.', 'simplecmp') . '</p></div>';
            echo '<p><code>' . esc_html(substr($newSecret, 0, 4) . '...' . substr($newSecret, -4)) . '</code></p>';
        }

        echo '</div>';
    }

    private static function field(string $key, string $label, string $type, array $active, ?string $default = '', ?array $options = null, string $placeholder = ''): void
    {
        $optionKey = 'simplecmp_' . $key;
        $value = $active[$optionKey] ?? get_option($optionKey, $default);

        echo '<tr><th><label for="' . esc_attr($key) . '">' . esc_html($label) . '</label></th><td>';

        switch ($type) {
            case 'checkbox':
                echo '<input type="checkbox" name="' . esc_attr($key) . '" id="' . esc_attr($key) . '" value="1"' . checked($value, '1', false) . '>';
                break;
            case 'number':
                echo '<input type="number" min="1" max="395" name="' . esc_attr($key) . '" id="' . esc_attr($key) . '" value="' . esc_attr((string) $value) . '" class="small-text">';
                echo ' <span class="description">' . esc_html__('How long a decision is remembered. 120 days is common; more than 13 months is not recommended by EU supervisory authorities.', 'simplecmp') . '</span>';
                break;
            case 'text':
            case 'url':
                echo '<input type="' . esc_attr($type) . '" name="' . esc_attr($key) . '" id="' . esc_attr($key) . '" value="' . esc_attr($value) . '" class="regular-text">';
                break;
            case 'textarea':
                echo '<textarea name="' . esc_attr($key) . '" id="' . esc_attr($key) . '" rows="4" class="large-text" placeholder="' . esc_attr($placeholder) . '">' . esc_textarea((string) $value) . '</textarea>';
                break;
            case 'select':
                echo '<select name="' . esc_attr($key) . '" id="' . esc_attr($key) . '">';
                foreach ($options ?? [] as $optKey => $optLabel) {
                    echo '<option value="' . esc_attr($optKey) . '"' . selected($value, $optKey, false) . '>' . esc_html($optLabel) . '</option>';
                }
                echo '</select>';
                break;
        }

        echo '</td></tr>';
    }
}
