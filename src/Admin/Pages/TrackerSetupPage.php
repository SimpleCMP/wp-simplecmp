<?php

namespace SimpleCMP\WpSimpleCmp\Admin\Pages;

use SimpleCMP\WpSimpleCmp\Support\Request;
use SimpleCMP\WpSimpleCmp\Database\Repositories\ManagedTrackerRepository;
use SimpleCMP\WpSimpleCmp\Tracker\TrackerRegistry;
use SimpleCMP\WpSimpleCmp\Database\Repositories\ServiceRepository;
use SimpleCMP\WpSimpleCmp\Service\ServiceCurator;

class TrackerSetupPage
{
    public static function render(): void
    {
        global $wpdb;
        $repo = new ManagedTrackerRepository($wpdb);
        $registry = new TrackerRegistry();

        $site = 'default';
        $action = Request::get('action', 'list');

        if (Request::isPost() && wp_verify_nonce(Request::post('_wpnonce'), 'simplecmp_tracker_save')) {
            $action = self::handleSave() ? 'list' : 'new';
        }

        if ($action === 'delete' && wp_verify_nonce(Request::get('_wpnonce'), 'simplecmp_tracker_delete')) {
            $id = Request::int('id', 0);
            $repo->softDelete($id);
            echo '<div class="notice notice-success"><p>' . esc_html__('Tag removed from the draft.', 'simplecmp') . '</p></div>';
        }

        $trackers = $repo->findBySite($site);

        echo '<div class="wrap">';
        echo '<h1 class="wp-heading-inline">' . esc_html__('Analytics & Tags', 'simplecmp') . '</h1>';
        echo '<a href="' . esc_url(admin_url('admin.php?page=simplecmp-trackers&action=new')) . '" class="page-title-action">' . esc_html__('Add Tracker', 'simplecmp') . '</a>';
        echo '<hr class="wp-header-end">';

        if ($action === 'new') {
            self::renderForm($registry);
        } else {
            self::renderList($trackers, $registry);
        }

        echo '</div>';
    }

    /**
     * Saves the posted tracker form (nonce checked by the caller) and
     * prints the outcome as notices. Also used by the setup assistant.
     */
    public static function handleSave(): bool
    {
        global $wpdb;
        $registry = new TrackerRegistry();
        [$trackerType, $serviceId, $config, $errors] = self::validate(Request::form(), $registry);
        if ($errors !== []) {
            foreach ($errors as $error) {
                echo '<div class="notice notice-error"><p>' . esc_html($error) . '</p></div>';
            }
            return false;
        }
        $serviceNote = self::ensureService($serviceId, $registry->get($trackerType), $config);
        (new ManagedTrackerRepository($wpdb))->insert([
            'site' => 'default',
            'tracker_type' => $trackerType,
            'service_id' => $serviceId,
            'config' => wp_json_encode($config),
        ]);
        echo '<div class="notice notice-success"><p>' . esc_html__('Tracker saved as draft.', 'simplecmp') . ($serviceNote !== '' ? ' ' . esc_html($serviceNote) : '') . '</p></div>';
        return true;
    }

    private static function renderList(array $trackers, TrackerRegistry $registry): void
    {
        echo '<table class="wp-list-table widefat fixed striped">';
        echo '<thead><tr>';
        echo '<th>' . esc_html__('Type', 'simplecmp') . '</th>';
        echo '<th>' . esc_html__('Service ID', 'simplecmp') . '</th>';
        echo '<th>' . esc_html__('Config', 'simplecmp') . '</th>';
        echo '<th>' . esc_html__('Actions', 'simplecmp') . '</th>';
        echo '</tr></thead><tbody>';

        if (empty($trackers)) {
            echo '<tr><td colspan="4">' . esc_html__('No trackers configured.', 'simplecmp') . '</td></tr>';
        }

        foreach ($trackers as $tracker) {
            $config = json_decode($tracker->config ?? '{}', true) ?: [];
            $provider = $registry->get($tracker->tracker_type);

            echo '<tr>';
            echo '<td>' . esc_html($tracker->tracker_type) . '</td>';
            echo '<td>' . esc_html($tracker->service_id);
            if (!(new ServiceRepository($GLOBALS['wpdb']))->findByServiceId((string) $tracker->service_id)) {
                echo '<br><span style="color:#b32d2e">' . esc_html__('Not in the service registry: visitors cannot consent, the tracker never loads.', 'simplecmp') . '</span>';
            }
            echo '</td>';
            echo '<td><pre style="margin:0;font-size:11px">' . esc_html(json_encode($config, JSON_PRETTY_PRINT)) . '</pre></td>';
            echo '<td>';
            echo '<a href="' . esc_url(wp_nonce_url(admin_url("admin.php?page=simplecmp-trackers&action=delete&id={$tracker->id}"), 'simplecmp_tracker_delete')) . '" class="button button-small">' . esc_html__('Delete', 'simplecmp') . '</a>';
            echo '</td></tr>';
        }

        echo '</tbody></table>';
    }

