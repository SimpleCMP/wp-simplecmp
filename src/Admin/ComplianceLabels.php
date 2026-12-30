<?php

namespace SimpleCMP\WpSimpleCmp\Admin;

/**
 * Editor-facing wording for the engine's compliance checks (ids from the
 * bundle's audit module). The engine's own text names config properties;
 * here every check says what it means and where to fix it.
 */
final class ComplianceLabels
{
    /**
     * @return array<string, array{title: string, fix: string, page: string}>
     */
    public static function all(): array
    {
        return [
            'privacy-policy-url' => [
                'title' => __('The banner links to your privacy policy', 'simplecmp'),
                'fix' => __('Enter the address of your privacy policy, or set a privacy policy page under Settings → Privacy.', 'simplecmp'),
                'page' => 'simplecmp-settings',
            ],
            'imprint-url-dach' => [
                'title' => __('The banner links to your imprint', 'simplecmp'),
                'fix' => __('Websites from Germany, Austria and Switzerland must link their imprint. Enter its address.', 'simplecmp'),
                'page' => 'simplecmp-settings',
            ],
            'first-layer-reject' => [
                'title' => __('Visitors can decline on the first screen', 'simplecmp'),
                'fix' => __('Do not hide the “Decline all” button: declining must be as easy as accepting.', 'simplecmp'),
                'page' => 'simplecmp-settings',
            ],
            'opt-in-defaults' => [
                'title' => __('No optional service is pre-selected', 'simplecmp'),
                'fix' => __('Only technically necessary services may be switched on before the visitor decides. Edit the services listed.', 'simplecmp'),
                'page' => 'simplecmp-services',
            ],
            'pre-consent-blocking' => [
                'title' => __('Third-party content waits for consent', 'simplecmp'),
                'fix' => __('Switch on “Block third-party content until consent”.', 'simplecmp'),
                'page' => 'simplecmp-settings',
            ],
            'persistent-revocation-trigger' => [
                'title' => __('Visitors can change their decision at any time', 'simplecmp'),
                'fix' => __('Switch on the button for changing the decision, or link the consent settings in your footer with the [simplecmp_settings] shortcode.', 'simplecmp'),
                'page' => 'simplecmp-settings',
            ],
            'services-have-purposes' => [
                'title' => __('Every service names its purpose', 'simplecmp'),
                'fix' => __('Visitors decide per purpose (statistics, marketing, …). Give the services listed a purpose.', 'simplecmp'),
                'page' => 'simplecmp-services',
            ],
            'heuristic-decline-label-clarity' => [
                'title' => __('The decline button says “decline”', 'simplecmp'),
                'fix' => __('Labels such as “Later” or “Close” do not read as a refusal. Use a clear wording.', 'simplecmp'),
                'page' => 'simplecmp-theme',
            ],
            'heuristic-no-marketing-nudge-in-description' => [
                'title' => __('The banner text does not push towards accepting', 'simplecmp'),
                'fix' => __('Phrases such as “improve your experience” nudge visitors. Describe plainly what the services do.', 'simplecmp'),
                'page' => 'simplecmp-theme',
            ],
            'heuristic-description-length' => [
                'title' => __('The banner text has a readable length', 'simplecmp'),
                'fix' => __('Shorten the banner text so visitors can take it in before deciding.', 'simplecmp'),
                'page' => 'simplecmp-theme',
            ],
            'dom-buttons-are-buttons' => [
                'title' => __('Accept and decline are real buttons', 'simplecmp'),
                'fix' => __('A theme or CSS adapter turned a choice into a link. Choose another CSS framework preset under Design.', 'simplecmp'),
                'page' => 'simplecmp-theme',
            ],
            'dom-buttons-equal-styling' => [
                'title' => __('Accept and decline look equally prominent', 'simplecmp'),
                'fix' => __('A brighter or bigger “Accept” button is a dark pattern. Check the colours under Design.', 'simplecmp'),
                'page' => 'simplecmp-theme',
            ],
            'dom-buttons-wcag-contrast' => [
                'title' => __('Button texts are readable (WCAG contrast)', 'simplecmp'),
                'fix' => __('Choose a darker brand colour or a lighter surface colour under Design.', 'simplecmp'),
                'page' => 'simplecmp-theme',
            ],
            'dom-accessible-names' => [
                'title' => __('Buttons and dialogs have names for screen readers', 'simplecmp'),
                'fix' => __('A custom text left a button without a readable name. Check the banner texts.', 'simplecmp'),
                'page' => 'simplecmp-theme',
            ],
        ];
    }
}
