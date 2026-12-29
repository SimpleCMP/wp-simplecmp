<?php

namespace SimpleCMP\WpSimpleCmp\Tracker;

class GtmProvider implements TrackerProviderInterface
{
    public function getType(): string
    {
        return 'gtm';
    }

    public function getDefaultServiceId(): string
    {
        return 'google-tag-manager';
    }

    public function buildServiceData(array $config): array
    {
        return [
            'service_id' => $this->getDefaultServiceId(),
            'name' => 'Google Tag Manager',
            'vendor' => 'Google LLC',
            'vendor_country' => 'US',
        ];
    }

    public function getLoaderUrl(array $config): ?string
    {
        return 'https://www.googletagmanager.com/gtm.js?id=' . rawurlencode((string) ($config['container_id'] ?? ''));
    }

    public function getBootstrapInlineScript(array $config): string
    {
        return "window.dataLayer = window.dataLayer || [];
window.dataLayer.push({'gtm.start': Date.now(), 'event': 'gtm.js'});";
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
        return 'google';
    }
}
