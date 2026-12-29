<?php

namespace SimpleCMP\WpSimpleCmp\Database\Repositories;

class AllowedStylesheetHostRepository extends AbstractRepository
{
    protected function tableName(): string
    {
        return 'simplecmp_allowed_stylesheet_hosts';
    }

    /**
     * @return object[]
     */
    public function findBySource(string $source): array
    {
        $wpdb = $this->wpdb;
        return $wpdb->get_results(
            $wpdb->prepare("SELECT * FROM %i WHERE source = %s", $this->table, $source),
            OBJECT
        ) ?: [];
    }

    public function exists(string $source, string $host): bool
    {
        $wpdb = $this->wpdb;
        $count = $wpdb->get_var(
            $wpdb->prepare("SELECT COUNT(*) FROM %i WHERE source = %s AND host = %s", $this->table, $source, $host)
        );
        return (int) $count > 0;
    }

    public function insert(string $source, string $host): int
    {
        $wpdb = $this->wpdb;
        $wpdb->insert($this->table, [
            'source' => $source,
            'host' => $host,
            'created_at' => current_time('mysql'),
            'updated_at' => current_time('mysql'),
        ]);
        return $wpdb->insert_id;
    }

    public function delete(string $source, string $host): bool
    {
        $wpdb = $this->wpdb;
        return (bool) $wpdb->delete($this->table, ['source' => $source, 'host' => $host]);
    }
}
