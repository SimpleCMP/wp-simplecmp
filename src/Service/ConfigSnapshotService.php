<?php

namespace SimpleCMP\WpSimpleCmp\Service;

use SimpleCMP\WpSimpleCmp\Database\Repositories\ConfigSnapshotRepository;
use SimpleCMP\WpSimpleCmp\Database\Repositories\ServiceRepository;

/**
 * Append-only snapshot of the banner configuration a visitor decides on.
 * The sha256 of its canonical JSON is the `versionHash` every consent-log
 * entry is bound to, so the audit trail can show what was on screen.
 */
final class ConfigSnapshotService
{
    /**
     * Writes a snapshot when the current configuration has none yet and
     * returns its hash; identical content returns the existing hash.
     */
    public function snapshotIfChanged(string $site, string $triggerEvent, int $userId = 0): string
    {
        global $wpdb;
        $canonicalJson = (new CanonicalJsonEncoder())->encode($this->currentConfig());
        $versionHash = hash('sha256', $canonicalJson);

        $repo = new ConfigSnapshotRepository($wpdb);
        if ($repo->find($site, $versionHash) === null) {
            $repo->insert($site, $versionHash, $canonicalJson, $triggerEvent, $userId);
        }
        return $versionHash;
    }

    private function currentConfig(): array
    {
        global $wpdb;
        return [
            'services' => array_map(static function ($s) {
                return [
                    'service_id' => $s->service_id,
                    'name' => $s->name,
                    'vendor' => $s->vendor,
                    'purposes' => json_decode($s->purposes ?? '[]', true),
                    'origins' => json_decode($s->origins ?? '[]', true),
                    'cookies' => json_decode($s->cookies ?? '[]', true),
                ];
            }, (new ServiceRepository($wpdb))->findAll()),
        ];
    }
}
