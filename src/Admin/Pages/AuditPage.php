<?php

namespace SimpleCMP\WpSimpleCmp\Admin\Pages;

use SimpleCMP\WpSimpleCmp\Database\Repositories\ConfigSnapshotRepository;
use SimpleCMP\WpSimpleCmp\Database\Repositories\PublishEventRepository;
use SimpleCMP\WpSimpleCmp\Service\ConfigState;
use SimpleCMP\WpSimpleCmp\Service\PublishService;
use SimpleCMP\WpSimpleCmp\Service\StateDiff;
use SimpleCMP\WpSimpleCmp\Support\Request;

/**
 * Every published version: who, when, why — with the full configuration,
 * a diff to the version before and a way back. Both tables are
 * append-only; snapshots go only through `wp simplecmp audit-retention`,
 * and never while a consent decision refers to them.
 */
class AuditPage
{
    public static function render(): void
    {
        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('Versions & Audit', 'simplecmp') . '</h1>';

        $version = Request::get('version');
        if (Request::get('action') === 'show' && preg_match('/^[a-f0-9]{64}$/', $version) === 1) {
            self::renderDetail($version);
        } else {
            self::renderList();
        }
        echo '</div>';
    }

    private static function renderList(): void
    {
        global $wpdb;
        $events = new PublishEventRepository($wpdb);
        $page = max(1, Request::int('paged', 1));
        $perPage = 50;
        $rows = $events->findBySite(ConfigState::SITE, $perPage, ($page - 1) * $perPage);
        $total = $events->countBySite(ConfigState::SITE);
        $live = PublishService::liveHash();
        $snapshots = new ConfigSnapshotRepository($wpdb);

        echo '<p class="description">' . esc_html__('Each publish is recorded here and cannot be changed. Every consent decision in the log refers to the version the visitor saw.', 'simplecmp') . '</p>';
        echo '<table class="wp-list-table widefat fixed striped"><thead><tr>'
            . '<th>' . esc_html__('Published', 'simplecmp') . '</th>'
            . '<th>' . esc_html__('By', 'simplecmp') . '</th>'
            . '<th>' . esc_html__('Reason', 'simplecmp') . '</th>'
            . '<th>' . esc_html__('Version', 'simplecmp') . '</th>'
            . '<th>' . esc_html__('Actions', 'simplecmp') . '</th>'
            . '</tr></thead><tbody>';
        if ($rows === []) {
            echo '<tr><td colspan="5">' . esc_html__('Nothing has been published yet.', 'simplecmp') . '</td></tr>';
        }
        foreach ($rows as $row) {
            echo '<tr><td>' . esc_html(mysql2date(get_option('date_format') . ' ' . get_option('time_format'), $row->created_at)) . '</td>'
                . '<td>' . esc_html(self::userName((int) $row->user_id)) . '</td>'
                . '<td>' . esc_html(self::reason($row)) . '</td>'
                . '<td><code>' . esc_html(substr((string) $row->version_hash, 0, 12)) . '</code>'
                . ($row->version_hash === $live ? ' <span class="simplecmp-badge state-curated">' . esc_html__('live', 'simplecmp') . '</span>' : '') . '</td>'
                . '<td>' . ($snapshots->find(ConfigState::SITE, (string) $row->version_hash)
                    ? '<a class="button button-small" href="' . esc_url(add_query_arg(['page' => 'simplecmp-audit', 'action' => 'show', 'version' => $row->version_hash], admin_url('admin.php'))) . '">' . esc_html__('View and compare', 'simplecmp') . '</a>'
                    : '<span class="description">' . esc_html__('Removed by the retention period', 'simplecmp') . '</span>') . '</td></tr>';
        }
        echo '</tbody></table>';

        $pages = (int) ceil($total / $perPage);
        if ($pages > 1) {
            echo '<div class="tablenav"><div class="tablenav-pages">';
            for ($i = 1; $i <= $pages; $i++) {
                echo '<a class="page-numbers' . ($i === $page ? ' current' : '') . '" href="' . esc_url(admin_url('admin.php?page=simplecmp-audit&paged=' . $i)) . '">' . (int) $i . '</a> ';
            }
            echo '</div></div>';
        }

        self::renderUnpublishedSnapshots($events);
    }

    /** Snapshots written before publishing existed (consent logs may refer to them). */
    private static function renderUnpublishedSnapshots(PublishEventRepository $events): void
    {
        global $wpdb;
        $published = array_flip($events->publishedHashes(ConfigState::SITE));
        $older = array_filter(
            (new ConfigSnapshotRepository($wpdb))->findBySite(ConfigState::SITE, 200),
            static fn(object $s): bool => !isset($published[$s->version_hash])
        );
        if ($older === []) {
            return;
        }
        echo '<h2>' . esc_html__('Earlier snapshots', 'simplecmp') . '</h2>';
        echo '<p class="description">' . esc_html__('Recorded by earlier plugin versions without a publish step; kept because consent decisions may refer to them.', 'simplecmp') . '</p><ul>';
        foreach ($older as $snap) {
            echo '<li>' . esc_html(mysql2date(get_option('date_format') . ' ' . get_option('time_format'), $snap->created_at)) . ' — <a href="' . esc_url(add_query_arg(['page' => 'simplecmp-audit', 'action' => 'show', 'version' => $snap->version_hash], admin_url('admin.php'))) . '"><code>' . esc_html(substr((string) $snap->version_hash, 0, 12)) . '</code></a></li>';
        }
        echo '</ul>';
    }

