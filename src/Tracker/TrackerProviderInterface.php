<?php

namespace SimpleCMP\WpSimpleCmp\Tracker;

interface TrackerProviderInterface
{
    public function getType(): string;
    public function getDefaultServiceId(): string;
    public function buildServiceData(array $config): array;

    /**
     * URL of the vendor loader script, or null when the provider loads
     * nothing itself (signal-only).
     */
    public function getLoaderUrl(array $config): ?string;

    /**
     * Inline script that prepares the vendor queue (dataLayer, _paq,
     * uetq, fbq). It must NOT load anything itself: the loader is emitted
     * separately in the engine's gate shape and only runs after consent.
     * Consent Mode defaults are emitted by the engine, not here.
     */
    public function getBootstrapInlineScript(array $config): string;

    /** True when the loader must wait for consent (`block` posture). */
    public function wantsLoadGate(): bool;

    public function wantsConsentMode(): bool;

    /**
     * Consent Mode vendor key understood by the engine
     * (`google`, `meta`, `microsoftUet`), or null for none.
     */
    public function getConsentVendor(): ?string;
}
