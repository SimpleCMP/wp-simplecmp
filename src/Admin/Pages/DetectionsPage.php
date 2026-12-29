<?php

namespace SimpleCMP\WpSimpleCmp\Admin\Pages;

use SimpleCMP\WpSimpleCmp\Support\Request;
use SimpleCMP\WpSimpleCmp\Database\Repositories\DetectionRepository;
use SimpleCMP\WpSimpleCmp\Service\DetectionListPresenter;

class DetectionsPage
{
    public static function render(): void
    {
        global $wpdb;
        $repo = new DetectionRepository($wpdb);
        $presenter = new DetectionListPresenter();

        $action = sanitize_key(Request::get('action', 'list'));
        if ($action === 'discover') {
            DiscoverPage::render();
            return;
        }
        // The bulk form posts its choice as `bulk_action`.
        if (Request::isPost() && Request::post('bulk_action') !== '') {
            $action = sanitize_key(Request::post('bulk_action'));
        }
        $nonce = Request::post('_wpnonce', Request::get('_wpnonce'));

        if ($action && $nonce && wp_verify_nonce($nonce, 'simplecmp_action')) {
            self::handleAction($action, $repo);
        }

        $filter = Request::get('filter', 'pending');
        $dismissed = $filter === 'dismissed';

        $page = max(1, Request::int('paged', 1));
        $perPage = 50;
        $offset = ($page - 1) * $perPage;

        $detections = $repo->findAll([
            'dismissed' => $dismissed,
            'limit' => $perPage,
            'offset' => $offset,
        ]);

        $total = $repo->countAll(['dismissed' => $dismissed]);
        $totalPages = ceil($total / $perPage);

        echo '<div class="wrap">';
        echo '<h1 class="wp-heading-inline">' . esc_html__('Detections', 'wp-simplecmp') . '</h1>';
        echo '<a href="' . esc_url(admin_url('admin.php?page=simplecmp&action=discover')) . '" class="page-title-action">' . esc_html__('Discover Trackers', 'wp-simplecmp') . '</a>';
        echo '<hr class="wp-header-end">';

        // Filter tabs
        $filters = [
            'pending' => __('Pending', 'wp-simplecmp'),
            'dismissed' => __('Dismissed', 'wp-simplecmp'),
        ];
        echo '<ul class="subsubsub">';
        foreach ($filters as $key => $label) {
            $current = $filter === $key ? ' current' : '';
            $count = $repo->countAll(['dismissed' => $key === 'dismissed']);
            echo '<li><a href="' . esc_url(admin_url("admin.php?page=simplecmp&filter={$key}")) . '" class="' . esc_attr($current) . '">' . esc_html($label) . ' <span class="count">(' . (int) $count . ')</span></a> |</li>';
        }
        echo '</ul>';

        // Bulk actions form
        echo '<form method="post" action="' . esc_url(admin_url('admin.php?page=simplecmp&filter=' . $filter)) . '">';
        wp_nonce_field('simplecmp_action');

        echo '<div class="tablenav top">';
        echo '<div class="alignleft actions bulkactions">';
        echo '<select name="bulk_action">';
        echo '<option value="">' . esc_html__('Bulk Actions', 'wp-simplecmp') . '</option>';
        if ($filter === 'pending') {
            echo '<option value="bulk_dismiss">' . esc_html__('Dismiss', 'wp-simplecmp') . '</option>';
        } else {
            echo '<option value="bulk_undismiss">' . esc_html__('Restore', 'wp-simplecmp') . '</option>';
            echo '<option value="bulk_purge">' . esc_html__('Delete Permanently', 'wp-simplecmp') . '</option>';
        }
        echo '</select>';
        submit_button(__('Apply', 'wp-simplecmp'), 'secondary', 'do_bulk', false);
        echo '</div>';

        // Pagination
        if ($totalPages > 1) {
            echo '<div class="tablenav-pages">';
            echo '<span class="displaying-num">' . esc_html(sprintf(/* translators: %s: number of list entries */ _n('%s item', '%s items', $total, 'wp-simplecmp'), number_format_i18n($total))) . '</span>';
            for ($i = 1; $i <= $totalPages; $i++) {
                $cls = $i === $page ? 'current' : '';
                echo '<a class="page-numbers ' . esc_attr($cls) . '" href="' . esc_url(admin_url("admin.php?page=simplecmp&filter={$filter}&paged={$i}")) . '">' . (int) $i . '</a>';
            }
            echo '</div>';
        }
        echo '</div>';

        echo '<table class="wp-list-table widefat fixed striped">';
        echo '<thead><tr>';
        echo '<td class="manage-column column-cb check-column"><input type="checkbox"></td>';
        echo '<th>' . esc_html__('State', 'wp-simplecmp') . '</th>';
        echo '<th>' . esc_html__('Identifier', 'wp-simplecmp') . '</th>';
        echo '<th>' . esc_html__('Kind', 'wp-simplecmp') . '</th>';
        echo '<th>' . esc_html__('Origin', 'wp-simplecmp') . '</th>';
        echo '<th>' . esc_html__('Page', 'wp-simplecmp') . '</th>';
        echo '<th>' . esc_html__('Occurrences', 'wp-simplecmp') . '</th>';
        echo '<th>' . esc_html__('Last Seen', 'wp-simplecmp') . '</th>';
        echo '<th>' . esc_html__('Actions', 'wp-simplecmp') . '</th>';
        echo '</tr></thead><tbody>';

        if (empty($detections)) {
            echo '<tr><td colspan="9">' . esc_html__('No detections found.', 'wp-simplecmp') . '</td></tr>';
        }

        foreach ($detections as $detection) {
            $state = $presenter->determineState($detection);
            $stateLabel = [
                'curated' => __('Curated', 'wp-simplecmp'),
                'recognised' => __('Recognised', 'wp-simplecmp'),
                'unknown' => __('Unknown', 'wp-simplecmp'),
                'dismissed' => __('Dismissed', 'wp-simplecmp'),
            ][$state] ?? $state;

            $stateClass = 'state-' . $state;

            echo '<tr>';
            echo '<th class="check-column"><input type="checkbox" name="ids[]" value="' . (int) $detection->id . '"></th>';
            echo '<td><span class="simplecmp-badge ' . esc_attr($stateClass) . '">' . esc_html($stateLabel) . '</span></td>';
            echo '<td>' . esc_html($detection->identifier) . '</td>';
            echo '<td>' . esc_html($detection->kind) . '</td>';
            echo '<td>' . esc_html($detection->origin ?? '-') . '</td>';
            echo '<td>' . esc_html(wp_parse_url($detection->page_url ?? '', PHP_URL_PATH) ?? '-') . '</td>';
            echo '<td>' . (int) $detection->occurrences . '</td>';
            echo '<td>' . esc_html($detection->last_seen ? wp_date('Y-m-d H:i', $detection->last_seen) : '-') . '</td>';
            echo '<td>';

            if ($state === 'recognised') {
                echo '<a href="' . esc_url(wp_nonce_url(admin_url("admin.php?page=simplecmp&action=approve&id={$detection->id}"), 'simplecmp_action')) . '" class="button button-small">' . esc_html__('Approve', 'wp-simplecmp') . '</a> ';
            }
            if ($state === 'unknown') {
                echo '<a href="' . esc_url(admin_url("admin.php?page=simplecmp-services&action=new&detection={$detection->id}")) . '" class="button button-small">' . esc_html__('Curate', 'wp-simplecmp') . '</a> ';
            }
            if ($state !== 'dismissed') {
                echo '<a href="' . esc_url(wp_nonce_url(admin_url("admin.php?page=simplecmp&action=dismiss&id={$detection->id}"), 'simplecmp_action')) . '" class="button button-small">' . esc_html__('Dismiss', 'wp-simplecmp') . '</a>';
            } else {
                echo '<a href="' . esc_url(wp_nonce_url(admin_url("admin.php?page=simplecmp&action=undismiss&id={$detection->id}"), 'simplecmp_action')) . '" class="button button-small">' . esc_html__('Restore', 'wp-simplecmp') . '</a> ';
                echo '<a href="' . esc_url(wp_nonce_url(admin_url("admin.php?page=simplecmp&action=purge&id={$detection->id}"), 'simplecmp_action')) . '" class="button button-small" onclick="return confirm(\'' . esc_js(__('Delete permanently?', 'wp-simplecmp')) . '\')">' . esc_html__('Delete', 'wp-simplecmp') . '</a>';
            }

            echo '</td></tr>';
        }

        echo '</tbody></table>';
        echo '</form>';
        echo '</div>';
    }

