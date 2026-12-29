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

}
