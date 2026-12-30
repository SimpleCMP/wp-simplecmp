<?php

namespace SimpleCMP\WpSimpleCmp\Core;

/**
 * Versioned schema migrations.
 *
 * The Activator creates tables with CREATE TABLE IF NOT EXISTS, which
 * never changes an existing table. Each migration here runs once per
 * site, in order, and records its number in `simplecmp_db_version`.
 * Runs on every request until the site is current (cheap option read).
 */
final class Upgrader
{
    public const OPTION = 'simplecmp_db_version';

    /** @return array<int, callable(\wpdb): void> */
    private static function migrations(): array
    {
        return [
            // 1: services.required — technically necessary, no toggle in the banner.
            1 => static function (\wpdb $wpdb): void {
                self::addColumn($wpdb, 'simplecmp_services', 'required', "tinyint(1) NOT NULL DEFAULT 0 AFTER `purposes`");
            },
            // 2: own, never rotated key for visitor hashes, seeded with the
            //    bridge secret that hashed the existing consent-log rows.
            2 => static function (\wpdb $wpdb): void {
                if ((string) get_option(\SimpleCMP\WpSimpleCmp\Service\VisitorUuidHasher::OPTION, '') === '') {
                    // Only rows hashed earlier need the old key; a fresh install
                    // gets a key of its own.
                    $logs = $wpdb->prefix . 'simplecmp_consent_logs';
                    $hasLogs = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $logs)) !== null
                        && (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $logs)) > 0;
                    $secret = $hasLogs ? (new \SimpleCMP\WpSimpleCmp\Service\BridgeSecretProvider())->get() : '';
                    add_option(\SimpleCMP\WpSimpleCmp\Service\VisitorUuidHasher::OPTION, $secret !== '' ? $secret : bin2hex(random_bytes(32)), '', false);
                }
            },
            // 3: draft/publish. The frontend renders the published snapshot
            //    only; a site already in use keeps its configuration live.
            //    A fresh install publishes nothing: the setup assistant
            //    publishes its first version.
            3 => static function (\wpdb $wpdb): void {
                Activator::activate(); // creates simplecmp_publish_events
                $inUse = (string) (new \SimpleCMP\WpSimpleCmp\Service\EffectiveSettingsResolver())->get('simplecmp_enabled', '') === '1'
                    || (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $wpdb->prefix . 'simplecmp_services')) > 0;
                if ($inUse && \SimpleCMP\WpSimpleCmp\Service\PublishService::liveHash() === '') {
                    \SimpleCMP\WpSimpleCmp\Service\PublishService::publish('upgrade', 0, 'Configuration before draft/publish was introduced');
                }
            },
        ];
    }

    public static function latest(): int
    {
        return max(array_keys(self::migrations()));
    }

    public static function maybeUpgrade(): void
    {
        global $wpdb;
        $current = (int) get_option(self::OPTION, 0);
        if ($current >= self::latest()) {
            return;
        }
        // Tables missing (plugin files updated without activation): create first.
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->prefix . 'simplecmp_services')) === null) {
            Activator::activate();
        }
        foreach (self::migrations() as $version => $migration) {
            if ($version <= $current) {
                continue;
            }
            $migration($wpdb);
            update_option(self::OPTION, $version, true);
        }
    }

    private static function addColumn(\wpdb $wpdb, string $table, string $column, string $definition): void
    {
        $table = $wpdb->prefix . $table;
        $exists = $wpdb->get_var($wpdb->prepare('SHOW COLUMNS FROM %i LIKE %s', $table, $column));
        if ($exists === null) {
            // $definition is a fixed column definition from MIGRATIONS; a
            // column type cannot be bound as a placeholder.
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
            $wpdb->query($wpdb->prepare("ALTER TABLE %i ADD COLUMN %i $definition", $table, $column));
        }
    }
}
