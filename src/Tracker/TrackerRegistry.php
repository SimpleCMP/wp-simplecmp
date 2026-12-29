<?php

namespace SimpleCMP\WpSimpleCmp\Tracker;

class TrackerRegistry
{
    /** @var TrackerProviderInterface[] */
    private array $providers = [];

    public function __construct()
    {
        foreach ([
            new Ga4Provider(),
            new GtmProvider(),
            new MatomoProvider(),
            new MetaProvider(),
            new MicrosoftUetProvider(),
        ] as $provider) {
            $this->register($provider);
        }

        // Third-party providers: add_filter('simplecmp_tracker_providers', …)
        // and append TrackerProviderInterface instances.
        foreach ((array) apply_filters('simplecmp_tracker_providers', []) as $provider) {
            if ($provider instanceof TrackerProviderInterface) {
                $this->register($provider);
            }
        }
    }

    public function register(TrackerProviderInterface $provider): void
    {
        $this->providers[$provider->getType()] = $provider;
    }

    /**
     * @return TrackerProviderInterface[]
     */
    public function all(): array
    {
        return $this->providers;
    }

    public function get(string $type): ?TrackerProviderInterface
    {
        return $this->providers[$type] ?? null;
    }
}
