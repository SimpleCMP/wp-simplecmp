<?php

namespace SimpleCMP\WpSimpleCmp\Tracker;

class MetaProvider implements TrackerProviderInterface
{
    public function getType(): string
    {
        return 'meta';
    }

    public function getDefaultServiceId(): string
    {
        return 'meta-pixel';
    }

    public function buildServiceData(array $config): array
    {
        return [
            'service_id' => $this->getDefaultServiceId(),
            'name' => 'Meta Pixel',
            'vendor' => 'Meta Platforms, Inc.',
            'vendor_country' => 'US',
        ];
    }

    public function getLoaderUrl(array $config): ?string
    {
        return 'https://connect.facebook.net/en_US/fbevents.js';
    }

    public function getBootstrapInlineScript(array $config): string
    {
        // fbq queue stub without the self-inserting <script> of Meta's
        // snippet: fbevents.js is emitted gated and drains the queue.
        $pixelId = wp_json_encode((string) ($config['pixel_id'] ?? ''));
        return "!function(f){if(f.fbq)return;var n=f.fbq=function(){n.callMethod?
n.callMethod.apply(n,arguments):n.queue.push(arguments)};
if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];}(window);
fbq('init', {$pixelId});
fbq('track', 'PageView');";
    }

    public function wantsLoadGate(): bool
    {
        return true;
    }

    public function wantsConsentMode(): bool
    {
        return true;
    }

    public function getConsentVendor(): ?string
    {
        return 'meta';
    }
}
