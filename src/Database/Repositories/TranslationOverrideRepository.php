<?php

namespace SimpleCMP\WpSimpleCmp\Database\Repositories;

class TranslationOverrideRepository extends AbstractRepository
{
    protected function tableName(): string
    {
        return 'simplecmp_translation_overrides';
    }

    public function findBySite(string $site): ?object
    {
        $wpdb = $this->wpdb;
        return $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM %i WHERE site = %s", $this->table, $site),
            OBJECT
        ) ?: null;
    }

    public function upsert(string $site, string $overrides): void
    {
        $wpdb = $this->wpdb;
        $existing = $this->findBySite($site);
        if ($existing) {
            $wpdb->update($this->table, ['overrides' => $overrides, 'updated_at' => current_time('mysql')], ['site' => $site]);
        } else {
            $wpdb->insert($this->table, ['site' => $site, 'overrides' => $overrides, 'created_at' => current_time('mysql')]);
        }
    }

    public function getOverrides(string $site): ?string
    {
        $row = $this->findBySite($site);
        return $row ? $row->overrides : null;
    }
}
