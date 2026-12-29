<?php

namespace SimpleCMP\WpSimpleCmp\Tracker;

class MatomoProvider implements TrackerProviderInterface
{
    public function getType(): string
    {
        return 'matomo';
    }

    public function getDefaultServiceId(): string
    {
        return 'matomo';
    }

    public function buildServiceData(array $config): array
    {
        return [
            'service_id' => $this->getDefaultServiceId(),
            'name' => 'Matomo',
            'vendor' => 'InnoCraft Ltd',
            'vendor_country' => 'NZ',
        ];
    }

    public function getLoaderUrl(array $config): ?string
    {
        return rtrim((string) ($config['matomo_url'] ?? ''), '/') . '/matomo.js';
    }

    public function getBootstrapInlineScript(array $config): string
    {
        $siteId = wp_json_encode((string) ($config['site_id'] ?? ''));
        $trackerUrl = wp_json_encode(rtrim((string) ($config['matomo_url'] ?? ''), '/') . '/matomo.php');
        return "window._paq = window._paq || [];
window._paq.push(['setTrackerUrl', {$trackerUrl}]);
window._paq.push(['setSiteId', {$siteId}]);
window._paq.push(['enableLinkTracking']);
window._paq.push(['trackPageView']);";
    }

    public function wantsLoadGate(): bool
    {
        return true;
    }

    public function wantsConsentMode(): bool
    {
        return false;
    }

    public function getConsentVendor(): ?string
    {
        return null;
    }
}
