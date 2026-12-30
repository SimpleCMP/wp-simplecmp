<?php

namespace SimpleCMP\WpSimpleCmp\Admin\Pages;

use SimpleCMP\WpSimpleCmp\Support\Request;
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

        if (Request::isPost() && Request::post('simplecmp_theme_action') === 'reset'
            && wp_verify_nonce(Request::post('_wpnonce'), 'simplecmp_theme_reset')
        ) {
            $themeRepo->deleteBySite($site);
            $reset = true;
        }

        if (Request::isPost() && wp_verify_nonce(Request::post('_wpnonce'), 'simplecmp_theme_save')) {
            $tokens = wp_json_encode([
                'preset' => Request::post('preset', 'default'),
                'brandColor' => sanitize_hex_color(Request::post('brand_color', '#1a73e8')),
                'surfaceColor' => sanitize_hex_color(Request::post('surface_color', '#ffffff')),
                'position' => isset(ThemeStyles::POSITIONS[Request::post('position')]) ? Request::post('position') : 'bottom-center',
                'tone' => Request::post('tone', 'sie'),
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
            'top-left' => __('Top Left', 'simplecmp'),
            'top-center' => __('Top Center', 'simplecmp'),
            'top-right' => __('Top Right', 'simplecmp'),
            'middle-left' => __('Center Left', 'simplecmp'),
            'middle-center' => __('Center', 'simplecmp'),
            'middle-right' => __('Center Right', 'simplecmp'),
            'bottom-left' => __('Bottom Left', 'simplecmp'),
            'bottom-center' => __('Bottom Center', 'simplecmp'),
            'bottom-right' => __('Bottom Right', 'simplecmp'),
            'top-full' => __('Top, full width', 'simplecmp'),
            'bottom-full' => __('Bottom, full width', 'simplecmp'),
        ];

        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('Theme Designer', 'simplecmp') . '</h1>';

        if ($saved) {
            echo '<div class="notice notice-success"><p>' . esc_html__('Design saved as draft.', 'simplecmp') . '</p></div>';
        }
        if ($reset) {
            echo '<div class="notice notice-info"><p>' . esc_html__('Design reset to the defaults in the draft.', 'simplecmp') . '</p></div>';
        }

        // Buttons in the brand colour carry white text: warn below WCAG AA.
        if ($theme && ThemeStyles::contrast($brandColor, '#ffffff') < 4.5) {
            echo '<div class="notice notice-warning"><p>' . esc_html(sprintf(
                /* translators: %s: contrast ratio, e.g. 2.9 */
                __('The brand colour has a contrast of only %s:1 against white button text. WCAG AA requires 4.5:1 — choose a darker colour.', 'simplecmp'),
                number_format_i18n(ThemeStyles::contrast($brandColor, '#ffffff'), 1)
            )) . '</p></div>';
        }

        echo '<form method="post">';
        wp_nonce_field('simplecmp_theme_save');
        echo '<table class="form-table">';
        echo '<tr><th>' . esc_html__('CSS Framework Preset', 'simplecmp') . '</th><td>';
        echo '<select name="preset">';
        foreach ($presets as $k => $label) {
            echo '<option value="' . esc_attr($k) . '"' . selected($preset, $k, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select></td></tr>';

        echo '<tr><th>' . esc_html__('Brand Color', 'simplecmp') . '</th><td>';
        echo '<input type="color" name="brand_color" value="' . esc_attr($brandColor) . '">';
        echo '</td></tr>';

        echo '<tr><th>' . esc_html__('Surface Color', 'simplecmp') . '</th><td>';
        echo '<input type="color" name="surface_color" value="' . esc_attr($surfaceColor) . '">';
        echo '</td></tr>';

        echo '<tr><th>' . esc_html__('Banner Position', 'simplecmp') . '</th><td>';
        echo '<select name="position">';
        foreach ($positions as $k => $label) {
            echo '<option value="' . esc_attr($k) . '"' . selected($position, $k, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select></td></tr>';

        echo '<tr><th>' . esc_html__('German form of address', 'simplecmp') . '</th><td>';
        echo '<select name="tone">';
        echo '<option value="sie"' . selected($tone, 'sie', false) . '>' . esc_html__('Formal (Sie)', 'simplecmp') . '</option>';
        echo '<option value="du"' . selected($tone, 'du', false) . '>' . esc_html__('Informal (du)', 'simplecmp') . '</option>';
        echo '</select></td></tr>';

        echo '</table>';
        submit_button(__('Save draft', 'simplecmp'));
        echo '</form>';
        echo '<p><a href="' . esc_url(\SimpleCMP\WpSimpleCmp\Frontend\Preview::url()) . '" target="_blank" rel="noopener">' . esc_html__('Open the preview in a new tab', 'simplecmp') . '</a> · '
            . '<a href="' . esc_url(admin_url('admin.php?page=simplecmp')) . '">' . esc_html__('Preview, compliance check and publish', 'simplecmp') . '</a></p>';

        // Reset button
        echo '<form method="post">';
        wp_nonce_field('simplecmp_theme_reset');
        echo '<input type="hidden" name="simplecmp_theme_action" value="reset">';
        echo '<p>' . esc_html__('Reset to default theme settings.', 'simplecmp') . '</p>';
        submit_button(__('Reset to Defaults', 'simplecmp'), 'delete');
        echo '</form>';

        echo '</div>';
    }
}
