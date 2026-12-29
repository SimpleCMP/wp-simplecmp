<?php
/**
 * Plugin Name: SimpleCMP – Consent Manager
 * Plugin URI: https://github.com/SimpleCMP
 * Description: Open-source consent manager with tracker auto-detection, service database, CMS-bridge webhook, and DSGVO-compliant audit trail.
 * Version: 0.1.0
 * Requires at least: 6.3
 * Requires PHP: 8.1
 * Author: SimpleCMP
 * License: BSD-3-Clause
 * License URI: https://opensource.org/licenses/BSD-3-Clause
 * Text Domain: wp-simplecmp
 * Domain Path: /languages
 */

if (!defined('ABSPATH')) {
    exit;
}

define('WP_SIMPLECMP_VERSION', '0.1.0');
define('WP_SIMPLECMP_FILE', __FILE__);
define('WP_SIMPLECMP_DIR', plugin_dir_path(__FILE__));
define('WP_SIMPLECMP_URL', plugin_dir_url(__FILE__));

// The plugin has no runtime dependencies; vendor/ only exists after
// `composer install`. Without it (git checkout, GitHub zip) use a plain
// PSR-4 loader for src/.
if (is_file(WP_SIMPLECMP_DIR . 'vendor/autoload.php')) {
    require_once WP_SIMPLECMP_DIR . 'vendor/autoload.php';
} else {
    spl_autoload_register(static function (string $class): void {
        $prefix = 'SimpleCMP\\WpSimpleCmp\\';
        if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
            return;
        }
        $file = WP_SIMPLECMP_DIR . 'src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    });
}

register_activation_hook(__FILE__, [\SimpleCMP\WpSimpleCmp\Core\Activator::class, 'activate']);
register_deactivation_hook(__FILE__, [\SimpleCMP\WpSimpleCmp\Core\Deactivator::class, 'deactivate']);

// Demo embeds for local testing ([simplecmp_test], [simplecmp_tracker]).
// Not part of the release; enable with define('WP_SIMPLECMP_TEST_SHORTCODES', true).
if (defined('WP_SIMPLECMP_TEST_SHORTCODES') && WP_SIMPLECMP_TEST_SHORTCODES
    && is_file(__DIR__ . '/includes/test-shortcodes.php')
) {
    require_once __DIR__ . '/includes/test-shortcodes.php';
}

\SimpleCMP\WpSimpleCmp\Core\Plugin::getInstance()->boot();