    private static function handleAction(string $action, DetectionRepository $repo): void
    {
        $id = Request::int('id');

        switch ($action) {
            case 'dismiss':
                $repo->dismiss($id);
                break;
            case 'undismiss':
                $repo->undismiss($id);
                break;
            case 'purge':
                $repo->purge($id);
                break;
            case 'bulk_dismiss':
                $ids = Request::postIds('ids');
                $repo->bulkDismiss($ids);
                break;
            case 'bulk_undismiss':
                $ids = Request::postIds('ids');
                foreach ($ids as $id) $repo->undismiss($id);
                break;
            case 'bulk_purge':
                $ids = Request::postIds('ids');
                $repo->bulkPurge($ids);
                break;
            case 'approve':
                // Approve: create service from library based on detection
                self::approveDetection($id);
                break;
        }
    }

    private static function approveDetection(int $detectionId): void
    {
        global $wpdb;
        $repo = new DetectionRepository($wpdb);
        $detection = $repo->findById($detectionId);

        if (!$detection) return;

        $serviceCurator = new \SimpleCMP\WpSimpleCmp\Service\ServiceCurator();
        $library = new \SimpleCMP\WpSimpleCmp\Library\ServicesLibrary();

        // Cookies match by name (plain, /regex/ or {name, requireOrigin}),
        // resources by host and path: a path-scoped origin beats a host
        // match, so a Maps embed adopts Google Maps rather than Google.
        $isCookie = $detection->kind === 'cookie';
        [$host, $path] = $isCookie
            ? ['', null]
            : \SimpleCMP\WpSimpleCmp\Service\LibraryMatcher::hostAndPath((string) $detection->identifier, $detection->origin ?: null);

        $bestId = null;
        $bestRank = \SimpleCMP\WpSimpleCmp\Service\LibraryMatcher::NONE;
        foreach ($library->all() as $entry) {
            $matches = $entry['matches'] ?? [];
            if ($isCookie) {
                if (\SimpleCMP\WpSimpleCmp\Service\LibraryMatcher::cookieMatches((string) $detection->identifier, $matches['cookies'] ?? [])) {
                    $bestId = $entry['service_id'] ?? null;
                    break;
                }
                continue;
            }
            $rank = \SimpleCMP\WpSimpleCmp\Service\LibraryMatcher::rank($host, $path, array_merge($matches['origins'] ?? [], $matches['aliasOrigins'] ?? []));
            if ($rank > $bestRank) {
                $bestRank = $rank;
                $bestId = $entry['service_id'] ?? null;
                if ($rank === \SimpleCMP\WpSimpleCmp\Service\LibraryMatcher::PATH) {
                    break;
                }
            }
        }
        if ($bestId) {
            $serviceCurator->adoptFromLibrary($bestId);
        }
    }
}
