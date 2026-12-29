<?php

namespace SimpleCMP\WpSimpleCmp\Frontend;

/**
 * Applies the Theme Designer's colours and banner position to the
 * SimpleCMP components.
 *
 * The components render into shadow roots, so a light-DOM stylesheet
 * cannot reach them. Like t3-simplecmp (RegisterAssets::injectTheme) the
 * rules are adopted into every component's shadow root from a small inline
 * script. `!important` on the custom properties is needed because the
 * framework adapters (bootstrap5, tailwind4, …) set the same properties
 * from the light DOM, and inherited values win over `:host` ones.
 */
final class ThemeStyles
{
    public const POSITIONS = [
        'top-left' => ['var(--simplecmp-spacing) auto auto var(--simplecmp-spacing)', 'none', null],
        'top-center' => ['var(--simplecmp-spacing) auto auto 50%', 'translateX(-50%)', self::CENTER_WIDTH],
        'top-right' => ['var(--simplecmp-spacing) var(--simplecmp-spacing) auto auto', 'none', null],
        'middle-left' => ['50% auto auto var(--simplecmp-spacing)', 'translateY(-50%)', null],
        'middle-center' => ['50% auto auto 50%', 'translate(-50%, -50%)', self::CENTER_WIDTH],
        'middle-right' => ['50% var(--simplecmp-spacing) auto auto', 'translateY(-50%)', null],
        'bottom-left' => ['auto auto var(--simplecmp-spacing) var(--simplecmp-spacing)', 'none', null],
        'bottom-center' => ['auto auto var(--simplecmp-spacing) 50%', 'translateX(-50%)', self::CENTER_WIDTH],
        'bottom-right' => ['auto var(--simplecmp-spacing) var(--simplecmp-spacing) auto', 'none', null],
        'top-full' => ['0 0 auto 0', 'none', '100%'],
        'bottom-full' => ['auto 0 0 0', 'none', '100%'],
    ];

    /** Keys stored by plugin versions before 0.5 */
    public const LEGACY_POSITIONS = [
        'center-left' => 'middle-left',
        'center-center' => 'middle-center',
        'center-right' => 'middle-right',
    ];

    private const CENTER_WIDTH = 'min(30rem, calc(100vw - 2 * var(--simplecmp-spacing)))';

    private const SELECTORS = [
        'simplecmp-banner',
        'simplecmp-modal',
        'simplecmp-purpose-group',
        'simplecmp-service-toggle',
        'simplecmp-trigger',
        'simplecmp-policy-links',
        'simplecmp-contextual-notice',
    ];

    /**
     * CSS rules for the stored tokens; empty when nothing is set.
     *
     * @return list<string>
     */
    public static function rules(array $tokens): array
    {
        $declarations = [];

        $brand = self::hex($tokens['brandColor'] ?? null);
        if ($brand !== null) {
            $declarations[] = '--simplecmp-color-primary: ' . $brand . ' !important;';
            $declarations[] = '--simplecmp-color-primary-hover: color-mix(in srgb, ' . $brand . ' 82%, #000) !important;';
        }

        $surface = self::hex($tokens['surfaceColor'] ?? null);
        if ($surface !== null) {
            $declarations[] = '--simplecmp-color-bg: ' . $surface . ' !important;';
            // The bundle's text colours are dark. On a dark surface they
            // would be unreadable, so switch text, muted text, alternate
            // surface and border to light variants.
            if (self::luminance($surface) < 0.18) {
                $declarations[] = '--simplecmp-color-text: #f5f7f9 !important;';
                $declarations[] = '--simplecmp-color-text-muted: #c5ccd4 !important;';
                $declarations[] = '--simplecmp-color-bg-alt: color-mix(in srgb, ' . $surface . ' 88%, #fff) !important;';
                $declarations[] = '--simplecmp-color-border: color-mix(in srgb, ' . $surface . ' 70%, #fff) !important;';
            } else {
                $declarations[] = '--simplecmp-color-bg-alt: color-mix(in srgb, ' . $surface . ' 95%, #000) !important;';
            }
        }

        $position = (string) ($tokens['position'] ?? '');
        $position = self::LEGACY_POSITIONS[$position] ?? $position;
        if (isset(self::POSITIONS[$position])) {
            [$inset, $transform, $maxWidth] = self::POSITIONS[$position];
            $declarations[] = '--simplecmp-banner-inset: ' . $inset . ';';
            $declarations[] = '--simplecmp-banner-transform: ' . $transform . ';';
            if ($maxWidth !== null) {
                $declarations[] = '--simplecmp-banner-max-width: ' . $maxWidth . ';';
            }
            // Full-width bars read as a notification bar, not a card.
            if (str_ends_with($position, '-full')) {
                $declarations[] = '--simplecmp-radius: 0 !important;';
                $declarations[] = '--simplecmp-shadow: none !important;';
            }
        }

        if ($declarations === []) {
            return [];
        }

        return [
            ':host { ' . implode(' ', $declarations) . ' }',
            // Centered positions use left: 50%, which leaves the fixed host
            // only half the viewport; give it the width explicitly.
            ':host(simplecmp-banner) { width: var(--simplecmp-banner-max-width, auto) !important; }',
        ];
    }

    /** Inline script that adopts the rules into the shadow roots. */
    public static function script(array $rules): string
    {
        $payload = wp_json_encode(
            ['css' => implode(' ', $rules), 'selectors' => self::SELECTORS],
            JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
        );

        return '(function(){'
            . 'var p=' . $payload . ',s=new CSSStyleSheet();s.replaceSync(p.css);'
            . 'function adopt(r){p.selectors.forEach(function(q){r.querySelectorAll(q).forEach(function(el){'
            . 'if(!el.shadowRoot)return;'
            . 'if(el.shadowRoot.adoptedStyleSheets.indexOf(s)===-1){el.shadowRoot.adoptedStyleSheets=el.shadowRoot.adoptedStyleSheets.concat(s);}'
            . 'adopt(el.shadowRoot);});});}'
            . 'function start(){adopt(document);new MutationObserver(function(){adopt(document);}).observe(document.body,{subtree:true,childList:true});}'
            . 'if(document.body){start();}else{document.addEventListener("DOMContentLoaded",start);}'
            . '})();';
    }

    /** WCAG contrast ratio of two #rrggbb colours. */
    public static function contrast(string $a, string $b): float
    {
        $la = self::luminance($a);
        $lb = self::luminance($b);
        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    private static function luminance(string $hex): float
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        $channel = static function (string $c): float {
            $v = hexdec($c) / 255;
            return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        };
        return 0.2126 * $channel(substr($hex, 0, 2))
            + 0.7152 * $channel(substr($hex, 2, 2))
            + 0.0722 * $channel(substr($hex, 4, 2));
    }

    /** Only #rgb / #rrggbb reach the CSS: no breakout out of the rule. */
    private static function hex(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^#(?:[0-9a-fA-F]{3}){1,2}$/', $value) ? strtolower($value) : null;
    }
}
