<?php

namespace SimpleCMP\WpSimpleCmp\Admin\Pages;

use SimpleCMP\WpSimpleCmp\Database\Repositories\ThemeRepository;
use SimpleCMP\WpSimpleCmp\Database\Repositories\TranslationOverrideRepository;
use SimpleCMP\WpSimpleCmp\Frontend\ThemeStyles;

class ThemeDesignerPage
{
    public static function render(): void
    {
        global $wpdb;
        $themeRepo = new ThemeRepository($wpdb);
        $overrideRepo = new TranslationOverrideRepository($wpdb);

        $site = 'default';
        $saved = false;
        $reset = false;

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['simplecmp_theme_action'] ?? '') === 'reset'
            && wp_verify_nonce($_POST['_wpnonce'] ?? '', 'simplecmp_theme_reset')
        ) {
            $themeRepo->deleteBySite($site);
            $reset = true;
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && wp_verify_nonce($_POST['_wpnonce'] ?? '', 'simplecmp_theme_save')) {
            $tokens = wp_json_encode([
                'preset' => sanitize_text_field($_POST['preset'] ?? 'default'),
                'brandColor' => sanitize_hex_color($_POST['brand_color'] ?? '#1a73e8'),
                'surfaceColor' => sanitize_hex_color($_POST['surface_color'] ?? '#ffffff'),
                'position' => isset(ThemeStyles::POSITIONS[$_POST['position'] ?? '']) ? $_POST['position'] : 'bottom-center',
                'tone' => sanitize_text_field($_POST['tone'] ?? 'sie'),
            ], JSON_UNESCAPED_UNICODE);

            $themeRepo->upsert($site, $tokens);
            $saved = true;
        }

        $theme = $themeRepo->findBySite($site);
        $tokens = $theme ? json_decode($theme->tokens, true) : [];

        $preset = $tokens['preset'] ?? 'default';
        $brandColor = $tokens['brandColor'] ?? '#1a73e8';
        $surfaceColor = $tokens['surfaceColor'] ?? '#ffffff';
        $position = $tokens['position'] ?? 'bottom-center';
        $position = ThemeStyles::LEGACY_POSITIONS[$position] ?? $position;
        $tone = $tokens['tone'] ?? 'sie';

        $presets = ['default' => 'Default', 'bootstrap5' => 'Bootstrap 5', 'tailwind' => 'Tailwind', 'bulma' => 'Bulma', 'pico' => 'Pico'];
        $positions = [
            'top-left' => __('Top Left', 'wp-simplecmp'),
            'top-center' => __('Top Center', 'wp-simplecmp'),
            'top-right' => __('Top Right', 'wp-simplecmp'),
            'middle-left' => __('Center Left', 'wp-simplecmp'),
            'middle-center' => __('Center', 'wp-simplecmp'),
            'middle-right' => __('Center Right', 'wp-simplecmp'),
            'bottom-left' => __('Bottom Left', 'wp-simplecmp'),
            'bottom-center' => __('Bottom Center', 'wp-simplecmp'),
            'bottom-right' => __('Bottom Right', 'wp-simplecmp'),
            'top-full' => __('Top, full width', 'wp-simplecmp'),
            'bottom-full' => __('Bottom, full width', 'wp-simplecmp'),
        ];

        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('Theme Designer', 'wp-simplecmp') . '</h1>';

        if ($saved) {
            echo '<div class="notice notice-success"><p>' . esc_html__('Theme saved.', 'wp-simplecmp') . '</p></div>';
        }
        if ($reset) {
            echo '<div class="notice notice-info"><p>' . esc_html__('Theme reset to defaults.', 'wp-simplecmp') . '</p></div>';
        }

        // Buttons in the brand colour carry white text: warn below WCAG AA.
        if ($theme && ThemeStyles::contrast($brandColor, '#ffffff') < 4.5) {
            echo '<div class="notice notice-warning"><p>' . esc_html(sprintf(
                /* translators: %s: contrast ratio, e.g. 2.9 */
                __('The brand colour has a contrast of only %s:1 against white button text. WCAG AA requires 4.5:1 — choose a darker colour.', 'wp-simplecmp'),
                number_format_i18n(ThemeStyles::contrast($brandColor, '#ffffff'), 1)
            )) . '</p></div>';
        }

        echo '<form method="post">';
        wp_nonce_field('simplecmp_theme_save');
        echo '<table class="form-table">';
        echo '<tr><th>' . esc_html__('CSS Framework Preset', 'wp-simplecmp') . '</th><td>';
        echo '<select name="preset">';
        foreach ($presets as $k => $label) {
            echo '<option value="' . esc_attr($k) . '"' . selected($preset, $k, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select></td></tr>';

        echo '<tr><th>' . esc_html__('Brand Color', 'wp-simplecmp') . '</th><td>';
        echo '<input type="color" name="brand_color" value="' . esc_attr($brandColor) . '">';
        echo '</td></tr>';

        echo '<tr><th>' . esc_html__('Surface Color', 'wp-simplecmp') . '</th><td>';
        echo '<input type="color" name="surface_color" value="' . esc_attr($surfaceColor) . '">';
        echo '</td></tr>';

        echo '<tr><th>' . esc_html__('Banner Position', 'wp-simplecmp') . '</th><td>';
        echo '<select name="position">';
        foreach ($positions as $k => $label) {
            echo '<option value="' . esc_attr($k) . '"' . selected($position, $k, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select></td></tr>';

        echo '<tr><th>' . esc_html__('Address Tone', 'wp-simplecmp') . '</th><td>';
        echo '<select name="tone">';
        echo '<option value="sie"' . selected($tone, 'sie', false) . '>Sie</option>';
        echo '<option value="du"' . selected($tone, 'du', false) . '>Du</option>';
        echo '</select></td></tr>';

        echo '</table>';
        submit_button(__('Save Theme', 'wp-simplecmp'));
        echo '</form>';

        // Reset button
        echo '<form method="post">';
        wp_nonce_field('simplecmp_theme_reset');
        echo '<input type="hidden" name="simplecmp_theme_action" value="reset">';
        echo '<p>' . esc_html__('Reset to default theme settings.', 'wp-simplecmp') . '</p>';
        submit_button(__('Reset to Defaults', 'wp-simplecmp'), 'delete');
        echo '</form>';

        echo '</div>';
    }
}
