<?php

namespace SimpleCMP\WpSimpleCmp\Database\Repositories;

class ConfigSnapshotRepository extends AbstractRepository
{
    protected function tableName(): string
    {
        return 'simplecmp_config_snapshots';
    }

    public function find(string $site, string $versionHash): ?object
    {
        $wpdb = $this->wpdb;
        return $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM %i WHERE site = %s AND version_hash = %s",
                $this->table, $site, $versionHash
            ),
            OBJECT
        ) ?: null;
    }

    /**
     * @return object[]
     */
    public function findBySite(string $site, int $limit = 50, int $offset = 0): array
    {
        $wpdb = $this->wpdb;
        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM %i WHERE site = %s ORDER BY created_at DESC LIMIT %d OFFSET %d",
                $this->table, $site, $limit, $offset
            ),
            OBJECT
        ) ?: [];
    }

    public function countBySite(string $site): int
    {
        $wpdb = $this->wpdb;
        return (int) $wpdb->get_var(
            $wpdb->prepare("SELECT COUNT(*) FROM %i WHERE site = %s", $this->table, $site)
        );
    }

    public function insert(string $site, string $versionHash, string $canonicalJson, string $triggerEvent, int $userId): ?int
    {
        $wpdb = $this->wpdb;
        $existing = $this->find($site, $versionHash);
        if ($existing) {
            return null; // Deduplicated
        }

        $wpdb->insert($this->table, [
            'site' => $site,
            'version_hash' => $versionHash,
            'canonical_json' => $canonicalJson,
            'trigger_event' => $triggerEvent,
            'creator_be_user' => $userId,
            'created_at' => current_time('mysql'),
        ]);

        return $wpdb->insert_id;
    }

    public function findPrevious(string $site, string $versionHash): ?object
    {
        $wpdb = $this->wpdb;
        $current = $this->find($site, $versionHash);
        if (!$current) return null;

        return $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM %i WHERE site = %s AND created_at < %s ORDER BY created_at DESC LIMIT 1",
                $this->table, $site, $current->created_at
            ),
            OBJECT
        ) ?: null;
    }

    public function deleteOlderThan(int $timestamp, string $site): int
    {
        $wpdb = $this->wpdb;
        return (int) $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM %i WHERE site = %s AND UNIX_TIMESTAMP(created_at) < %d",
                $this->table, $site, $timestamp
            )
        );
    }

    /**
     * Snapshots of a site created before $timestamp that no consent-log row
     * refers to, excluding the newest and the live snapshot.
     *
     * @return list<int> ids
     */
    public function findExpendable(string $site, int $timestamp, string $liveHash = ''): array
    {
        $wpdb = $this->wpdb;
        $logs = $wpdb->prefix . 'simplecmp_consent_logs';
        // The live version stays even when it is old and nobody has decided
        // on it yet: the frontend renders from it.
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT s.id FROM %i s
             WHERE s.site = %s AND s.created_at < %s AND s.version_hash <> %s
               AND s.id <> (SELECT id FROM (SELECT id FROM %i WHERE site = %s ORDER BY created_at DESC, id DESC LIMIT 1) newest)
               AND NOT EXISTS (SELECT 1 FROM %i l WHERE l.site = s.site AND l.version_hash = s.version_hash)",
            $this->table, $site, wp_date('Y-m-d H:i:s', $timestamp), $liveHash, $this->table, $site, $logs
        ));
        return array_map('intval', $ids ?: []);
    }

    /** @param list<int> $ids */
    public function deleteIds(array $ids): int
    {
        $wpdb = $this->wpdb;
        if ($ids === []) {
            return 0;
        }
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        return (int) $wpdb->query($wpdb->prepare("DELETE FROM %i WHERE id IN ($placeholders)", array_merge([$this->table], $ids)));
    }
}
