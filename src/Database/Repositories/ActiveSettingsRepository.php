<?php

namespace SimpleCMP\WpSimpleCmp\Database\Repositories;

class ActiveSettingsRepository extends AbstractRepository
{
    protected function tableName(): string
    {
        return 'simplecmp_active_settings';
    }

    public function findBySite(string $site): ?object
    {
        $wpdb = $this->wpdb;
        return $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM %i WHERE site = %s", $this->table, $site),
            OBJECT
        ) ?: null;
    }

    public function getActiveJson(string $site): ?string
    {
        $row = $this->findBySite($site);
        return $row ? $row->active_json : null;
    }

    public function upsert(string $site, string $activeJson, int $userId): void
    {
        $wpdb = $this->wpdb;
        $existing = $this->findBySite($site);
        if ($existing) {
            $wpdb->update($this->table, [
                'active_json' => $activeJson,
                'last_modified_be_user' => $userId,
                'updated_at' => current_time('mysql'),
            ], ['site' => $site]);
        } else {
            $wpdb->insert($this->table, [
                'site' => $site,
                'active_json' => $activeJson,
                'last_modified_be_user' => $userId,
                'created_at' => current_time('mysql'),
            ]);
        }
    }

    /**
     * @return string[]
     */
    public function getAllSites(): array
    {
        $wpdb = $this->wpdb;
        $results = $wpdb->get_col($wpdb->prepare("SELECT DISTINCT site FROM %i", $this->table));
        return $results ?: [];
    }
}
