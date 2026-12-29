<?php

namespace SimpleCMP\WpSimpleCmp\Tracker;

class MicrosoftUetProvider implements TrackerProviderInterface
{
    public function getType(): string
    {
        return 'microsoft_uet';
    }

    public function getDefaultServiceId(): string
    {
        return 'microsoft-uet';
    }

    public function buildServiceData(array $config): array
    {
        return [
            'service_id' => $this->getDefaultServiceId(),
            'name' => 'Microsoft UET',
            'vendor' => 'Microsoft Corporation',
            'vendor_country' => 'US',
        ];
    }

    public function getLoaderUrl(array $config): ?string
    {
        return 'https://bat.bing.com/bat.js';
    }

    public function getBootstrapInlineScript(array $config): string
    {
        $tagId = wp_json_encode((string) ($config['tag_id'] ?? ''));
        return "window.uetq = window.uetq || [];
window.uetq.push('event', 'init', {ti: {$tagId}});";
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
        return 'microsoftUet';
    }
}
