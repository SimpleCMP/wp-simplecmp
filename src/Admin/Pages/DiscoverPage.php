<?php

namespace SimpleCMP\WpSimpleCmp\Admin\Pages;

use SimpleCMP\WpSimpleCmp\Frontend\Discover;
use SimpleCMP\WpSimpleCmp\Service\BridgeSecretProvider;

/**
 * Detections → Discover Trackers: walks the site's pages in a hidden
 * iframe so blocked embeds, scripts, cookies and requests end up in the
 * detection list without waiting for visitors. See Frontend\Discover.
 */
final class DiscoverPage
{
    public static function render(): void
    {
        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('Discover trackers', 'simplecmp') . '</h1>';
        echo '<p>' . esc_html__('Opens every page below in a hidden frame of this browser tab, for a few seconds each. Everything third-party the page loads or that SimpleCMP blocks is added to the detections. Keep the tab open until the sweep has finished.', 'simplecmp') . '</p>';

        if (!(new BridgeSecretProvider())->hasSecret()) {
            echo '<div class="notice notice-warning inline"><p>' . esc_html__('No signing key: cookies and requests seen in the browser cannot be reported, only blocked elements are recorded. Generate a key under Settings → Signing key.', 'simplecmp') . '</p></div>';
        }

        self::renderSweep(false);
        echo '<p><a class="button" href="' . esc_url(admin_url('admin.php?page=simplecmp-detections')) . '">' . esc_html__('Back to the detections', 'simplecmp') . '</a></p>';
        echo '</div>';
    }

    /**
     * Start/stop buttons, progress and the hidden frame. Fires the DOM
     * event `simplecmp-discover-done` when the sweep ends (the setup
     * assistant waits for it).
     */
    public static function renderSweep(bool $autoStart): void
    {
        $urls = Discover::urls();
        echo '<p><button type="button" class="button button-primary" id="simplecmp-discover-start">'
            . esc_html(sprintf(/* translators: %d: number of pages */ _n('Scan %d page', 'Scan %d pages', count($urls), 'simplecmp'), count($urls))) . '</button> ';
        echo '<button type="button" class="button" id="simplecmp-discover-stop" disabled>' . esc_html__('Stop', 'simplecmp') . '</button> ';
        echo '<span id="simplecmp-discover-status" aria-live="polite"></span></p>';
        echo '<progress id="simplecmp-discover-progress" max="' . count($urls) . '" value="0" style="width:100%;max-width:40rem"></progress>';

        echo '<details><summary>' . esc_html__('Pages', 'simplecmp') . '</summary><ol>';
        foreach ($urls as $url) {
            echo '<li><code>' . esc_html($url) . '</code></li>';
        }
        echo '</ol></details>';

        echo '<iframe id="simplecmp-discover-frame" title="" aria-hidden="true" tabindex="-1" style="position:absolute;width:1280px;height:800px;left:-10000px;top:0;border:0"></iframe>';

        $data = wp_json_encode([
            'urls' => $urls,
            'param' => Discover::PARAM,
            'dwellMs' => 4000,
            'running' => /* translators: 1: current page number, 2: total number of pages */ __('Scanning %1$d of %2$d …', 'simplecmp'),
            'done' => /* translators: %d: number of pages */ __('Done: %d pages scanned. The new detections are listed under Detections.', 'simplecmp'),
            'stopped' => /* translators: %d: number of pages */ __('Stopped after %d pages.', 'simplecmp'),
            'autoStart' => $autoStart,
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES);

        wp_print_inline_script_tag('(function(){'
            . 'var d=' . $data . ',i=0,stop=false,timer=null;'
            . 'var f=document.getElementById("simplecmp-discover-frame"),s=document.getElementById("simplecmp-discover-status"),'
            . 'p=document.getElementById("simplecmp-discover-progress"),b=document.getElementById("simplecmp-discover-start"),x=document.getElementById("simplecmp-discover-stop");'
            . 'function fmt(t,a,c){return t.replace("%1$d",a).replace("%2$d",c).replace("%d",a);}'
            . 'function next(){if(stop){s.textContent=fmt(d.stopped,i);finish();return;}'
            . 'if(i>=d.urls.length){s.textContent=fmt(d.done,d.urls.length);finish();return;}'
            . 's.textContent=fmt(d.running,i+1,d.urls.length);'
            . 'var u=new URL(d.urls[i],location.href);u.searchParams.set(d.param,"1");'
            . 'f.onload=function(){clearTimeout(timer);timer=setTimeout(function(){i++;p.value=i;next();},d.dwellMs);};'
            . 'clearTimeout(timer);timer=setTimeout(function(){i++;p.value=i;next();},d.dwellMs*4);'
            . 'f.src=u.toString();}'
            . 'function finish(){b.disabled=false;x.disabled=true;f.src="about:blank";document.dispatchEvent(new CustomEvent("simplecmp-discover-done"));}'
            . 'b.addEventListener("click",function(){i=0;stop=false;p.value=0;b.disabled=true;x.disabled=false;next();});'
            . 'x.addEventListener("click",function(){stop=true;});'
            . 'if(d.autoStart){b.click();}'
            . '})();');

    }
}
