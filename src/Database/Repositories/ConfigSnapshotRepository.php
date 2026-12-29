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
        return $this->wpdb->get_row(
            $this->wpdb->prepare(
                "SELECT * FROM $this->table WHERE site = %s AND version_hash = %s",
                $site, $versionHash
            ),
            OBJECT
        ) ?: null;
    }

    /**
     * @return object[]
     */
    public function findBySite(string $site, int $limit = 50, int $offset = 0): array
    {
        return $this->wpdb->get_results(
            $this->wpdb->prepare(
                "SELECT * FROM $this->table WHERE site = %s ORDER BY created_at DESC LIMIT %d OFFSET %d",
                $site, $limit, $offset
            ),
            OBJECT
        ) ?: [];
    }

    public function countBySite(string $site): int
    {
        return (int) $this->wpdb->get_var(
            $this->wpdb->prepare("SELECT COUNT(*) FROM $this->table WHERE site = %s", $site)
        );
    }

    public function insert(string $site, string $versionHash, string $canonicalJson, string $triggerEvent, int $userId): ?int
    {
        $existing = $this->find($site, $versionHash);
        if ($existing) {
            return null; // Deduplicated
        }

        $this->wpdb->insert($this->table, [
            'site' => $site,
            'version_hash' => $versionHash,
            'canonical_json' => $canonicalJson,
            'trigger_event' => $triggerEvent,
            'creator_be_user' => $userId,
            'created_at' => current_time('mysql'),
        ]);

        return $this->wpdb->insert_id;
    }

    public function findPrevious(string $site, string $versionHash): ?object
    {
        $current = $this->find($site, $versionHash);
        if (!$current) return null;

        return $this->wpdb->get_row(
            $this->wpdb->prepare(
                "SELECT * FROM $this->table WHERE site = %s AND created_at < %s ORDER BY created_at DESC LIMIT 1",
                $site, $current->created_at
            ),
            OBJECT
        ) ?: null;
    }

    public function deleteOlderThan(int $timestamp, string $site): int
    {
        return (int) $this->wpdb->query(
            $this->wpdb->prepare(
                "DELETE FROM $this->table WHERE site = %s AND UNIX_TIMESTAMP(created_at) < %d",
                $site, $timestamp
            )
        );
    }

    /**
     * Snapshots of a site created before $timestamp that no consent-log row
     * refers to, excluding the newest snapshot (the live configuration).
     *
     * @return list<int> ids
     */
    public function findExpendable(string $site, int $timestamp): array
    {
        $logs = $this->wpdb->prefix . 'simplecmp_consent_logs';
        $ids = $this->wpdb->get_col($this->wpdb->prepare(
            "SELECT s.id FROM $this->table s
             WHERE s.site = %s AND s.created_at < %s
               AND s.id <> (SELECT id FROM (SELECT id FROM $this->table WHERE site = %s ORDER BY created_at DESC, id DESC LIMIT 1) newest)
               AND NOT EXISTS (SELECT 1 FROM $logs l WHERE l.site = s.site AND l.version_hash = s.version_hash)",
            $site, wp_date('Y-m-d H:i:s', $timestamp), $site
        ));
        return array_map('intval', $ids ?: []);
    }

    /** @param list<int> $ids */
    public function deleteIds(array $ids): int
    {
        if ($ids === []) {
            return 0;
        }
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        return (int) $this->wpdb->query($this->wpdb->prepare("DELETE FROM $this->table WHERE id IN ($placeholders)", $ids));
    }
}
