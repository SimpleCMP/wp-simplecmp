<?php
/**
 * Runs when the plugin is deleted in wp-admin.
 *
 * By default all data stays in place: the consent log is the operator's
 * proof of consent (Art. 7(1) GDPR) and the audit trail must outlive a
 * reinstall. Only when "Delete all data on uninstall" is enabled in
 * SimpleCMP → Settings are the tables, options and transients removed.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

function simplecmp_uninstall_site(): void
{
    global $wpdb;

    if (get_option('simplecmp_delete_data_on_uninstall') !== '1') {
        return;
    }

    $tables = [
        'simplecmp_services',
        'simplecmp_themes',
        'simplecmp_translation_overrides',
        'simplecmp_managed_trackers',
        'simplecmp_library_cache',
        'simplecmp_detections',
        'simplecmp_allowed_stylesheet_hosts',
        'simplecmp_config_snapshots',
        'simplecmp_consent_logs',
        'simplecmp_audit_retention_logs',
        'simplecmp_active_settings',
        'simplecmp_publish_locks',
        'simplecmp_publish_events',
    ];
    foreach ($tables as $table) {
        $wpdb->query('DROP TABLE IF EXISTS `' . esc_sql($wpdb->prefix . $table) . '`');
    }

    // The Editor role may have been given the SimpleCMP capability.
    foreach (wp_roles()->role_objects as $simplecmp_role) {
        $simplecmp_role->remove_cap('manage_simplecmp');
    }

    $like = static fn (string $prefix): string => $wpdb->esc_like($prefix) . '%';
    $wpdb->query($wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name = 'wp_simplecmp_version' OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
        $like('simplecmp_'),
        $like('_transient_simplecmp_'),
        $like('_transient_timeout_simplecmp_')
    ));
}

if (is_multisite()) {
    foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $simplecmp_site_id) {
        switch_to_blog((int) $simplecmp_site_id);
        simplecmp_uninstall_site();
        restore_current_blog();
    }
} else {
    simplecmp_uninstall_site();
}

wp_cache_flush();
