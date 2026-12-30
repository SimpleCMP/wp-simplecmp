<?php

namespace SimpleCMP\WpSimpleCmp\Admin\Pages;

use SimpleCMP\WpSimpleCmp\Core\Capability;
use SimpleCMP\WpSimpleCmp\Database\Repositories\ActiveSettingsRepository;
use SimpleCMP\WpSimpleCmp\Service\EffectiveSettingsResolver;
use SimpleCMP\WpSimpleCmp\Service\SettingLabels;
use SimpleCMP\WpSimpleCmp\Support\Request;

class SettingsPage
{
    /** Values the engine understands for regimeDefault. */
    public const REGIMES = ['opt-in', 'opt-out', 'none'];

    public static function render(): void
    {
        $saved = false;

        if (Request::isPost() && wp_verify_nonce(Request::post('_wpnonce'), 'simplecmp_settings_save')) {
            $values = [];
            foreach (array_keys(SettingLabels::fields()) as $shortKey) {
                // Unchecked boxes send nothing: store "0", or the option
                // underneath would win again.
                $values[$shortKey] = Request::raw($shortKey) ?? '';
            }
            self::updateValues($values);
            $saved = true;
        }

        // Site-owner decisions: administrators only.
        if (current_user_can('manage_options') && Request::isPost() && wp_verify_nonce(Request::post('_wpnonce'), 'simplecmp_admin_save')) {
            update_option('simplecmp_delete_data_on_uninstall', Request::post('delete_data_on_uninstall') === '1' ? '1' : '0', false);
            Capability::setEditorsMayManage(Request::post('editors_may_manage') === '1');
            $saved = true;
        }

        $secretGenerated = false;
        if (current_user_can('manage_options') && Request::get('action') === 'generate_secret' && wp_verify_nonce(Request::get('_wpnonce'), 'simplecmp_generate_secret')) {
            (new \SimpleCMP\WpSimpleCmp\Service\BridgeSecretProvider())->generate();
            $secretGenerated = true;
        }

        $resolver = new EffectiveSettingsResolver();

        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('Settings', 'simplecmp') . '</h1>';
        echo '<p class="description">' . esc_html__('Changes are saved as a draft. Visitors see them after you publish on the overview page.', 'simplecmp') . '</p>';

        if ($saved) {
            echo '<div class="notice notice-success"><p>' . esc_html__('Settings saved as draft.', 'simplecmp') . '</p></div>';
        }
        if (trim((string) $resolver->get('simplecmp_privacy_policy_url', '')) === '' && get_privacy_policy_url() === '') {
            echo '<div class="notice notice-warning inline"><p>' . esc_html__('No privacy policy: the banner shows no link to your privacy policy, which the GDPR requires before consent is asked for. Enter it below or set a privacy policy page under Settings → Privacy.', 'simplecmp') . '</p></div>';
        }

        echo '<form method="post">';
        wp_nonce_field('simplecmp_settings_save');
        $fields = SettingLabels::fields();
        foreach (SettingLabels::sections() as $section => $heading) {
            echo '<h2>' . esc_html($heading) . '</h2><table class="form-table" role="presentation">';
            foreach ($fields as $key => $field) {
                if ($field['section'] === $section) {
                    self::field($key, $field, $resolver);
                }
            }
            echo '</table>';
        }
        submit_button(__('Save draft', 'simplecmp'));
        echo '</form>';

        if (current_user_can('manage_options')) {
            echo '<hr><h2>' . esc_html__('Access and uninstall', 'simplecmp') . '</h2>';
            echo '<form method="post">';
            wp_nonce_field('simplecmp_admin_save');
            echo '<table class="form-table" role="presentation">';
            echo '<tr><th scope="row">' . esc_html__('Editors', 'simplecmp') . '</th><td><label><input type="checkbox" name="editors_may_manage" value="1"'
                . checked(get_option(Capability::EDITORS_OPTION), '1', false) . '> '
                . esc_html__('Users with the Editor role may manage and publish SimpleCMP', 'simplecmp') . '</label>'
                . '<p class="description">' . esc_html__('Administrators always may. Editors never see this section.', 'simplecmp') . '</p></td></tr>';
            echo '<tr><th scope="row">' . esc_html__('Uninstall', 'simplecmp') . '</th><td><label><input type="checkbox" name="delete_data_on_uninstall" value="1"'
                . checked(get_option('simplecmp_delete_data_on_uninstall'), '1', false) . '> '
                . esc_html__('Delete all SimpleCMP data when the plugin is deleted', 'simplecmp') . '</label>'
                . '<p class="description">' . esc_html__('Off by default. The consent log is your proof of consent (Art. 7(1) GDPR); deleting it removes that proof for all past visitors. Export what you need first.', 'simplecmp') . '</p></td></tr>';
            echo '</table>';
            submit_button(__('Save', 'simplecmp'), 'secondary');
            echo '</form>';

            echo '<h2>' . esc_html__('Signing key', 'simplecmp') . '</h2>';
            echo '<p class="description">' . esc_html__('Visitors’ browsers sign consent-log entries and reports with tokens derived from this key. A new key invalidates the tokens of pages that are open right now; they fetch new ones automatically.', 'simplecmp') . '</p>';
            if ($secretGenerated) {
                echo '<div class="notice notice-success inline"><p>' . esc_html__('New key generated.', 'simplecmp') . '</p></div>';
            }
            $secret = (string) get_option('simplecmp_bridge_secret', '');
            if ($secret !== '' || defined('SIMPLECMP_BRIDGE_SECRET')) {
                echo '<p>' . esc_html__('A key is set.', 'simplecmp') . '</p>';
            } else {
                echo '<p><strong>' . esc_html__('No key: the consent log and the reports from visitors’ browsers are off.', 'simplecmp') . '</strong></p>';
            }
            if (!defined('SIMPLECMP_BRIDGE_SECRET')) {
                echo '<p><a href="' . esc_url(wp_nonce_url(admin_url('admin.php?page=simplecmp-settings&action=generate_secret'), 'simplecmp_generate_secret')) . '" class="button">' . esc_html__('Generate a new key', 'simplecmp') . '</a></p>';
            }
        }

        echo '</div>';
    }

