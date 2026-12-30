<?php

namespace SimpleCMP\WpSimpleCmp\Admin\Pages;

use SimpleCMP\WpSimpleCmp\Admin\ComplianceLabels;
use SimpleCMP\WpSimpleCmp\Admin\PublishActions;
use SimpleCMP\WpSimpleCmp\Admin\SetupNotice;
use SimpleCMP\WpSimpleCmp\Database\Repositories\PublishEventRepository;
use SimpleCMP\WpSimpleCmp\Frontend\Preview;
use SimpleCMP\WpSimpleCmp\Service\ConfigState;
use SimpleCMP\WpSimpleCmp\Service\PublishService;
use SimpleCMP\WpSimpleCmp\Service\StateDiff;

/**
 * Start page: is the banner live, what is waiting to be published, does
 * the draft pass the compliance checks — and the publish button.
 */
final class OverviewPage
{
    public static function render(): void
    {
        global $wpdb;
        $liveHash = PublishService::liveHash();
        $live = $liveHash !== '' ? PublishService::loadState($liveHash) : null;
        $draft = ConfigState::fromDraft();
        $pending = ConfigState::hash($draft) !== $liveHash;
        $lastEvent = (new PublishEventRepository($wpdb))->findBySite(ConfigState::SITE, 1)[0] ?? null;

        echo '<div class="wrap simplecmp-overview">';
        echo '<h1>' . esc_html__('SimpleCMP', 'simplecmp') . '</h1>';

        if (!SetupNotice::completed()) {
            echo '<div class="simplecmp-card simplecmp-card-highlight">';
            echo '<h2>' . esc_html__('Set up SimpleCMP', 'simplecmp') . '</h2>';
            echo '<p>' . esc_html__('The setup assistant scans your website for embeds and trackers, adds the matching services, sets up the links and the design and shows you the banner before it goes live. It takes about five minutes.', 'simplecmp') . '</p>';
            echo '<p><a class="button button-primary button-hero" href="' . esc_url(admin_url('admin.php?page=simplecmp-setup')) . '">' . esc_html__('Start the setup assistant', 'simplecmp') . '</a></p>';
            echo '</div>';
        }

        // Status of what visitors get.
        $liveEnabled = is_array($live) && ($live['settings']['simplecmp_enabled'] ?? '') === '1';
        echo '<div class="simplecmp-card">';
        echo '<h2>' . esc_html__('What visitors see', 'simplecmp') . '</h2>';
        echo '<p class="simplecmp-status ' . ($liveEnabled ? 'is-on' : 'is-off') . '">'
            . ($liveEnabled
                ? esc_html__('The consent banner is active on your website.', 'simplecmp')
                : esc_html__('The consent banner is switched off: visitors see no banner and nothing is blocked.', 'simplecmp'))
            . '</p>';
        if ($lastEvent) {
            $user = $lastEvent->user_id ? get_userdata((int) $lastEvent->user_id) : null;
            echo '<p>' . esc_html(sprintf(
                /* translators: 1: date and time, 2: user name, 3: short version id */
                __('Published on %1$s by %2$s (version %3$s).', 'simplecmp'),
                mysql2date(get_option('date_format') . ' ' . get_option('time_format'), $lastEvent->created_at),
                $user ? $user->display_name : __('the system', 'simplecmp'),
                substr((string) $lastEvent->version_hash, 0, 8)
            )) . ' <a href="' . esc_url(admin_url('admin.php?page=simplecmp-audit')) . '">' . esc_html__('All versions', 'simplecmp') . '</a></p>';
        }
        echo '</div>';

        // Draft waiting to be published.
        echo '<div class="simplecmp-card' . ($pending ? ' simplecmp-card-pending' : '') . '">';
        if ($pending) {
            echo '<h2>' . esc_html__('Unpublished changes', 'simplecmp') . '</h2>';
            echo '<ul class="ul-disc">';
            foreach (StateDiff::summary($live, $draft) as $line) {
                echo '<li>' . esc_html($line) . '</li>';
            }
            echo '</ul>';
            echo '<p>' . esc_html__('Check the preview and the compliance check below, then publish. Every published version is kept: each visitor’s decision is stored with the version they saw.', 'simplecmp') . '</p>';
            echo '<div class="simplecmp-actions">';
            PublishActions::publishForm('simplecmp');
            PublishActions::discardForm();
            echo '</div>';
        } else {
            echo '<h2>' . esc_html__('No unpublished changes', 'simplecmp') . '</h2>';
            echo '<p>' . esc_html__('Changes you make on the other SimpleCMP pages are collected here as a draft until you publish them.', 'simplecmp') . '</p>';
        }
        echo '</div>';

        self::renderPreviewAndCheck($pending
            ? __('Preview of the draft and compliance check', 'simplecmp')
            : __('Preview and compliance check', 'simplecmp'));

        echo '</div>';
    }