    private static function renderDetail(string $hash): void
    {
        global $wpdb;
        $snapshots = new ConfigSnapshotRepository($wpdb);
        $snapshot = $snapshots->find(ConfigState::SITE, $hash);
        echo '<p><a href="' . esc_url(admin_url('admin.php?page=simplecmp-audit')) . '">&larr; ' . esc_html__('All versions', 'simplecmp') . '</a></p>';
        if (!$snapshot) {
            echo '<div class="notice notice-error"><p>' . esc_html__('Version not found.', 'simplecmp') . '</p></div>';
            return;
        }
        $state = json_decode((string) $snapshot->canonical_json, true);

        // The version published before this one, for the comparison.
        $previous = null;
        $events = (new PublishEventRepository($wpdb))->findBySite(ConfigState::SITE, 1000);
        foreach ($events as $i => $event) {
            if ($event->version_hash === $hash) {
                foreach (array_slice($events, $i + 1) as $older) {
                    if ($older->version_hash !== $hash) {
                        $previous = $snapshots->find(ConfigState::SITE, $older->version_hash);
                        break;
                    }
                }
                break;
            }
        }
        if ($previous === null) {
            $previous = $snapshots->findPrevious(ConfigState::SITE, $hash);
        }
        $previousState = $previous ? json_decode((string) $previous->canonical_json, true) : null;

        echo '<h2>' . esc_html(sprintf(/* translators: %s: short version id */ __('Version %s', 'simplecmp'), substr($hash, 0, 12))) . '</h2>';
        echo '<p>' . esc_html(sprintf(
            /* translators: 1: date and time, 2: user name */
            __('Stored on %1$s by %2$s.', 'simplecmp'),
            mysql2date(get_option('date_format') . ' ' . get_option('time_format'), $snapshot->created_at),
            self::userName((int) $snapshot->creator_be_user)
        )) . ' <code>' . esc_html($hash) . '</code></p>';

        if (ConfigState::isComplete($state) && $hash !== PublishService::liveHash()) {
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
            wp_nonce_field('simplecmp_restore');
            echo '<input type="hidden" name="action" value="simplecmp_restore"><input type="hidden" name="version" value="' . esc_attr($hash) . '">';
            submit_button(__('Restore this version as draft', 'simplecmp'), 'secondary', 'submit', false);
            echo ' <span class="description">' . esc_html__('Replaces the current draft; it goes live only when you publish.', 'simplecmp') . '</span></form>';
        }

        if (is_array($previousState) && ConfigState::isComplete($state)) {
            echo '<h3>' . esc_html__('Changes compared with the version before', 'simplecmp') . '</h3><ul class="ul-disc">';
            foreach (StateDiff::summary(ConfigState::isComplete($previousState) ? $previousState : null, $state) as $line) {
                echo '<li>' . esc_html($line) . '</li>';
            }
            echo '</ul>';
        }
        if (is_array($previousState)) {
            $diff = wp_text_diff(
                (string) wp_json_encode($previousState, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                (string) wp_json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                // Only the changed lines with a little context, not the whole configuration.
                ['title_left' => __('Version before', 'simplecmp'), 'title_right' => __('This version', 'simplecmp'), 'leading_context_lines' => 3, 'trailing_context_lines' => 3]
            );
            echo '<details open><summary>' . esc_html__('Line-by-line comparison', 'simplecmp') . '</summary>';
            echo $diff !== '' ? wp_kses_post($diff) : '<p>' . esc_html__('No differences.', 'simplecmp') . '</p>';
            echo '</details>';
        }

        echo '<details><summary>' . esc_html__('Complete configuration', 'simplecmp') . '</summary>';
        echo '<pre class="simplecmp-json">' . esc_html((string) wp_json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '</pre></details>';
    }

    private static function reason(object $event): string
    {
        $triggers = [
            'publish' => __('Published', 'simplecmp'),
            'setup' => __('Setup assistant', 'simplecmp'),
            'cli' => __('WP-CLI', 'simplecmp'),
            'upgrade' => __('Plugin update', 'simplecmp'),
        ];
        $label = $triggers[$event->trigger_event] ?? (string) $event->trigger_event;
        return $event->note !== '' && $event->note !== $label ? $label . ': ' . $event->note : $label;
    }

    private static function userName(int $userId): string
    {
        $user = $userId ? get_userdata($userId) : null;
        return $user ? $user->display_name : __('the system', 'simplecmp');
    }
}
