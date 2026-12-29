<?php

namespace SimpleCMP\WpSimpleCmp\Database\Repositories;

class ServiceRepository extends AbstractRepository
{
    protected function tableName(): string
    {
        return 'simplecmp_services';
    }

    public function findById(int $id): ?object
    {
        $wpdb = $this->wpdb;
        $row = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM %i WHERE id = %d", $this->table, $id),
            OBJECT
        );
        return $row ?: null;
    }

    public function findByServiceId(string $serviceId): ?object
    {
        $wpdb = $this->wpdb;
        $row = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM %i WHERE service_id = %s", $this->table, $serviceId),
            OBJECT
        );
        return $row ?: null;
    }

    /**
     * @return object[]
     */
    public function findAll(): array
    {
        $wpdb = $this->wpdb;
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM %i WHERE status = 'published' ORDER BY name ASC", $this->table),
            OBJECT
        ) ?: [];
    }

    /**
     * @return object[]
     */
    public function findByOrigin(string $origin): array
    {
        $wpdb = $this->wpdb;
        $results = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM %i WHERE status = 'published' AND origins LIKE %s",
                $this->table, '%' . $wpdb->esc_like($origin) . '%'
            ),
            OBJECT
        );
        return $results ?: [];
    }

    public function insert(array $data, string $status = 'published'): int
    {
        $wpdb = $this->wpdb;
        $data['status'] = $status;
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

    public function updateByServiceId(string $serviceId, array $data): bool
    {
        $wpdb = $this->wpdb;
        $data['updated_at'] = current_time('mysql');
        return (bool) $wpdb->update($this->table, $data, ['service_id' => $serviceId]);
    }

    public function delete(int $id): bool
    {
        $wpdb = $this->wpdb;
        return (bool) $wpdb->delete($this->table, ['id' => $id]);
    }

    public function countAll(): int
    {
        $wpdb = $this->wpdb;
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i WHERE status = 'published'"
        , $this->table));
    }
}
