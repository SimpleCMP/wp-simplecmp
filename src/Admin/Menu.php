<?php

namespace SimpleCMP\WpSimpleCmp\Admin;

use SimpleCMP\WpSimpleCmp\Core\Capability;

class Menu
{
    /**
     * Menu in the order of the work: overview and setup first, then what
     * the banner asks for (services, found embeds, library, tags), how it
     * looks, the remaining settings, and the records last.
     */
    public static function register(): void
    {
        add_menu_page(
            __('SimpleCMP', 'simplecmp'),
            __('SimpleCMP', 'simplecmp'),
            Capability::MANAGE,
            'simplecmp',
            [Pages\OverviewPage::class, 'render'],
            'dashicons-lock',
            30
        );

        $pages = [
            ['simplecmp', __('Overview', 'simplecmp'), [Pages\OverviewPage::class, 'render']],
            ['simplecmp-setup', __('Setup Assistant', 'simplecmp'), [Pages\SetupWizardPage::class, 'render']],
            ['simplecmp-services', __('Services', 'simplecmp'), [Pages\ServicesPage::class, 'render']],
            ['simplecmp-detections', __('Detections', 'simplecmp'), [Pages\DetectionsPage::class, 'render']],
            ['simplecmp-library', __('Library', 'simplecmp'), [Pages\LibraryPage::class, 'render']],
            ['simplecmp-trackers', __('Analytics & Tags', 'simplecmp'), [Pages\TrackerSetupPage::class, 'render']],
            ['simplecmp-theme', __('Design', 'simplecmp'), [Pages\ThemeDesignerPage::class, 'render']],
            ['simplecmp-settings', __('Settings', 'simplecmp'), [Pages\SettingsPage::class, 'render']],
            ['simplecmp-audit', __('Versions & Audit', 'simplecmp'), [Pages\AuditPage::class, 'render']],
            ['simplecmp-auskunft', __('Data Access Request', 'simplecmp'), [Pages\AuskunftPage::class, 'render']],
        ];
        foreach ($pages as [$slug, $title, $callback]) {
            $hook = add_submenu_page('simplecmp', $title, $title, Capability::MANAGE, $slug, $callback);
            if ($slug === 'simplecmp-setup' && $hook) {
                // Saves of the assistant redirect to the next step.
                add_action('load-' . $hook, [Pages\SetupWizardPage::class, 'handlePost']);
            }
        }
    }
}