    public static function renderForm(TrackerRegistry $registry, string $submitLabel = ''): void
    {
        echo '<form method="post">';
        wp_nonce_field('simplecmp_tracker_save');
        echo '<table class="form-table">';

        echo '<tr><th>' . esc_html__('Tracker Type', 'simplecmp') . '</th><td>';
        echo '<select name="tracker_type" id="simplecmp-tracker-type">';
        echo '<option value="ga4" selected>Google Analytics 4</option>';
        echo '<option value="gtm">Google Tag Manager</option>';
        echo '<option value="matomo">Matomo</option>';
        echo '<option value="meta">Meta Pixel</option>';
        echo '<option value="microsoft_uet">Microsoft UET</option>';
        echo '</select></td></tr>';

        echo '<tr><th>' . esc_html__('Service ID', 'simplecmp') . '</th><td>';
        echo '<input type="text" name="service_id" value="" class="regular-text" placeholder="' . esc_attr__('default for the tracker type', 'simplecmp') . '">';
        echo '<p class="description">' . esc_html__('The service visitors consent to. Leave empty for the default (e.g. google-analytics). A missing service is adopted from the library or created.', 'simplecmp') . '</p>';
        echo '</td></tr>';

        echo '<tr class="simplecmp-field-set ga4"><th><label for="measurement_id">' . esc_html__('Measurement ID', 'simplecmp') . '</label></th><td>';
        echo '<input type="text" name="measurement_id" id="measurement_id" value="" class="regular-text" placeholder="G-XXXXXXXXXX">';
        echo '</td></tr>';

        echo '<tr class="simplecmp-field-set gtm" style="display:none"><th><label for="container_id">' . esc_html__('Container ID', 'simplecmp') . '</label></th><td>';
        echo '<input type="text" name="container_id" id="container_id" value="" class="regular-text" placeholder="GTM-XXXXXXX">';
        echo '</td></tr>';

        echo '<tr class="simplecmp-field-set matomo" style="display:none"><th>' . esc_html__('Matomo URL', 'simplecmp') . '</th><td>';
        echo '<input type="text" name="matomo_url" value="" class="regular-text" placeholder="https://matomo.example.com">';
        echo '<br><label>' . esc_html__('Site ID', 'simplecmp') . '</label><br>';
        echo '<input type="text" name="site_id" value="" class="regular-text" placeholder="1">';
        echo '</td></tr>';

        echo '<tr class="simplecmp-field-set meta" style="display:none"><th><label for="pixel_id">' . esc_html__('Pixel ID', 'simplecmp') . '</label></th><td>';
        echo '<input type="text" name="pixel_id" id="pixel_id" value="" class="regular-text" placeholder="1234567890">';
        echo '</td></tr>';

        echo '<tr class="simplecmp-field-set microsoft_uet" style="display:none"><th><label for="tag_id">' . esc_html__('Tag ID', 'simplecmp') . '</label></th><td>';
        echo '<input type="text" name="tag_id" id="tag_id" value="" class="regular-text" placeholder="12345678">';
        echo '</td></tr>';

        echo '</table>';
        submit_button($submitLabel !== '' ? $submitLabel : __('Save Tracker', 'simplecmp'));
        echo '</form>';

        // Show the fields of the selected tracker type.
        wp_print_inline_script_tag('document.getElementById("simplecmp-tracker-type").addEventListener("change",function(){var v=this.value;document.querySelectorAll(".simplecmp-field-set").forEach(function(el){el.style.display=el.classList.contains(v)?"":"none";});});');
    }