    /**
     * Stores banner settings in the draft. Only the given keys change; the
     * setup assistant saves a few at a time.
     *
     * @param array<string, mixed> $values short key => raw value
     */
    public static function updateValues(array $values): void
    {
        global $wpdb;
        $repo = new ActiveSettingsRepository($wpdb);
        $resolver = new EffectiveSettingsResolver();
        $fields = SettingLabels::fields();

        // Start from what is in effect, so keys stored only as options
        // (fresh install defaults) are kept when the first form is saved.
        $active = [];
        foreach (array_keys($fields) as $shortKey) {
            $current = $resolver->get('simplecmp_' . $shortKey, null);
            if ($current !== null) {
                $active['simplecmp_' . $shortKey] = is_bool($current) ? ($current ? '1' : '0') : (string) $current;
            }
        }

        foreach ($values as $shortKey => $raw) {
            if (!isset($fields[$shortKey])) {
                continue;
            }
            $active['simplecmp_' . $shortKey] = self::sanitize($shortKey, $fields[$shortKey]['type'], $raw);
        }

        $repo->upsert('default', (string) wp_json_encode($active, JSON_UNESCAPED_UNICODE), get_current_user_id());
    }

    private static function sanitize(string $key, string $type, $raw): string
    {
        $value = is_scalar($raw) ? (string) $raw : '';
        switch ($type) {
            case 'checkbox':
                return $value === '1' ? '1' : '0';
            case 'number':
                return (string) max(1, min(395, (int) ($value !== '' ? $value : 120)));
            case 'url':
                return esc_url_raw(trim($value));
            case 'select':
                // An empty or unknown regime would switch the banner off.
                return in_array($value, self::REGIMES, true) ? $value : 'opt-in';
            case 'textarea':
                // One host per line; sanitize_text_field() would join the lines.
                return implode("\n", array_filter(array_map('trim', explode("\n", sanitize_textarea_field($value)))));
            default:
                return sanitize_text_field($value);
        }
    }

    private static function field(string $key, array $field, EffectiveSettingsResolver $resolver): void
    {
        $defaults = ['storage_name' => 'simplecmp-default', 'cookie_expires_after_days' => '120', 'regime_default' => 'opt-in'];
        $value = $resolver->get('simplecmp_' . $key, $defaults[$key] ?? '');
        $value = is_bool($value) ? ($value ? '1' : '0') : (string) $value;
        $id = 'simplecmp-' . $key;
        $help = '<p class="description" id="' . esc_attr($id) . '-help">' . esc_html($field['help']) . '</p>';
        $describedBy = ' aria-describedby="' . esc_attr($id) . '-help"';

        if ($field['type'] === 'checkbox') {
            echo '<tr><th scope="row">' . esc_html($field['label']) . '</th><td><label for="' . esc_attr($id) . '">'
                . '<input type="checkbox" name="' . esc_attr($key) . '" id="' . esc_attr($id) . '" value="1"' . checked($value, '1', false) . ' aria-describedby="' . esc_attr($id . '-help') . '"> '
                . esc_html__('On', 'simplecmp') . '</label>'
                . '<p class="description" id="' . esc_attr($id . '-help') . '">' . esc_html($field['help']) . '</p></td></tr>';
            return;
        }

        echo '<tr><th scope="row"><label for="' . esc_attr($id) . '">' . esc_html($field['label']) . '</label></th><td>';
        switch ($field['type']) {
            case 'number':
                echo '<input type="number" min="1" max="395" name="' . esc_attr($key) . '" id="' . esc_attr($id) . '" value="' . esc_attr($value) . '" class="small-text"' . $describedBy . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above
                break;
            case 'textarea':
                echo '<textarea name="' . esc_attr($key) . '" id="' . esc_attr($id) . '" rows="4" class="large-text"' . $describedBy . '>' . esc_textarea($value) . '</textarea>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above
                break;
            case 'select':
                echo '<select name="' . esc_attr($key) . '" id="' . esc_attr($id) . '"' . $describedBy . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above
                foreach ($field['options'] ?? [] as $optKey => $optLabel) {
                    echo '<option value="' . esc_attr($optKey) . '"' . selected($value, $optKey, false) . '>' . esc_html($optLabel) . '</option>';
                }
                echo '</select>';
                break;
            default:
                echo '<input type="' . esc_attr($field['type'] === 'url' ? 'url' : 'text') . '" name="' . esc_attr($key) . '" id="' . esc_attr($id) . '" value="' . esc_attr($value) . '" class="regular-text"' . $describedBy . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above
        }
        echo $help . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above
    }
}
