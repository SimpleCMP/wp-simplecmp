<?php

namespace SimpleCMP\WpSimpleCmp\Frontend;

/**
 * [simplecmp_settings] — a link that opens the consent settings, e.g. in
 * the footer. Visitors must be able to change their decision at any time
 * (Art. 7(3) GDPR); the floating button does that too, this link is for
 * sites that want it in their own layout.
 */
final class Shortcodes
{
    /** Click handler for the links; added with the bundle, which is printed in the head before any content. */
    public const SCRIPT = 'document.addEventListener("click",function(e){var a=e.target.closest&&e.target.closest("[data-simplecmp-show]");if(!a)return;e.preventDefault();if(window.SimpleCMP&&window.SimpleCMP.show){window.SimpleCMP.show();}});';

    public static function register(): void
    {
        add_shortcode('simplecmp_settings', [self::class, 'settingsLink']);
    }

    /**
     * @param array<string, string>|string $atts
     */
    public static function settingsLink($atts = []): string
    {
        $atts = shortcode_atts(['label' => __('Cookie settings', 'simplecmp')], is_array($atts) ? $atts : [], 'simplecmp_settings');
        return '<a href="#" role="button" class="simplecmp-settings-link" data-simplecmp-show>' . esc_html($atts['label']) . '</a>';
    }
}
