<?php

namespace SimpleCMP\WpSimpleCmp\Frontend;

/**
 * Runs the engine's compliance audit inside the preview iframe.
 *
 * The bundle ships `SimpleCMP.audit(config)` (checks the configuration:
 * privacy link, reject on the first layer, opt-in defaults, …) and
 * `SimpleCMP.auditDom()` (checks the rendered banner: real buttons,
 * equal styling, WCAG contrast, accessible names). Running the engine's
 * own checks keeps them in step with the engine version — the TYPO3
 * extension has to mirror them in PHP.
 */
final class ComplianceAudit
{
    public static function script(array $initConfig): string
    {
        $config = (string) wp_json_encode($initConfig, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
        // The DOM checks need the mounted banner and its buttons; wait for
        // them (at most 6 s), then post both audits to the admin page.
        return '(function(){var config=' . $config . ',sent=false;'
            . 'function send(){if(sent)return;sent=true;var results=[];'
            . 'try{results=results.concat(window.SimpleCMP.audit(config));}catch(e){}'
            . 'try{results=results.concat(window.SimpleCMP.auditDom());}catch(e){}'
            . 'if(window.parent!==window){window.parent.postMessage({simplecmpAudit:results},window.location.origin);}}'
            . 'var started=Date.now();(function wait(){var b=document.querySelector("simplecmp-banner"),r=b&&b.shadowRoot;'
            . 'if((r&&r.querySelector("button"))||Date.now()-started>6000){setTimeout(send,300);return;}setTimeout(wait,150);})();'
            . '})();';
    }
}
