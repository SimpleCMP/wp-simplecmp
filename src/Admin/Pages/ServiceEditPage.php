<?php

namespace SimpleCMP\WpSimpleCmp\Admin\Pages;

use SimpleCMP\WpSimpleCmp\Support\Request;
use SimpleCMP\WpSimpleCmp\Database\Repositories\DetectionRepository;
use SimpleCMP\WpSimpleCmp\Database\Repositories\ServiceRepository;
use SimpleCMP\WpSimpleCmp\Service\LibraryMatcher;

/**
 * Create / edit form for a registry service (SimpleCMP → Services →
 * Add New / Edit, and "Curate" on an unknown detection).
 */
final class ServiceEditPage
{
    public const PURPOSES = ['functional', 'analytics', 'marketing', 'advertising', 'personalization', 'security'];

    private const ORIGIN_PATTERN = '~^(\*\.)?[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*(/[^\s]*)?$~';
    private const ID_PATTERN = '/^[a-z0-9][a-z0-9._-]{0,99}$/';

    /**
     * Renders the form. Returns false when the caller should show the list
     * instead (unknown id).
     */
    public static function render(ServiceRepository $repo, ?int $id): bool
    {
        $service = $id ? $repo->findById($id) : null;
        if ($id && !$service) {
            echo '<div class="notice notice-error"><p>' . esc_html__('Service not found.', 'wp-simplecmp') . '</p></div>';
            return false;
        }

        $values = $service ? self::valuesFromRow($service) : self::prefillFromDetection();
        $errors = [];

        if (Request::isPost() && wp_verify_nonce(Request::post('_wpnonce'), 'simplecmp_service_edit')) {
            [$values, $errors] = self::validate(Request::form(), $service, $repo);
            if ($errors === []) {
                $data = self::toRow($values);
                if ($service) {
                    unset($data['service_id']); // the consent key never changes
                    // The form shows {name, requireOrigin} matchers by name only;
                    // keep the stored matchers unless the list was edited.
                    if ($values['cookies'] === self::valuesFromRow($service)['cookies']) {
                        unset($data['cookies']);
                    }
                    $repo->update((int) $service->id, $data);
                    $service = $repo->findById((int) $service->id);
                } else {
                    $newId = $repo->insert($data);
                    $service = $repo->findById($newId);
                }
                $values = self::valuesFromRow($service);
                echo '<div class="notice notice-success"><p>' . esc_html__('Service saved.', 'wp-simplecmp') . '</p></div>';
            }
        }

        foreach ($errors as $error) {
            echo '<div class="notice notice-error"><p>' . esc_html($error) . '</p></div>';
        }

        $isNew = !$service;
        $action = $isNew
            ? admin_url('admin.php?page=simplecmp-services&action=new')
            : admin_url('admin.php?page=simplecmp-services&action=edit&id=' . (int) $service->id);

        echo '<h2>' . esc_html($isNew ? /* translators: %s: service name */ __('Add service', 'wp-simplecmp') : sprintf(__('Edit "%s"', 'wp-simplecmp'), $values['name'])) . '</h2>';
        if (!$isNew && !empty($service->library_adopted_at)) {
            echo '<p class="description">' . esc_html__('Adopted from the library. Changes here are kept; "Apply library update" on the services list only refreshes matching rules and vendor data.', 'wp-simplecmp') . '</p>';
        }

        echo '<form method="post" action="' . esc_url($action) . '">';
        wp_nonce_field('simplecmp_service_edit');
        echo '<table class="form-table">';

        self::row(__('Name', 'wp-simplecmp'), '<input type="text" name="name" class="regular-text" required value="' . esc_attr($values['name']) . '">');
        self::row(
            __('Service ID', 'wp-simplecmp'),
            $isNew
                ? '<input type="text" name="service_id" class="regular-text code" required pattern="[a-z0-9][a-z0-9._\-]*" value="' . esc_attr($values['service_id']) . '"><p class="description">' . esc_html__('Lowercase letters, digits, "-", "_" and ".". Visitors\' consent is stored under this ID; it cannot be changed later.', 'wp-simplecmp') . '</p>'
                : '<code>' . esc_html($values['service_id']) . '</code>'
        );

        $boxes = '';
        foreach (self::PURPOSES as $purpose) {
            $boxes .= '<label style="margin-right:1em"><input type="checkbox" name="purposes[]" value="' . esc_attr($purpose) . '"'
                . checked(in_array($purpose, $values['purposes'], true), true, false) . '> ' . esc_html(self::purposeLabel($purpose)) . '</label>';
        }
        self::row(__('Purposes', 'wp-simplecmp'), $boxes);
        self::row(
            __('Technically necessary', 'wp-simplecmp'),
            '<label><input type="checkbox" name="required" value="1"' . checked($values['required'], true, false) . '> '
            . esc_html__('Always active, visitors cannot switch it off. Only for services the site cannot work without (Art. 5(3) ePrivacy, § 25(2) TDDDG).', 'wp-simplecmp') . '</label>'
        );
        self::row(__('Description', 'wp-simplecmp'), '<textarea name="description" rows="3" class="large-text">' . esc_textarea($values['description']) . '</textarea>');
        self::row(
            __('Origins', 'wp-simplecmp'),
            '<textarea name="origins" rows="4" class="large-text code" placeholder="www.example.com&#10;*.example-cdn.net&#10;www.google.com/maps/">' . esc_textarea(implode("\n", $values['origins'])) . '</textarea>'
            . '<p class="description">' . esc_html__('One host per line. "*.example.com" includes subdomains, "host/path/" limits the match to a path. Content from these hosts is blocked until visitors consent to this service.', 'wp-simplecmp') . '</p>'
        );
        self::row(
            __('Cookies', 'wp-simplecmp'),
            '<textarea name="cookies" rows="4" class="large-text code" placeholder="_example_id&#10;/^_ex_[0-9]+$/">' . esc_textarea(implode("\n", $values['cookies'])) . '</textarea>'
            . '<p class="description">' . esc_html__('One cookie name per line, or a regular expression between slashes.', 'wp-simplecmp') . '</p>'
        );
        self::row(__('Vendor', 'wp-simplecmp'), '<input type="text" name="vendor" class="regular-text" value="' . esc_attr($values['vendor']) . '">');
        self::row(__('Vendor country', 'wp-simplecmp'), '<input type="text" name="vendor_country" class="small-text" maxlength="2" value="' . esc_attr($values['vendor_country']) . '"> <span class="description">' . esc_html__('ISO code, e.g. DE, IE, US', 'wp-simplecmp') . '</span>');
        self::row(__('Vendor address', 'wp-simplecmp'), '<textarea name="vendor_address" rows="2" class="large-text">' . esc_textarea($values['vendor_address']) . '</textarea>');
        self::row(__('Privacy policy URL', 'wp-simplecmp'), '<input type="url" name="privacy_policy_url" class="regular-text" value="' . esc_attr($values['privacy_policy_url']) . '">');
        self::row(__('Opt-out URL', 'wp-simplecmp'), '<input type="url" name="vendor_opt_out_url" class="regular-text" value="' . esc_attr($values['vendor_opt_out_url']) . '">');
        self::row(__('Joint controllers / third-country transfer', 'wp-simplecmp'), '<textarea name="vendor_partner" rows="2" class="large-text">' . esc_textarea($values['vendor_partner']) . '</textarea>');
        self::row(__('Placeholder text', 'wp-simplecmp'), '<textarea name="placeholder_description" rows="2" class="large-text">' . esc_textarea($values['placeholder_description']) . '</textarea><p class="description">' . esc_html__('Shown on blocked embeds of this service.', 'wp-simplecmp') . '</p>');

        echo '</table>';
        submit_button($isNew ? __('Add service', 'wp-simplecmp') : __('Save service', 'wp-simplecmp'));
        echo ' <a href="' . esc_url(admin_url('admin.php?page=simplecmp-services')) . '">' . esc_html__('Back to the list', 'wp-simplecmp') . '</a>';
        echo '</form>';

        return true;
    }

