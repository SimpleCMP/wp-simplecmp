<?php

namespace SimpleCMP\WpSimpleCmp\Admin;

use SimpleCMP\WpSimpleCmp\Core\Capability;
use SimpleCMP\WpSimpleCmp\Frontend\Preview;
use SimpleCMP\WpSimpleCmp\Service\PublishService;
use SimpleCMP\WpSimpleCmp\Support\Request;

/**
 * Publish, discard and restore, plus the reminders that unpublished
 * changes exist (notice on the SimpleCMP pages, node in the admin bar).
 */
final class PublishActions
{
    public static function register(): void
    {
        add_action('admin_post_simplecmp_publish', [self::class, 'handlePublish']);
        add_action('admin_post_simplecmp_discard', [self::class, 'handleDiscard']);
        add_action('admin_post_simplecmp_restore', [self::class, 'handleRestore']);
        add_action('admin_notices', [self::class, 'notice']);
        add_action('admin_bar_menu', [self::class, 'adminBar'], 90);
    }

    public static function handlePublish(): void
    {
        self::guard('simplecmp_publish');
        $note = sanitize_text_field((string) Request::post('note'));
        PublishService::publish('publish', get_current_user_id(), $note);
        self::back(Request::post('return'), 'published');
    }

    public static function handleDiscard(): void
    {
        self::guard('simplecmp_discard');
        PublishService::discardDraft();
        self::back(Request::post('return'), 'discarded');
    }

    public static function handleRestore(): void
    {
        self::guard('simplecmp_restore');
        $hash = (string) Request::post('version');
        if (preg_match('/^[a-f0-9]{64}$/', $hash) !== 1 || PublishService::loadState($hash) === null) {
            wp_die(esc_html__('This version cannot be restored.', 'simplecmp'), '', ['response' => 400]);
        }
        PublishService::restoreToDraft($hash);
        self::back('', 'restored');
    }

    /** Shown on the SimpleCMP pages while the draft differs from the live version. */
    public static function notice(): void
    {
        if (!self::onSimpleCmpPage() || !current_user_can(Capability::MANAGE)) {
            return;
        }
        $done = Request::get('simplecmp_done');
        $messages = [
            'published' => __('Published. Visitors now see the new configuration.', 'simplecmp'),
            'discarded' => __('Unpublished changes discarded. The draft is the live version again.', 'simplecmp'),
            'restored' => __('The selected version is now the draft. Check it and publish it to make it live.', 'simplecmp'),
        ];
        if (isset($messages[$done])) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html($messages[$done]) . '</p></div>';
        }
        // The overview shows the publish box itself, the assistant ends with it.
        if (in_array(Request::get('page'), ['simplecmp', 'simplecmp-setup'], true) || !PublishService::hasUnpublishedChanges()) {
            return;
        }
        echo '<div class="notice notice-warning simplecmp-draft-notice"><p><strong>'
            . esc_html__('Unpublished changes.', 'simplecmp') . '</strong> '
            . (PublishService::liveHash() === ''
                ? esc_html__('Nothing is published yet: visitors do not see SimpleCMP.', 'simplecmp')
                : esc_html__('Visitors still see the last published version.', 'simplecmp')) . ' '
            . '<a class="button button-small" href="' . esc_url(Preview::url()) . '" target="_blank" rel="noopener">' . esc_html__('Preview', 'simplecmp') . '</a> '
            . '<a class="button button-primary button-small" href="' . esc_url(admin_url('admin.php?page=simplecmp')) . '">' . esc_html__('Review and publish', 'simplecmp') . '</a>'
            . '</p></div>';
    }

    public static function adminBar(\WP_Admin_Bar $bar): void
    {
        // Before the first publish the setup notice is the hint that counts.
        if (!current_user_can(Capability::MANAGE) || PublishService::liveHash() === '' || !PublishService::hasUnpublishedChanges()) {
            return;
        }
        $bar->add_node([
            'id' => 'simplecmp-draft',
            'title' => esc_html__('SimpleCMP: unpublished changes', 'simplecmp'),
            'href' => admin_url('admin.php?page=simplecmp'),
        ]);
    }

    /** Publish form (button + optional note); reused by the overview and the wizard. */
    public static function publishForm(string $return = '', string $label = ''): void
    {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="simplecmp-publish-form">';
        wp_nonce_field('simplecmp_publish');
        echo '<input type="hidden" name="action" value="simplecmp_publish">';
        echo '<input type="hidden" name="return" value="' . esc_attr($return) . '">';
        echo '<p><label for="simplecmp-publish-note">' . esc_html__('Reason for the change (optional, stored in the audit trail)', 'simplecmp') . '</label><br>';
        echo '<input type="text" id="simplecmp-publish-note" name="note" class="regular-text" maxlength="500"></p>';
        submit_button($label !== '' ? $label : __('Publish', 'simplecmp'), 'primary', 'submit', false);
        echo '</form>';
    }

    public static function discardForm(): void
    {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="simplecmp-discard-form" onsubmit="return confirm(' . esc_attr(wp_json_encode(__('Discard all unpublished changes?', 'simplecmp'))) . ');">';
        wp_nonce_field('simplecmp_discard');
        echo '<input type="hidden" name="action" value="simplecmp_discard">';
        submit_button(__('Discard changes', 'simplecmp'), 'secondary', 'submit', false);
        echo '</form>';
    }

    private static function guard(string $nonceAction): void
    {
        if (!current_user_can(Capability::MANAGE)) {
            wp_die(esc_html__('You are not allowed to manage SimpleCMP.', 'simplecmp'), '', ['response' => 403]);
        }
        check_admin_referer($nonceAction);
    }

    private static function back(string $return, string $done): void
    {
        // Only our own pages: the value comes from a hidden field.
        $page = preg_match('/^simplecmp(-[a-z]+)?$/', $return) === 1 ? $return : 'simplecmp';
        wp_safe_redirect(add_query_arg(['page' => $page, 'simplecmp_done' => $done], admin_url('admin.php')));
        exit;
    }

    private static function onSimpleCmpPage(): bool
    {
        $page = (string) Request::get('page');
        return $page === 'simplecmp' || str_starts_with($page, 'simplecmp-');
    }
}
