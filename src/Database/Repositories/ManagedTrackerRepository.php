<?php

namespace SimpleCMP\WpSimpleCmp\Database\Repositories;

class ManagedTrackerRepository extends AbstractRepository
{
    protected function tableName(): string
    {
        return 'simplecmp_managed_trackers';
    }

    /**
     * @return object[]
     */
    public function findBySite(string $site): array
    {
        $wpdb = $this->wpdb;
        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM %i WHERE site = %s AND deleted = 0",
                $this->table, $site
            ),
            OBJECT
        ) ?: [];
    }

    public function insert(array $data): int
    {
        $wpdb = $this->wpdb;
        $data['created_at'] = current_time('mysql');
        $data['updated_at'] = current_time('mysql');
        $wpdb->insert($this->table, $data);
        return $wpdb->insert_id;
    }

    public function update(int $id, array $data): bool
    {
        $wpdb = $this->wpdb;
        $data['updated_at'] = current_time('mysql');
        return (bool) $wpdb->update($this->table, $data, ['id' => $id]);
    }

    public function softDelete(int $id): bool
    {
        $wpdb = $this->wpdb;
        return (bool) $wpdb->update($this->table, ['deleted' => 1], ['id' => $id]);
    }
}