    public static function purposeLabel(string $purpose): string
    {
        return [
            'functional' => __('Functional', 'wp-simplecmp'),
            'analytics' => __('Analytics', 'wp-simplecmp'),
            'marketing' => __('Marketing', 'wp-simplecmp'),
            'advertising' => __('Advertising', 'wp-simplecmp'),
            'personalization' => __('Personalization', 'wp-simplecmp'),
            'security' => __('Security', 'wp-simplecmp'),
        ][$purpose] ?? $purpose;
    }

    /**
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    public static function validate(array $input, ?object $service, ServiceRepository $repo): array
    {
        $errors = [];
        $lines = static fn (string $key): array => array_values(array_unique(array_filter(array_map(
            'trim',
            explode("\n", str_replace("\r", '', (string) ($input[$key] ?? '')))
        ), 'strlen')));
        $url = static function (string $key) use ($input, &$errors): string {
            $value = trim((string) ($input[$key] ?? ''));
            if ($value === '') {
                return '';
            }
            $clean = esc_url_raw($value, ['http', 'https']);
            if ($clean === '') {
                $errors[] = sprintf(/* translators: %s: the URL as entered */ __('"%s" is not a valid URL.', 'wp-simplecmp'), $value);
            }
            return $clean;
        };

        $values = [
            'name' => sanitize_text_field((string) ($input['name'] ?? '')),
            'service_id' => $service ? (string) $service->service_id : strtolower(trim((string) ($input['service_id'] ?? ''))),
            'purposes' => array_values(array_intersect(self::PURPOSES, (array) ($input['purposes'] ?? []))),
            'required' => !empty($input['required']),
            'description' => sanitize_textarea_field((string) ($input['description'] ?? '')),
            'origins' => array_map('strtolower', $lines('origins')),
            'cookies' => $lines('cookies'),
            'vendor' => sanitize_text_field((string) ($input['vendor'] ?? '')),
            'vendor_country' => strtoupper(substr(preg_replace('/[^A-Za-z]/', '', (string) ($input['vendor_country'] ?? '')), 0, 2)),
            'vendor_address' => sanitize_textarea_field((string) ($input['vendor_address'] ?? '')),
            'privacy_policy_url' => $url('privacy_policy_url'),
            'vendor_opt_out_url' => $url('vendor_opt_out_url'),
            'vendor_partner' => sanitize_textarea_field((string) ($input['vendor_partner'] ?? '')),
            'placeholder_description' => sanitize_textarea_field((string) ($input['placeholder_description'] ?? '')),
        ];

        if ($values['name'] === '') {
            $errors[] = __('Name is required.', 'wp-simplecmp');
        }
        if (!$service) {
            if (preg_match(self::ID_PATTERN, $values['service_id']) !== 1) {
                $errors[] = __('Service ID: lowercase letters, digits, "-", "_" and "." only.', 'wp-simplecmp');
            } elseif ($repo->findByServiceId($values['service_id'])) {
                $errors[] = sprintf(/* translators: %s: service ID */ __('A service with the ID "%s" already exists.', 'wp-simplecmp'), $values['service_id']);
            }
        }
        if ($values['purposes'] === []) {
            $errors[] = __('Select at least one purpose.', 'wp-simplecmp');
        }
        foreach ($values['origins'] as $origin) {
            if (preg_match(self::ORIGIN_PATTERN, $origin) !== 1) {
                $errors[] = sprintf(/* translators: %s: the origin as entered */ __('Origin "%s" is not a host (e.g. www.example.com, *.example.com or host/path/).', 'wp-simplecmp'), $origin);
            }
        }
        foreach ($values['cookies'] as $cookie) {
            $isRegex = strlen($cookie) >= 2 && $cookie[0] === '/' && $cookie[-1] === '/';
            if ($isRegex ? @preg_match('/' . substr($cookie, 1, -1) . '/', '') === false : preg_match('/[\s;,=]/', $cookie) === 1) {
                $errors[] = sprintf(/* translators: %s: the cookie as entered */ __('Cookie "%s" is neither a cookie name nor a valid /regular expression/.', 'wp-simplecmp'), $cookie);
            }
        }

        return [$values, $errors];
    }

    private static function toRow(array $values): array
    {
        $null = static fn (string $v): ?string => $v === '' ? null : $v;
        return [
            'service_id' => $values['service_id'],
            'name' => $values['name'],
            'purposes' => wp_json_encode($values['purposes']),
            'required' => $values['required'] ? 1 : 0,
            'description' => $null($values['description']),
            'origins' => wp_json_encode($values['origins'], JSON_UNESCAPED_SLASHES),
            'cookies' => wp_json_encode($values['cookies'], JSON_UNESCAPED_SLASHES),
            'vendor' => $null($values['vendor']),
            'vendor_country' => $null($values['vendor_country']),
            'vendor_address' => $null($values['vendor_address']),
            'privacy_policy_url' => $null($values['privacy_policy_url']),
            'vendor_opt_out_url' => $null($values['vendor_opt_out_url']),
            'vendor_partner' => $null($values['vendor_partner']),
            'placeholder_title' => $values['name'],
            'placeholder_description' => $null($values['placeholder_description']),
        ];
    }

    private static function valuesFromRow(object $row): array
    {
        $list = static function ($json): array {
            $value = is_string($json) ? json_decode($json, true) : null;
            return is_array($value) ? array_values(array_filter($value, 'is_string')) : [];
        };
        $text = static function ($value): string {
            if (!is_string($value)) {
                return '';
            }
            $decoded = ($value !== '' && $value[0] === '"') ? json_decode($value, true) : null;
            return is_string($decoded) ? $decoded : $value;
        };
        // Object cookie matchers ({name, requireOrigin}) are edited by name.
        $cookies = [];
        foreach ((is_string($row->cookies ?? null) ? (json_decode($row->cookies, true) ?: []) : []) as $cookie) {
            if (is_string($cookie)) {
                $cookies[] = $cookie;
            } elseif (is_array($cookie) && isset($cookie['name']) && is_string($cookie['name'])) {
                $cookies[] = $cookie['name'];
            }
        }

        return [
            'name' => (string) $row->name,
            'service_id' => (string) $row->service_id,
            'purposes' => $list($row->purposes ?? null),
            'required' => !empty($row->required),
            'description' => $text($row->description ?? null),
            'origins' => $list($row->origins ?? null),
            'cookies' => $cookies,
            'vendor' => $text($row->vendor ?? null),
            'vendor_country' => $text($row->vendor_country ?? null),
            'vendor_address' => $text($row->vendor_address ?? null),
            'privacy_policy_url' => $text($row->privacy_policy_url ?? null),
            'vendor_opt_out_url' => $text($row->vendor_opt_out_url ?? null),
            'vendor_partner' => $text($row->vendor_partner ?? null),
            'placeholder_description' => $text($row->placeholder_description ?? null),
        ];
    }

    /** Empty form, prefilled from `?detection=<id>` ("Curate"). */
    private static function prefillFromDetection(): array
    {
        $values = [
            'name' => '', 'service_id' => '', 'purposes' => [], 'required' => false, 'description' => '',
            'origins' => [], 'cookies' => [], 'vendor' => '', 'vendor_country' => '', 'vendor_address' => '',
            'privacy_policy_url' => '', 'vendor_opt_out_url' => '', 'vendor_partner' => '', 'placeholder_description' => '',
        ];
        $detectionId = Request::int('detection', 0);
        if ($detectionId <= 0) {
            return $values;
        }
        global $wpdb;
        $detection = (new DetectionRepository($wpdb))->findById($detectionId);
        if (!$detection) {
            return $values;
        }
        if ($detection->kind === 'cookie') {
            $values['cookies'] = [(string) $detection->identifier];
            $values['service_id'] = sanitize_title((string) $detection->identifier);
            return $values;
        }
        [$host] = LibraryMatcher::hostAndPath((string) $detection->identifier, $detection->origin ?: null);
        if ($host !== '') {
            $values['origins'] = [$host];
            $base = (string) preg_replace('/^www\./', '', $host);
            $values['service_id'] = sanitize_title(str_replace('.', '-', $base));
            $values['name'] = $base;
        }
        return $values;
    }

    private static function row(string $label, string $field): void
    {
        // $field is form markup built by the callers from escaped values.
        echo '<tr><th scope="row">' . esc_html($label) . '</th><td>' . $field . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }
}
