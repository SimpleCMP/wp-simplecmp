<?php

namespace SimpleCMP\WpSimpleCmp\Frontend;

use SimpleCMP\WpSimpleCmp\Core\Capability;
use SimpleCMP\WpSimpleCmp\Support\Request;

/**
 * `?simplecmp_preview=1` renders a page with the draft configuration, for
 * users who may manage SimpleCMP. The banner always opens (consent is kept
 * in sessionStorage under a fresh name), and nothing is logged or
 * reported: a preview decision is not a visitor's consent.
 */
final class Preview
{
    public const PARAM = 'simplecmp_preview';

    public static function active(): bool
    {
        return Request::get(self::PARAM) === '1'
            && function_exists('current_user_can') && current_user_can(Capability::MANAGE);
    }

    /** The preview embedded in the admin, where the compliance check runs. */
    public static function checking(): bool
    {
        return self::active() && Request::get('simplecmp_check') === '1';
    }

    public static function register(): void
    {
        // The admin bar would cover the top of the small embedded preview
        // and its buttons would count in the page's DOM checks.
        add_filter('show_admin_bar', static fn($show) => self::checking() ? false : $show);
    }

    public static function url(string $url = ''): string
    {
        return add_query_arg(self::PARAM, '1', $url !== '' ? $url : home_url('/'));
    }
}
