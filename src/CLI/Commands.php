<?php

namespace SimpleCMP\WpSimpleCmp\CLI;

use SimpleCMP\WpSimpleCmp\Service\BridgeSecretProvider;
use SimpleCMP\WpSimpleCmp\Database\Repositories\ConfigSnapshotRepository;
use SimpleCMP\WpSimpleCmp\Database\Repositories\AuditRetentionLogRepository;
use SimpleCMP\WpSimpleCmp\Database\Repositories\ConsentLogRepository;
use SimpleCMP\WpSimpleCmp\Service\VisitorAuskunftService;

class Commands
{
    public static function register(): void
    {
        \WP_CLI::add_command('simplecmp generate-bridge-secret', [self::class, 'generateBridgeSecret']);
        \WP_CLI::add_command('simplecmp publish', [self::class, 'publish']);
        \WP_CLI::add_command('simplecmp status', [self::class, 'status']);
        \WP_CLI::add_command('simplecmp audit-retention', [self::class, 'auditRetention']);
        \WP_CLI::add_command('simplecmp export-audit', [self::class, 'exportAudit']);
    }

    /**
     * Generate a fresh bridge secret for HMAC webhook authentication.
     *
     * ## OPTIONS
     *
     * [--force]
     * : Overwrite existing secret
     *
     * ## EXAMPLES
     *
     *     wp simplecmp generate-bridge-secret
     *     wp simplecmp generate-bridge-secret --force
     */
    public static function generateBridgeSecret(array $args, array $assocArgs): void
    {
        $provider = new BridgeSecretProvider();

        if ($provider->hasSecret() && empty($assocArgs['force'])) {
            \WP_CLI::warning('Bridge secret already exists. Use --force to overwrite.');
            return;
        }

        $secret = $provider->generate();

        \WP_CLI::success('Bridge secret generated: ' . $secret);
        \WP_CLI::log('Add to wp-config.php: define(\'SIMPLECMP_BRIDGE_SECRET\', \'' . $secret . '\');');
    }

    /**
     * Publish the draft: the current configuration goes live and is stored
     * as an audit snapshot.
     *
     * ## OPTIONS
     *
     * [--note=<note>]
     * : Reason for the change, stored in the publish log.
     *
     * ## EXAMPLES
     *
     *     wp simplecmp publish --note="Vimeo added"
     */
    public static function publish(array $args, array $assocArgs): void
    {
        if (!\SimpleCMP\WpSimpleCmp\Service\PublishService::hasUnpublishedChanges()) {
            \WP_CLI::log('Nothing to publish. Live version: ' . \SimpleCMP\WpSimpleCmp\Service\PublishService::liveHash());
            return;
        }
        $hash = \SimpleCMP\WpSimpleCmp\Service\PublishService::publish('cli', get_current_user_id(), (string) ($assocArgs['note'] ?? ''));
        \WP_CLI::success('Published. Version: ' . $hash);
    }

    /**
     * Show the live version and whether the draft has unpublished changes.
     *
     * ## EXAMPLES
     *
     *     wp simplecmp status
     */
    public static function status(array $args, array $assocArgs): void
    {
        $live = \SimpleCMP\WpSimpleCmp\Service\PublishService::liveHash();
        \WP_CLI::log('Live version: ' . ($live !== '' ? $live : '(nothing published)'));
        \WP_CLI::log('Unpublished changes: ' . (\SimpleCMP\WpSimpleCmp\Service\PublishService::hasUnpublishedChanges() ? 'yes' : 'no'));
    }

