<?php

namespace SimpleCMP\WpSimpleCmp\Admin\Pages;

use SimpleCMP\WpSimpleCmp\Support\Request;
use SimpleCMP\WpSimpleCmp\Database\Repositories\ServiceRepository;
use SimpleCMP\WpSimpleCmp\Service\RegistryListPresenter;
use SimpleCMP\WpSimpleCmp\Service\ServiceCurator;

class ServicesPage
{
    public static function render(): void
    {
        global $wpdb;
        $repo = new ServiceRepository($wpdb);
        $presenter = new RegistryListPresenter();

        $curator = new ServiceCurator();
        $action = sanitize_key(Request::get('action', ''));

        if ($action === 'new' || $action === 'edit') {
            echo '<div class="wrap"><h1>' . esc_html__('Services', 'wp-simplecmp') . '</h1>';
            $shown = ServiceEditPage::render($repo, $action === 'edit' ? Request::int('id', 0) : null);
            echo '</div>';
            if ($shown) {
                return;
            }
        }

        if ($action && wp_verify_nonce(Request::get('_wpnonce'), 'simplecmp_service_action')) {
            $id = Request::int('id', 0);
            if ($action === 'delete' && $id) {
                $repo->delete($id);
                echo '<div class="notice notice-success"><p>' . esc_html__('Service deleted.', 'wp-simplecmp') . '</p></div>';
            }
            if ($action === 'library_update' && $id && $curator->applyLibraryUpdate($id)) {
                echo '<div class="notice notice-success"><p>' . esc_html__('Library update applied.', 'wp-simplecmp') . '</p></div>';
            }
            if ($action === 'library_update_all') {
                $count = 0;
                foreach ($repo->findAll() as $row) {
                    if ($curator->libraryChanges($row) && $curator->applyLibraryUpdate((int) $row->id)) {
                        $count++;
                    }
                }
                echo '<div class="notice notice-success"><p>' . esc_html(sprintf(/* translators: %d: number of services */ _n('Library update applied to %d service.', 'Library update applied to %d services.', $count, 'wp-simplecmp'), $count)) . '</p></div>';
            }
        }

        $services = $repo->findAll();
        $changes = [];
        foreach ($services as $service) {
            $changed = $curator->libraryChanges($service);
            if ($changed) {
                $changes[(int) $service->id] = $changed;
            }
        }

        echo '<div class="wrap">';
        echo '<h1 class="wp-heading-inline">' . esc_html__('Services', 'wp-simplecmp') . '</h1>';
        echo '<a href="' . esc_url(admin_url('admin.php?page=simplecmp-services&action=new')) . '" class="page-title-action">' . esc_html__('Add New', 'wp-simplecmp') . '</a>';
        echo '<hr class="wp-header-end">';

        if ($changes !== []) {
            echo '<div class="notice notice-info inline"><p>'
                . esc_html(sprintf(/* translators: %d: number of services */ _n('The bundled library has newer data for %d adopted service (matching rules or vendor information).', 'The bundled library has newer data for %d adopted services (matching rules or vendor information).', count($changes), 'wp-simplecmp'), count($changes)))
                . ' <a class="button button-small" href="' . esc_url(wp_nonce_url(admin_url('admin.php?page=simplecmp-services&action=library_update_all'), 'simplecmp_service_action')) . '">' . esc_html__('Apply all', 'wp-simplecmp') . '</a></p></div>';
        }

        echo '<table class="wp-list-table widefat fixed striped">';
        echo '<thead><tr>';
        echo '<th>' . esc_html__('Name', 'wp-simplecmp') . '</th>';
        echo '<th>' . esc_html__('Service ID', 'wp-simplecmp') . '</th>';
        echo '<th>' . esc_html__('Vendor', 'wp-simplecmp') . '</th>';
        echo '<th>' . esc_html__('Source', 'wp-simplecmp') . '</th>';
        echo '<th>' . esc_html__('Actions', 'wp-simplecmp') . '</th>';
        echo '</tr></thead><tbody>';

        if (empty($services)) {
            echo '<tr><td colspan="5">' . esc_html__('No services yet. Browse the Library tab to adopt services.', 'wp-simplecmp') . '</td></tr>';
        }

        foreach ($services as $service) {
            $source = $presenter->determineSource($service);
            $sourceLabel = [
                'eigene' => __('Custom', 'wp-simplecmp'),
                'aus_bibliothek' => __('From Library', 'wp-simplecmp'),
                'verwaist' => __('Orphaned', 'wp-simplecmp'),
            ][$source] ?? $source;

            $rowClass = $source === 'verwaist' ? 'simplecmp-verwaist' : '';

            echo '<tr class="' . esc_attr($rowClass) . '">';
            echo '<td><strong>' . esc_html($service->name) . '</strong></td>';
            echo '<td><code>' . esc_html($service->service_id) . '</code></td>';
            echo '<td>' . esc_html($service->vendor ?? '-') . '</td>';
            echo '<td><span class="simplecmp-badge source-' . esc_attr($source) . '">' . esc_html($sourceLabel) . '</span>';
            if (!empty($service->required)) {
                echo ' <span class="simplecmp-badge">' . esc_html__('Required', 'wp-simplecmp') . '</span>';
            }
            if (isset($changes[(int) $service->id])) {
                echo '<br><small title="' . esc_attr(implode(', ', $changes[(int) $service->id])) . '">' . esc_html__('Library update available', 'wp-simplecmp') . '</small>';
            }
            echo '</td>';
            echo '<td>';
            echo '<a href="' . esc_url(admin_url("admin.php?page=simplecmp-services&action=edit&id={$service->id}")) . '" class="button button-small">' . esc_html__('Edit', 'wp-simplecmp') . '</a> ';
            if (isset($changes[(int) $service->id])) {
                echo '<a href="' . esc_url(wp_nonce_url(admin_url("admin.php?page=simplecmp-services&action=library_update&id={$service->id}"), 'simplecmp_service_action')) . '" class="button button-small">' . esc_html__('Apply library update', 'wp-simplecmp') . '</a> ';
            }
            echo '<a href="' . esc_url(wp_nonce_url(admin_url("admin.php?page=simplecmp-services&action=delete&id={$service->id}"), 'simplecmp_service_action')) . '" class="button button-small" onclick="return confirm(\'' . esc_js(__('Delete this service?', 'wp-simplecmp')) . '\')">' . esc_html__('Delete', 'wp-simplecmp') . '</a>';
            echo '</td></tr>';
        }

        echo '</tbody></table>';
        echo '</div>';
    }
}
