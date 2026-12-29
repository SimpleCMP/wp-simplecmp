<?php

namespace SimpleCMP\WpSimpleCmp\Service;

use SimpleCMP\WpSimpleCmp\Database\Repositories\ServiceRepository;
use SimpleCMP\WpSimpleCmp\Database\Repositories\LibraryCacheRepository;
use SimpleCMP\WpSimpleCmp\Library\ServicesLibrary;

class ClassifierLookup
{
    private ServiceRepository $serviceRepo;
    private LibraryCacheRepository $cacheRepo;
    private ServicesLibrary $library;

    public function __construct()
    {
        global $wpdb;
        $this->serviceRepo = new ServiceRepository($wpdb);
        $this->cacheRepo = new LibraryCacheRepository($wpdb);
        $this->library = new ServicesLibrary();
    }

    /**
     * Three-tier classifier: registry → bundled library → upstream.
     */
    public function lookup(array $identifiers): array
    {
        $results = [];

        foreach ($identifiers as $identifier) {
            $results[$identifier] = $this->lookupSingle($identifier);
        }

        return $results;
    }

    /**
     * Lookup a single cookie/origin identifier.
     * Returns: 'curated' | 'recognised' | 'unknown'
     */
    public function lookupSingle(string $identifier): string
    {
        // Tier 1: Admin-curated DB registry
        $registryServices = $this->serviceRepo->findAll();
        foreach ($registryServices as $service) {
            if ($this->matchesService($identifier, $service)) {
                return 'curated';
            }
        }

        // Tier 2: Bundled JSON library
        foreach ($this->library->all() as $libraryService) {
            if ($this->matchesLibraryEntry($identifier, $libraryService)) {
                return 'recognised';
            }
        }

        // Tier 3: Upstream (server-to-server, cached)
        $upstreamUrl = get_option('simplecmp_library_upstream_url', '');
        if ($upstreamUrl) {
            $upstreamResult = $this->lookupUpstream($identifier, $upstreamUrl);
            if ($upstreamResult === 'recognised') {
                return 'recognised';
            }
        }

        return 'unknown';
    }

    /**
     * Identifier is a cookie name or an origin: a host, a URL, or host/path.
     */
    private function matchesService(string $identifier, object $service): bool
    {
        [$host, $path] = $this->hostAndPath($identifier);
        return LibraryMatcher::originMatches($host, $path, json_decode($service->origins ?? '[]', true) ?: [])
            || LibraryMatcher::cookieMatches($identifier, json_decode($service->cookies ?? '[]', true) ?: []);
    }

    private function matchesLibraryEntry(string $identifier, array $entry): bool
    {
        $matches = $entry['matches'] ?? [];
        [$host, $path] = $this->hostAndPath($identifier);
        return LibraryMatcher::originMatches($host, $path, array_merge($matches['origins'] ?? [], $matches['aliasOrigins'] ?? []))
            || LibraryMatcher::cookieMatches($identifier, $matches['cookies'] ?? []);
    }

    /** @return array{0: string, 1: ?string} */
    private function hostAndPath(string $identifier): array
    {
        if (str_contains($identifier, '://')) {
            return LibraryMatcher::hostAndPath($identifier);
        }
        [$host, $path] = LibraryMatcher::split($identifier);
        return [strtolower($host), $path];
    }

    private function lookupUpstream(string $identifier, string $upstreamUrl): ?string
    {
        $cacheKey = 'lookup_' . $identifier;
        $cached = $this->cacheRepo->find('lookup', $cacheKey);
        if ($cached) {
            $response = json_decode($cached->response_json, true);
            return ($response['status'] ?? '') === 'recognised' ? 'recognised' : 'unknown';
        }

        $dailyBudget = (int) get_option('simplecmp_library_upstream_daily_budget', 1000);
        $todayKey = 'simplecmp_upstream_calls_' . gmdate('Ymd');
        $todayCalls = (int) get_transient($todayKey);

        if ($todayCalls >= $dailyBudget) {
            return null;
        }

        set_transient($todayKey, $todayCalls + 1, DAY_IN_SECONDS);

        $response = wp_remote_post($upstreamUrl . '/lookup', [
            'timeout' => 5,
            'body' => json_encode(['identifiers' => [$identifier]]),
            'headers' => ['Content-Type' => 'application/json'],
        ]);

        if (is_wp_error($response)) {
            return null;
        }

        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);
        $status = ($data['results'][$identifier]['status'] ?? '') === 'known' ? 'recognised' : 'unknown';

        $this->cacheRepo->upsert('lookup', $cacheKey, json_encode(['status' => $status]), 86400);

        return $status;
    }
}