    /**
     * The draft in an iframe, with the engine's compliance audit run inside
     * it and listed next to it. Used by the overview and the assistant.
     */
    public static function renderPreviewAndCheck(string $heading): void
    {
        $previewUrl = add_query_arg('simplecmp_check', '1', Preview::url());

        echo '<div class="simplecmp-card">';
        echo '<h2>' . esc_html($heading) . '</h2>';
        echo '<p>' . esc_html__('This is your home page with the current draft. The banner opens every time; decisions made here are not stored or logged.', 'simplecmp')
            . ' <a href="' . esc_url(Preview::url()) . '" target="_blank" rel="noopener">' . esc_html__('Open the preview in a new tab', 'simplecmp') . '</a></p>';
        echo '<div class="simplecmp-preview-grid">';
        echo '<iframe class="simplecmp-preview-frame" src="' . esc_url($previewUrl) . '" title="' . esc_attr__('Preview of the consent banner', 'simplecmp') . '"></iframe>';
        echo '<div class="simplecmp-check" aria-live="polite"><h3>' . esc_html__('Compliance check', 'simplecmp') . '</h3>'
            . '<p class="simplecmp-check-wait">' . esc_html__('Checking the banner …', 'simplecmp') . '</p><ul class="simplecmp-check-list"></ul></div>';
        echo '</div></div>';

        $pages = [];
        foreach (ComplianceLabels::all() as $id => $label) {
            $pages[$id] = $label + ['url' => admin_url('admin.php?page=' . $label['page'])];
        }
        $data = wp_json_encode([
            'labels' => $pages,
            'critical' => __('Must be fixed', 'simplecmp'),
            'warning' => __('Please check', 'simplecmp'),
            'passed' => __('OK', 'simplecmp'),
            'fixLink' => __('Fix it', 'simplecmp'),
            'details' => __('Technical details', 'simplecmp'),
            'summaryOk' => __('All checks passed.', 'simplecmp'),
            /* translators: %d: number of findings */
            'summaryIssues' => __('%d finding(s) need your attention.', 'simplecmp'),
            'timeout' => __('The check did not finish. Is SimpleCMP blocked by another plugin on the home page? Open the preview in a new tab to see.', 'simplecmp'),
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES);

        wp_print_inline_script_tag('(function(){var d=' . $data . ';'
            . 'var box=document.querySelector(".simplecmp-check"),list=box.querySelector(".simplecmp-check-list"),wait=box.querySelector(".simplecmp-check-wait"),done=false;'
            . 'function el(t,c,x){var e=document.createElement(t);if(c)e.className=c;if(x)e.textContent=x;return e;}'
            . 'window.addEventListener("message",function(ev){if(ev.origin!==location.origin||!ev.data||!ev.data.simplecmpAudit||done)return;done=true;'
            . 'var r=ev.data.simplecmpAudit.slice().sort(function(a,b){var o={critical:0,warning:1,info:2};return (a.passed-b.passed)||(o[a.severity]-o[b.severity]);});'
            . 'var issues=r.filter(function(x){return !x.passed;}).length;wait.textContent=issues?d.summaryIssues.replace("%d",issues):d.summaryOk;'
            . 'r.forEach(function(x){var l=d.labels[x.id]||{title:x.title,fix:"",url:""};var li=el("li","simplecmp-check-item "+(x.passed?"is-passed":"is-"+x.severity));'
            . 'li.appendChild(el("span","simplecmp-check-badge",x.passed?d.passed:d[x.severity]||x.severity));li.appendChild(el("strong","",l.title));'
            . 'if(!x.passed){if(l.fix)li.appendChild(el("p","",l.fix));if(l.url){var a=el("a","",d.fixLink);a.href=l.url;li.appendChild(a);}'
            . 'var det=el("details");det.appendChild(el("summary","",d.details));det.appendChild(el("p","",x.detail));li.appendChild(det);}'
            . 'list.appendChild(li);});});'
            . 'setTimeout(function(){if(!done){wait.textContent=d.timeout;}},20000);'
            . '})();');
    }
}
