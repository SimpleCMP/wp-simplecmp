<?php

namespace SimpleCMP\WpSimpleCmp\Database\Repositories;

class AuditRetentionLogRepository extends AbstractRepository
{
    protected function tableName(): string
    {
        return 'simplecmp_audit_retention_logs';
    }

    public function log(array $data): int
    {
        $wpdb = $this->wpdb;
        $data['created_at'] = current_time('mysql');
        $wpdb->insert($this->table, $data);
        return $wpdb->insert_id;
    }

    /**
     * @return object[]
     */
    public function findAll(int $limit = 100): array
    {
        $wpdb = $this->wpdb;
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM %i ORDER BY created_at DESC LIMIT " . (int) $limit, $this->table),
            OBJECT
        ) ?: [];
    }
}
