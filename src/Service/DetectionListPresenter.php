<?php

namespace SimpleCMP\WpSimpleCmp\Service;

use SimpleCMP\WpSimpleCmp\Database\Repositories\ServiceRepository;
use SimpleCMP\WpSimpleCmp\Library\ServicesLibrary;

class DetectionListPresenter
{
    private ServiceRepository $serviceRepo;
    private ServicesLibrary $library;

    public function __construct()
    {
        global $wpdb;
        $this->serviceRepo = new ServiceRepository($wpdb);
        $this->library = new ServicesLibrary();
    }

    /**
     * Enrich a detection row with its classifier state.
     *
     * @return string 'curated' | 'recognised' | 'unknown' | 'dismissed'
     */
    public function determineState(object $detection): string
    {
        if (!empty($detection->dismissed_at) && $detection->dismissed_at > 0) {
            return 'dismissed';
        }

        $isCookie = $detection->kind === 'cookie';
        // Bridge v2 reports resources (script/iframe/image/link/request)
        // with the URL as identifier: match host and path.
        [$host, $path] = $isCookie
            ? ['', null]
            : LibraryMatcher::hostAndPath((string) $detection->identifier, $detection->origin ?: null);

        foreach ($this->serviceRepo->findAll() as $service) {
            $matched = $isCookie
                ? LibraryMatcher::cookieMatches((string) $detection->identifier, json_decode($service->cookies ?? '[]', true) ?: [])
                : LibraryMatcher::originMatches($host, $path, json_decode($service->origins ?? '[]', true) ?: []);
            if ($matched) {
                return 'curated';
            }
        }

        foreach ($this->library->all() as $entry) {
            $matches = $entry['matches'] ?? [];
            $matched = $isCookie
                ? LibraryMatcher::cookieMatches((string) $detection->identifier, $matches['cookies'] ?? [])
                : LibraryMatcher::originMatches($host, $path, array_merge($matches['origins'] ?? [], $matches['aliasOrigins'] ?? []));
            if ($matched) {
                return 'recognised';
            }
        }

        return 'unknown';
    }

    /**
     * The library service a detection belongs to. Cookies match by name
     * (plain, /regex/ or {name, requireOrigin}), resources by host and
     * path: a path-scoped origin beats a host match, so a Maps embed gives
     * Google Maps rather than Google.
     */
    public function bestLibraryMatch(object $detection): ?string
    {
        $isCookie = $detection->kind === 'cookie';
        [$host, $path] = $isCookie
            ? ['', null]
            : LibraryMatcher::hostAndPath((string) $detection->identifier, $detection->origin ?: null);

        $bestId = null;
        $bestRank = LibraryMatcher::NONE;
        foreach ($this->library->all() as $entry) {
            $matches = $entry['matches'] ?? [];
            if ($isCookie) {
                if (LibraryMatcher::cookieMatches((string) $detection->identifier, $matches['cookies'] ?? [])) {
                    return $entry['service_id'] ?? null;
                }
                continue;
            }
            $rank = LibraryMatcher::rank($host, $path, array_merge($matches['origins'] ?? [], $matches['aliasOrigins'] ?? []));
            if ($rank > $bestRank) {
                $bestRank = $rank;
                $bestId = $entry['service_id'] ?? null;
                if ($rank === LibraryMatcher::PATH) {
                    break;
                }
            }
        }
        return $bestId;
    }
}