    /**
     * Run DSGVO retention on audit tables.
     *
     * ## OPTIONS
     *
     * --target=<target>
     * : Table to clean: consent-log, config-snapshot, all
     *
     * --keep-days=<days>
     * : Minimum retention in days
     *
     * --reason=<reason>
     * : Legal reason (min 30 chars)
     *
     * [--site=<site>]
     * : Site identifier (default: 'default')
     *
     * [--dry-run]
     * : Count only, no actual deletion
     *
     * [--i-know-what-i-do]
     * : Required safety flag
     *
     * [--allow-aggressive-retention]
     * : Allow keep-days under 90
     *
     * ## EXAMPLES
     *
     *     wp simplecmp audit-retention --target=all --keep-days=1095 --reason="DSGVO Art. 5 (1) (e) — 3 years retention" --i-know-what-i-do
     */
    public static function auditRetention(array $args, array $assocArgs): void
    {
        $target = $assocArgs['target'] ?? '';
        $keepDays = (int) ($assocArgs['keep-days'] ?? 0);
        $reason = $assocArgs['reason'] ?? '';
        $site = $assocArgs['site'] ?? 'default';
        $dryRun = isset($assocArgs['dry-run']);
        $confirmed = isset($assocArgs['i-know-what-i-do']);
        $aggressive = isset($assocArgs['allow-aggressive-retention']);

        if (!in_array($target, ['consent-log', 'config-snapshot', 'all'], true)) {
            \WP_CLI::error('--target must be one of: consent-log, config-snapshot, all');
        }

        if ($keepDays < 90 && !$aggressive) {
            \WP_CLI::error('keep-days under 90 requires --allow-aggressive-retention');
        }

        if (strlen($reason) < 30) {
            \WP_CLI::error('--reason must be at least 30 characters');
        }

        if (!$confirmed) {
            \WP_CLI::error('--i-know-what-i-do is required');
        }

        $cutoff = time() - ($keepDays * 86400);
        $invokedBy = wp_get_current_user()->user_login ?: 'cli';

        global $wpdb;
        $retentionLogRepo = new AuditRetentionLogRepository($wpdb);

        // Consent-log rows older than the cutoff. (This used to delete every
        // row of the site, whatever --keep-days said.)
        if (in_array($target, ['consent-log', 'all'], true)) {
            $consentLogRepo = new ConsentLogRepository($wpdb);
            $count = $dryRun
                ? $consentLogRepo->countOlderThan($site, $cutoff)
                : $consentLogRepo->deleteOlderThanForSite($site, $cutoff);
            \WP_CLI::log(sprintf('%s: %d consent-log rows older than %d days (site=%s)', $dryRun ? 'Would delete' : 'Deleted', $count, $keepDays, $site));
            $retentionLogRepo->log([
                'target_table' => 'consent_log',
                'target_site' => $site,
                'rows_deleted' => $dryRun ? 0 : $count,
                'keep_days' => $keepDays,
                'oldest_kept_crdate' => $cutoff,
                'invoked_by' => $invokedBy,
                'invocation_reason' => $reason,
                'dry_run' => $dryRun ? 1 : 0,
            ]);
        }

        // Snapshots older than the cutoff that no remaining consent-log row
        // refers to; the newest snapshot (live configuration) always stays.
        // Runs after the consent-log step, so --target=all frees snapshots
        // whose last decisions were just removed.
        if (in_array($target, ['config-snapshot', 'all'], true)) {
            $snapshotRepo = new ConfigSnapshotRepository($wpdb);
            $ids = $snapshotRepo->findExpendable($site, $cutoff, \SimpleCMP\WpSimpleCmp\Service\PublishService::liveHash());
            $count = $dryRun ? count($ids) : $snapshotRepo->deleteIds($ids);
            \WP_CLI::log(sprintf('%s: %d config snapshots older than %d days without consent-log references (site=%s)', $dryRun ? 'Would delete' : 'Deleted', $count, $keepDays, $site));
            $retentionLogRepo->log([
                'target_table' => 'config_snapshot',
                'target_site' => $site,
                'rows_deleted' => $dryRun ? 0 : $count,
                'keep_days' => $keepDays,
                'oldest_kept_crdate' => $cutoff,
                'invoked_by' => $invokedBy,
                'invocation_reason' => $reason,
                'dry_run' => $dryRun ? 1 : 0,
            ]);
        }

        \WP_CLI::success('Retention complete.');
    }

