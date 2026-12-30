<?php

namespace SimpleCMP\WpSimpleCmp\Core;

/**
 * Who may set up SimpleCMP: users with the capability `manage_simplecmp`.
 *
 * Administrators always have it. The Editor role gets it when an
 * administrator allows that under Settings — consent texts and embeds
 * are editorial work, but the role's default rights must not change
 * behind the site owner's back.
 */
final class Capability
{
    public const MANAGE = 'manage_simplecmp';
    public const EDITORS_OPTION = 'simplecmp_editors_may_manage';

    public static function register(): void
    {
        // Covers administrators of sites created before activation and
        // super admins on a network, without touching every role.
        add_filter('user_has_cap', [self::class, 'grantToAdministrators'], 10, 1);
    }

    /**
     * @param array<string, bool> $allcaps
     * @return array<string, bool>
     */
    public static function grantToAdministrators(array $allcaps): array
    {
        if (!empty($allcaps['manage_options'])) {
            $allcaps[self::MANAGE] = true;
        }
        return $allcaps;
    }

    public static function setEditorsMayManage(bool $allow): void
    {
        update_option(self::EDITORS_OPTION, $allow ? '1' : '0', false);
        $role = get_role('editor');
        if ($role === null) {
            return;
        }
        if ($allow) {
            $role->add_cap(self::MANAGE);
        } else {
            $role->remove_cap(self::MANAGE);
        }
    }

    /** Removes the capability from every role (uninstall). */
    public static function removeFromRoles(): void
    {
        foreach (wp_roles()->role_objects as $role) {
            $role->remove_cap(self::MANAGE);
        }
    }
}
