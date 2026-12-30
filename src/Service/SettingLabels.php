<?php

namespace SimpleCMP\WpSimpleCmp\Service;

/**
 * Names and explanations of the banner settings, in the words of the
 * settings page — shared by the page, the setup assistant and the
 * change summary before publishing.
 */
final class SettingLabels
{
    /** @return array<string, string> option key => label */
    public static function all(): array
    {
        $labels = [];
        foreach (self::fields() as $key => $field) {
            $labels['simplecmp_' . $key] = $field['label'];
        }
        return $labels;
    }

    /**
     * @return array<string, array{type: string, section: string, label: string, help: string, options?: array<string, string>}>
     */
    public static function fields(): array
    {
        return [
            'enabled' => [
                'type' => 'checkbox', 'section' => 'banner',
                'label' => __('Show the consent banner', 'simplecmp'),
                'help' => __('Switches SimpleCMP on for visitors. Like every change here, it takes effect when you publish.', 'simplecmp'),
            ],
            'privacy_policy_url' => [
                'type' => 'url', 'section' => 'banner',
                'label' => __('Privacy policy', 'simplecmp'),
                'help' => __('Linked in the banner; the GDPR requires it before consent is asked for. Leave empty to use the page set under Settings → Privacy.', 'simplecmp'),
            ],
            'imprint_url' => [
                'type' => 'url', 'section' => 'banner',
                'label' => __('Imprint (legal notice)', 'simplecmp'),
                'help' => __('Linked in the banner. Required for websites from Germany, Austria and Switzerland.', 'simplecmp'),
            ],
            'regime_default' => [
                'type' => 'select', 'section' => 'banner',
                'label' => __('Consent model', 'simplecmp'),
                'help' => __('Opt-in is what the GDPR requires for visitors from the EU.', 'simplecmp'),
                'options' => [
                    'opt-in' => __('Opt-in: optional services load only after consent (GDPR)', 'simplecmp'),
                    'opt-out' => __('Opt-out: services load until the visitor objects (e.g. California)', 'simplecmp'),
                    'none' => __('No banner', 'simplecmp'),
                ],
            ],
            'hide_decline_all' => [
                'type' => 'checkbox', 'section' => 'banner',
                'label' => __('Hide the “Decline all” button', 'simplecmp'),
                'help' => __('Not recommended: courts and data protection authorities require declining to be as easy as accepting.', 'simplecmp'),
            ],
            'floating_trigger_enabled' => [
                'type' => 'checkbox', 'section' => 'banner',
                'label' => __('Button for changing the decision', 'simplecmp'),
                'help' => __('A small button in the corner of every page lets visitors change or withdraw their consent at any time (Art. 7(3) GDPR). Switch it off only if your site links to the consent settings in another way, e.g. with the [simplecmp_settings] shortcode in the footer.', 'simplecmp'),
            ],
            'floating_trigger_label' => [
                'type' => 'text', 'section' => 'banner',
                'label' => __('Label of that button', 'simplecmp'),
                'help' => __('Optional, e.g. “Cookie settings”. Without a label, the button shows an icon.', 'simplecmp'),
            ],
            'cookie_expires_after_days' => [
                'type' => 'number', 'section' => 'banner',
                'label' => __('Remember the decision for (days)', 'simplecmp'),
                'help' => __('How long a decision is remembered. 120 days is common; more than 13 months is not recommended by EU supervisory authorities.', 'simplecmp'),
            ],
            'respect_gpc' => [
                'type' => 'checkbox', 'section' => 'banner',
                'label' => __('Respect Global Privacy Control', 'simplecmp'),
                'help' => __('Browsers with this privacy signal switched on are treated as having declined optional services.', 'simplecmp'),
            ],
            'universal_blocking_enabled' => [
                'type' => 'checkbox', 'section' => 'blocking',
                'label' => __('Block third-party content until consent (Universal Blocking)', 'simplecmp'),
                'help' => __('Scripts, embeds, images and connections of your services and of every provider the library knows are held back until the visitor agrees; embeds show a placeholder with a button to load them. Recommended.', 'simplecmp'),
            ],
            'universal_blocking_block_stylesheets' => [
                'type' => 'checkbox', 'section' => 'blocking',
                'label' => __('Also block third-party stylesheets', 'simplecmp'),
                'help' => __('For example fonts loaded from Google. Hosting fonts on your own server is the better fix.', 'simplecmp'),
            ],
            'universal_blocking_allowlist' => [
                'type' => 'textarea', 'section' => 'blocking',
                'label' => __('Never block these hosts', 'simplecmp'),
                'help' => __('One host per line, e.g. cdn.example.com or *.example.com — for your own CDN.', 'simplecmp'),
            ],
            'consent_log_enabled' => [
                'type' => 'checkbox', 'section' => 'records',
                'label' => __('Keep a record of consent decisions (consent log)', 'simplecmp'),
                'help' => __('Stores each decision with the configuration version it was made on, as proof under Art. 7(1) GDPR. The visitor ID is stored only as a keyed hash.', 'simplecmp'),
            ],
            'cms_bridge_enabled' => [
                'type' => 'checkbox', 'section' => 'records',
                'label' => __('Report unknown cookies and requests from visitors’ browsers', 'simplecmp'),
                'help' => __('Cookies and third-party requests that no service covers are added to Detections. Only cookie names and addresses without query string are sent, no personal data.', 'simplecmp'),
            ],
            'storage_name' => [
                'type' => 'text', 'section' => 'advanced',
                'label' => __('Name of the consent cookie', 'simplecmp'),
                'help' => __('Changing the name asks every visitor again.', 'simplecmp'),
            ],
        ];
    }

    /** @return array<string, string> section key => heading */
    public static function sections(): array
    {
        return [
            'banner' => __('Banner', 'simplecmp'),
            'blocking' => __('Blocking', 'simplecmp'),
            'records' => __('Records', 'simplecmp'),
            'advanced' => __('Advanced', 'simplecmp'),
        ];
    }
}
