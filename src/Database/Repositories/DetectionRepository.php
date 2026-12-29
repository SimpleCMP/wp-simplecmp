<?php

namespace SimpleCMP\WpSimpleCmp\Database\Repositories;

class DetectionRepository extends AbstractRepository
{
    protected function tableName(): string
    {
        return 'simplecmp_detections';
    }

    public function findById(int $id): ?object
    {
        $wpdb = $this->wpdb;
        return $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM %i WHERE id = %d", $this->table, $id),
            OBJECT
        ) ?: null;
    }

    public function upsert(array $data): void
    {
        $wpdb = $this->wpdb;
        $source = $data['source'] ?? '';
        $kind = $data['kind'] ?? '';
        $identifier = $data['identifier'] ?? '';

        $existing = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT id, occurrences FROM %i WHERE source = %s AND kind = %s AND identifier = %s",
                $this->table, $source, $kind, $identifier
            ),
            OBJECT
        );

        if ($existing) {
            $wpdb->update(
                $this->table,
                [
                    'occurrences' => $existing->occurrences + 1,
                    'last_seen' => time(),
                    'updated_at' => current_time('mysql'),
                    'received_at' => time(),
                    'payload' => $data['payload'] ?? null,
                    'first_seen_on' => $data['first_seen_on'] ?? null,
                    'page_url' => $data['page_url'] ?? null,
                ],
                ['id' => $existing->id]
            );
        } else {
            $insert = array_merge([
                'created_at' => current_time('mysql'),
                'updated_at' => current_time('mysql'),
                'occurrences' => 1,
                'first_seen' => time(),
                'last_seen' => time(),
                'received_at' => time(),
                'dismissed_at' => 0,
            ], $data);

            $wpdb->insert($this->table, $insert);
        }
    }

    /**
     * @return object[]
     */
    public function findAll(array $args = []): array
    {
        $wpdb = $this->wpdb;
        $where = ['1=1'];
        $params = [];

        if (!empty($args['source'])) {
            $where[] = 'source = %s';
            $params[] = $args['source'];
        }

        if (!empty($args['kind'])) {
            $where[] = 'kind = %s';
            $params[] = $args['kind'];
        }

        if (isset($args['dismissed'])) {
            if ($args['dismissed']) {
                $where[] = 'dismissed_at > 0';
            } else {
                $where[] = 'dismissed_at = 0';
            }
        }

        $whereClause = implode(' AND ', $where);

        $allowedOrderBy = ['last_seen', 'created_at', 'updated_at', 'identifier', 'kind', 'occurrences', 'first_seen', 'received_at', 'id'];
        $orderBy = $args['orderby'] ?? 'last_seen';
        $orderBy = in_array($orderBy, $allowedOrderBy, true) ? $orderBy : 'last_seen';
        $order = strtoupper($args['order'] ?? 'DESC') === 'ASC' ? 'ASC' : 'DESC';

        $limit = (int) ($args['limit'] ?? 50);
        $offset = (int) ($args['offset'] ?? 0);

        // $whereClause holds only the fixed fragments above, $order is ASC or
        // DESC; table and sort column go in as identifiers.
        $results = $wpdb->get_results(
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "SELECT * FROM %i WHERE $whereClause ORDER BY %i $order LIMIT %d OFFSET %d",
                array_merge([$this->table], $params, [$orderBy, $limit, $offset])
            ),
            OBJECT
        );

        return $results ?: [];
    }

    public function countAll(array $args = []): int
    {
        $wpdb = $this->wpdb;
        $where = ['1=1'];
        $params = [];

        if (!empty($args['source'])) {
            $where[] = 'source = %s';
            $params[] = $args['source'];
        }
        // Same semantics as findAll(): true = dismissed, false = pending.
        if (isset($args['dismissed'])) {
            $where[] = $args['dismissed'] ? 'dismissed_at > 0' : 'dismissed_at = 0';
        }

        $whereClause = implode(' AND ', $where);

        return (int) $wpdb->get_var($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed fragments only
            "SELECT COUNT(*) FROM %i WHERE $whereClause",
            array_merge([$this->table], $params)
        ));
    }

    public function dismiss(int $id): void
    {
        $wpdb = $this->wpdb;
        $wpdb->update($this->table, ['dismissed_at' => time()], ['id' => $id]);
    }

    public function undismiss(int $id): void
    {
        $wpdb = $this->wpdb;
        $wpdb->update($this->table, ['dismissed_at' => 0], ['id' => $id]);
    }

    public function purge(int $id): void
    {
        $wpdb = $this->wpdb;
        $wpdb->delete($this->table, ['id' => $id]);
    }

    public function bulkDismiss(array $ids): void
    {
        $wpdb = $this->wpdb;
        if (empty($ids)) return;
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        $wpdb->query(
            $wpdb->prepare(
                "UPDATE %i SET dismissed_at = %d WHERE id IN ($placeholders)", array_merge([$this->table], array_merge([time()], $ids)))
        );
    }

    public function bulkPurge(array $ids): void
    {
        $wpdb = $this->wpdb;
        if (empty($ids)) return;
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM %i WHERE id IN ($placeholders)", array_merge([$this->table], $ids))
        );
    }

    public function dismissAll(): void
    {
        $wpdb = $this->wpdb;
        $wpdb->query(
            $wpdb->prepare(
                "UPDATE %i SET dismissed_at = %d WHERE dismissed_at = 0",
                $this->table, time()
            )
        );
    }

    public function findByTriple(string $source, string $kind, string $identifier): ?object
    {
        $wpdb = $this->wpdb;
        return $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM %i WHERE source = %s AND kind = %s AND identifier = %s",
                $this->table, $source, $kind, $identifier
            ),
            OBJECT
        ) ?: null;
    }
}
