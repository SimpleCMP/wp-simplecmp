<?php

namespace SimpleCMP\WpSimpleCmp\Admin;

class Menu
{
    public static function register(): void
    {
        add_menu_page(
            __('SimpleCMP', 'simplecmp'),
            __('SimpleCMP', 'simplecmp'),
            'manage_options',
            'simplecmp',
            [Pages\DetectionsPage::class, 'render'],
            'dashicons-lock',
            30
        );

        add_submenu_page(
            'simplecmp',
            __('Detections', 'simplecmp'),
            __('Detections', 'simplecmp'),
            'manage_options',
            'simplecmp',
            [Pages\DetectionsPage::class, 'render']
        );

        add_submenu_page(
            'simplecmp',
            __('Services', 'simplecmp'),
            __('Services', 'simplecmp'),
            'manage_options',
            'simplecmp-services',
            [Pages\ServicesPage::class, 'render']
        );

        add_submenu_page(
            'simplecmp',
            __('Library', 'simplecmp'),
            __('Library', 'simplecmp'),
            'manage_options',
            'simplecmp-library',
            [Pages\LibraryPage::class, 'render']
        );

        add_submenu_page(
            'simplecmp',
            __('Theme Designer', 'simplecmp'),
            __('Theme Designer', 'simplecmp'),
            'manage_options',
            'simplecmp-theme',
            [Pages\ThemeDesignerPage::class, 'render']
        );

        add_submenu_page(
            'simplecmp',
            __('Tracker Setup', 'simplecmp'),
            __('Tracker Setup', 'simplecmp'),
            'manage_options',
            'simplecmp-trackers',
            [Pages\TrackerSetupPage::class, 'render']
        );

        add_submenu_page(
            'simplecmp',
            __('Audit Trail', 'simplecmp'),
            __('Audit Trail', 'simplecmp'),
            'manage_options',
            'simplecmp-audit',
            [Pages\AuditPage::class, 'render']
        );

        add_submenu_page(
            'simplecmp',
            __('Data Access Request', 'simplecmp'),
            __('Data Access Request', 'simplecmp'),
            'manage_options',
            'simplecmp-auskunft',
            [Pages\AuskunftPage::class, 'render']
        );

        add_submenu_page(
            'simplecmp',
            __('Settings', 'simplecmp'),
            __('Settings', 'simplecmp'),
            'manage_options',
            'simplecmp-settings',
            [Pages\SettingsPage::class, 'render']
        );
    }
}