    /**
     * Export audit bundle as JSON or CSV.
     *
     * ## OPTIONS
     *
     * --site=<site>
     * : Site identifier
     *
     * [--snapshot=<hash>]
     * : Export specific snapshot + decisions
     *
     * [--visitor=<uuid>]
     * : Export by visitor UUID (CLI-mediated Auskunft)
     *
     * [--since=<date>]
     * : Date range start (Y-m-d)
     *
     * --format=<format>
     * : json or csv
     *
     * [--output=<file>]
     * : Output file path
     *
     * ## EXAMPLES
     *
     *     wp simplecmp export-audit --site=default --snapshot=abcdef --format=json
     *     wp simplecmp export-audit --site=default --visitor=00000000-... --format=csv --output=/tmp/auskunft.csv
     */
    public static function exportAudit(array $args, array $assocArgs): void
    {
        $site = $assocArgs['site'] ?? '';
        $format = $assocArgs['format'] ?? 'json';
        $output = null;
        $outputPath = $assocArgs['output'] ?? null;

        if (empty($site)) {
            \WP_CLI::error('--site is required');
        }

        global $wpdb;
        $snapshotRepo = new ConfigSnapshotRepository($wpdb);

        $export = [
            'schemaVersion' => 1,
            'exportedAt' => wp_date('c'),
            'exportedBy' => 'cli:' . wp_get_current_user()->user_login,
            'filter' => [
                'site' => $site,
            ],
        ];

        $since = null;
        if (!empty($assocArgs['since'])) {
            $since = strtotime((string) $assocArgs['since'] . ' 00:00:00');
            if ($since === false) {
                \WP_CLI::error('--since must be a date (Y-m-d)');
            }
        }
        if (!in_array($format, ['json', 'csv'], true)) {
            \WP_CLI::error('--format must be json or csv');
        }

        // Snapshots: one by hash, else all of the site.
        $rows = !empty($assocArgs['snapshot'])
            ? array_filter([$snapshotRepo->find($site, (string) $assocArgs['snapshot'])])
            : $snapshotRepo->findBySite($site, 100000);
        $export['snapshots'] = array_values(array_map(static fn ($s) => [
            'id' => (int) $s->id,
            'version_hash' => $s->version_hash,
            'trigger' => $s->trigger_event,
            'created_at' => $s->created_at,
            'canonical' => json_decode($s->canonical_json, true),
        ], $rows));

        // Who published which version when, and why.
        $export['publishEvents'] = array_values(array_map(static fn ($e) => [
            'created_at' => $e->created_at,
            'version_hash' => $e->version_hash,
            'trigger' => $e->trigger_event,
            'user' => $e->user_id ? (get_userdata((int) $e->user_id)->user_login ?? ('#' . (int) $e->user_id)) : null,
            'note' => $e->note,
        ], (new \SimpleCMP\WpSimpleCmp\Database\Repositories\PublishEventRepository($wpdb))->findBySite($site, 100000)));

        // Decisions: by visitor (Art. 15), by snapshot, and/or since a date.
        $visitorHash = !empty($assocArgs['visitor']) ? (new \SimpleCMP\WpSimpleCmp\Service\VisitorUuidHasher())->hash(strtolower(trim((string) $assocArgs['visitor']))) : null;
        $decisions = (new ConsentLogRepository($wpdb))->findForExport($site, $visitorHash, $since);
        if (!empty($assocArgs['snapshot'])) {
            $decisions = array_filter($decisions, static fn ($d) => $d->version_hash === $assocArgs['snapshot']);
        }
        $export['filter'] += array_filter([
            'snapshot' => $assocArgs['snapshot'] ?? null,
            'visitor' => $visitorHash !== null ? 'hashed' : null,
            'since' => $assocArgs['since'] ?? null,
        ]);
        $export['decisions'] = array_values(array_map(static fn ($d) => [
            'created_at' => $d->created_at,
            'version_hash' => $d->version_hash,
            'decision_type' => $d->decision_type,
            'decisions' => json_decode($d->decisions_json, true),
            'ua_family' => $d->ua_family,
            'page_host' => $d->page_url_host,
        ], $decisions));

        if ($format === 'csv') {
            $output = self::csvLine(['created_at', 'version_hash', 'decision_type', 'service', 'granted', 'ua_family', 'page_host']);
            foreach ($export['decisions'] as $d) {
                foreach ((array) $d['decisions'] as $service => $granted) {
                    $output .= self::csvLine([$d['created_at'], $d['version_hash'], $d['decision_type'], $service, $granted ? '1' : '0', $d['ua_family'], $d['page_host']]);
                }
            }
        }

        $output ??= json_encode($export, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($outputPath) {
            file_put_contents($outputPath, $output);
            \WP_CLI::success('Exported to ' . $outputPath);
        } else {
            \WP_CLI::log($output);
        }
    }

    /** One RFC 4180 line; cells starting with = + - @ are prefixed against spreadsheet formula injection. */
    private static function csvLine(array $cells): string
    {
        return implode(',', array_map(static function ($cell): string {
            $cell = (string) $cell;
            if ($cell !== '' && strpbrk($cell[0], '=+-@') !== false) {
                $cell = "'" . $cell;
            }
            return preg_match('/[",\r\n]/', $cell) ? '"' . str_replace('"', '""', $cell) . '"' : $cell;
        }, $cells)) . "\n";
    }
}
