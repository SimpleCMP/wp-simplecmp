<?php

namespace SimpleCMP\WpSimpleCmp\Database\Repositories;

/**
 * Append-only record of every publish: who made which configuration
 * version live, when and why. Snapshots are deduplicated by content, so
 * going back to an earlier version re-uses its snapshot — the event row
 * is what records that it happened.
 */
class PublishEventRepository extends AbstractRepository
{
    protected function tableName(): string
    {
        return 'simplecmp_publish_events';
    }

    public function insert(string $site, string $versionHash, string $triggerEvent, int $userId, string $note = ''): int
    {
        $wpdb = $this->wpdb;
        $wpdb->insert($this->table, [
            'created_at' => current_time('mysql'),
            'site' => $site,
            'version_hash' => $versionHash,
            'trigger_event' => $triggerEvent,
            'user_id' => $userId,
            'note' => $note,
        ]);
        return (int) $wpdb->insert_id;
    }

    /**
     * @return object[]
     */
    public function findBySite(string $site, int $limit = 50, int $offset = 0): array
    {
        $wpdb = $this->wpdb;
        return $wpdb->get_results(
            $wpdb->prepare(
                'SELECT * FROM %i WHERE site = %s ORDER BY id DESC LIMIT %d OFFSET %d',
                $this->table, $site, $limit, $offset
            ),
            OBJECT
        ) ?: [];
    }

    public function countBySite(string $site): int
    {
        $wpdb = $this->wpdb;
        return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE site = %s', $this->table, $site));
    }

    /**
     * @return string[] hashes that were ever live
     */
    public function publishedHashes(string $site): array
    {
        $wpdb = $this->wpdb;
        return $wpdb->get_col($wpdb->prepare('SELECT DISTINCT version_hash FROM %i WHERE site = %s', $this->table, $site)) ?: [];
    }
}
