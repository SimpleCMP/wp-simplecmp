<?php

namespace SimpleCMP\WpSimpleCmp\Admin;

use SimpleCMP\WpSimpleCmp\Core\Capability;
use SimpleCMP\WpSimpleCmp\Frontend\LiveConfig;

/**
 * Until SimpleCMP is set up, the dashboard and the plugin list point to
 * the setup assistant — after activation nothing is live, and nothing on
 * the screen would otherwise say what to do next.
 */
final class SetupNotice
{
    public const OPTION = 'simplecmp_setup_completed';

    public static function register(): void
    {
        add_action('admin_notices', [self::class, 'render']);
    }

    /** Assistant finished, or a configuration with the banner on was published another way. */
    public static function completed(): bool
    {
        return (string) get_option(self::OPTION, '') !== ''
            || LiveConfig::setting('simplecmp_enabled', '0') === '1';
    }

    public static function markCompleted(): void
    {
        update_option(self::OPTION, (string) time(), false);
    }

    public static function render(): void
    {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || !in_array($screen->id, ['dashboard', 'plugins'], true)) {
            return;
        }
        if (!current_user_can(Capability::MANAGE) || self::completed()) {
            return;
        }
        echo '<div class="notice notice-info"><p><strong>' . esc_html__('SimpleCMP is installed but not set up yet.', 'simplecmp') . '</strong> '
            . esc_html__('No consent banner is shown and nothing is blocked until you finish the setup.', 'simplecmp') . ' '
            . '<a class="button button-primary" href="' . esc_url(admin_url('admin.php?page=simplecmp-setup')) . '">' . esc_html__('Start the setup assistant', 'simplecmp') . '</a></p></div>';
    }
}
