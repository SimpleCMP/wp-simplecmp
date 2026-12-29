<?php

namespace SimpleCMP\WpSimpleCmp\Database\Repositories;

class ConsentLogRepository extends AbstractRepository
{
    protected function tableName(): string
    {
        return 'simplecmp_consent_logs';
    }

    public function upsert(array $data): bool
    {
        $wpdb = $this->wpdb;
        $existing = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT id FROM %i
                 WHERE site = %s AND visitor_id_sha256 = %s AND version_hash = %s AND decision_hash = %s",
                $this->table, $data['site'], $data['visitor_id_sha256'], $data['version_hash'], $data['decision_hash']
            ),
            OBJECT
        );

        if ($existing) {
            return false; // Deduplicated
        }

        $data['created_at'] = current_time('mysql');
        $wpdb->insert($this->table, $data);
        return true;
    }

    /**
     * @return object[]
     */
    public function findByVisitor(string $site, string $visitorIdSha256): array
    {
        $wpdb = $this->wpdb;
        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM %i WHERE site = %s AND visitor_id_sha256 = %s ORDER BY created_at DESC",
                $this->table, $site, $visitorIdSha256
            ),
            OBJECT
        ) ?: [];
    }

    /**
     * @return object[]
     */
    public function findByHash(string $versionHash, int $limit = 100): array
    {
        $wpdb = $this->wpdb;
        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM %i WHERE version_hash = %s ORDER BY created_at DESC LIMIT %d",
                $this->table, $versionHash, $limit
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

    public function deleteBySite(string $site): int
    {
        $wpdb = $this->wpdb;
        return (int) $wpdb->query(
            $wpdb->prepare("DELETE FROM %i WHERE site = %s", $this->table, $site)
        );
    }

    public function deleteOlderThan(int $timestamp): int
    {
        $wpdb = $this->wpdb;
        return (int) $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM %i WHERE UNIX_TIMESTAMP(created_at) < %d", $this->table, $timestamp)
        );
    }

    /** Rows of a site created before $timestamp (retention). */
    public function countOlderThan(string $site, int $timestamp): int
    {
        $wpdb = $this->wpdb;
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i WHERE site = %s AND created_at < %s",
            $this->table, $site, wp_date('Y-m-d H:i:s', $timestamp)
        ));
    }

    public function deleteOlderThanForSite(string $site, int $timestamp): int
    {
        $wpdb = $this->wpdb;
        return (int) $wpdb->query($wpdb->prepare(
            "DELETE FROM %i WHERE site = %s AND created_at < %s",
            $this->table, $site, wp_date('Y-m-d H:i:s', $timestamp)
        ));
    }

    /**
     * Export rows: optional visitor hash and start date.
     *
     * @return list<object>
     */
    public function findForExport(string $site, ?string $visitorHash, ?int $since): array
    {
        $wpdb = $this->wpdb;
        $where = ['site = %s'];
        $params = [$site];
        if ($visitorHash !== null) {
            $where[] = 'visitor_id_sha256 = %s';
            $params[] = $visitorHash;
        }
        if ($since !== null) {
            $where[] = 'created_at >= %s';
            $params[] = wp_date('Y-m-d H:i:s', $since);
        }
        return $wpdb->get_results($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $where holds fixed fragments with placeholders
            "SELECT * FROM %i WHERE " . implode(' AND ', $where) . ' ORDER BY created_at ASC', array_merge([$this->table], $params))) ?: [];
    }
}