    /** Input format per tracker type: field => regex. */
    private const FIELDS = [
        'ga4' => ['measurement_id' => '/^G-[A-Z0-9]{4,20}$/'],
        'gtm' => ['container_id' => '/^GTM-[A-Z0-9]{4,12}$/'],
        'matomo' => ['matomo_url' => null, 'site_id' => '/^[0-9]{1,9}$/'],
        'meta' => ['pixel_id' => '/^[0-9]{6,20}$/'],
        'microsoft_uet' => ['tag_id' => '/^[0-9]{4,20}$/'],
    ];

    /** Default purposes of a service created for a tracker. */
    private const PURPOSES = [
        'ga4' => ['analytics'],
        'gtm' => ['functional'],
        'matomo' => ['analytics'],
        'meta' => ['marketing'],
        'microsoft_uet' => ['marketing'],
    ];

    /**
     * @return array{0: string, 1: string, 2: array<string, string>, 3: list<string>}
     */
    private static function validate(array $input, TrackerRegistry $registry): array
    {
        $errors = [];
        $type = sanitize_key((string) ($input['tracker_type'] ?? ''));
        $provider = isset(self::FIELDS[$type]) ? $registry->get($type) : null;
        if (!$provider) {
            return [$type, '', [], [__('Unknown tracker type.', 'simplecmp')]];
        }

        $config = [];
        foreach (self::FIELDS[$type] as $field => $pattern) {
            $value = trim((string) ($input[$field] ?? ''));
            if ($field === 'matomo_url') {
                $value = rtrim(esc_url_raw($value, ['https']), '/');
                if ($value === '' || wp_parse_url($value, PHP_URL_QUERY) !== null) {
                    $errors[] = __('Matomo URL: the https:// address of your Matomo installation, without matomo.php.', 'simplecmp');
                }
            } else {
                $value = strtoupper($value); // IDs are case-insensitive, stored as shown by the vendor
                if (preg_match($pattern, $value) !== 1) {
                    $errors[] = sprintf(/* translators: 1: the value as entered, 2: field name */ __('"%1$s" is not a valid %2$s.', 'simplecmp'), $value, $field);
                }
            }
            $config[$field] = $value;
        }

        $serviceId = strtolower(trim((string) ($input['service_id'] ?? '')));
        if ($serviceId === '') {
            $serviceId = $provider->getDefaultServiceId();
        } elseif (preg_match('/^[a-z0-9][a-z0-9._-]{0,99}$/', $serviceId) !== 1) {
            $errors[] = __('Service ID: lowercase letters, digits, "-", "_" and "." only.', 'simplecmp');
        }

        return [$type, $serviceId, $config, $errors];
    }

    /**
     * The tracker is released by consent to its service, so that service
     * must exist in the registry: adopt it from the library, or create it
     * from the provider's data.
     */
    private static function ensureService(string $serviceId, object $provider, array $config): string
    {
        global $wpdb;
        $repo = new ServiceRepository($wpdb);
        if ($repo->findByServiceId($serviceId)) {
            return '';
        }
        if ((new ServiceCurator())->adoptFromLibrary($serviceId)) {
            return sprintf(/* translators: %s: service ID */ __('Service "%s" was adopted from the library.', 'simplecmp'), $serviceId);
        }
        $data = $provider->buildServiceData($config);
        $host = wp_parse_url((string) $provider->getLoaderUrl($config), PHP_URL_HOST);
        $repo->insert([
            'service_id' => $serviceId,
            'name' => (string) ($data['name'] ?? $serviceId),
            'purposes' => wp_json_encode(self::PURPOSES[$provider->getType()] ?? ['analytics']),
            'origins' => wp_json_encode($host ? [$host] : []),
            'cookies' => wp_json_encode([]),
            'vendor' => $data['vendor'] ?? null,
            'vendor_country' => $data['vendor_country'] ?? null,
            'placeholder_title' => (string) ($data['name'] ?? $serviceId),
        ]);
        return sprintf(/* translators: %s: service ID */ __('Service "%s" was created; review its details under Services.', 'simplecmp'), $serviceId);
    }
}
