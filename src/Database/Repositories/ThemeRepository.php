<?php

namespace SimpleCMP\WpSimpleCmp\Database\Repositories;

class ThemeRepository extends AbstractRepository
{
    protected function tableName(): string
    {
        return 'simplecmp_themes';
    }

    public function findBySite(string $site): ?object
    {
        $wpdb = $this->wpdb;
        return $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM %i WHERE site = %s", $this->table, $site),
            OBJECT
        ) ?: null;
    }

    public function upsert(string $site, string $tokens): void
    {
        $wpdb = $this->wpdb;
        $existing = $this->findBySite($site);
        if ($existing) {
            $wpdb->update($this->table, ['tokens' => $tokens, 'updated_at' => current_time('mysql')], ['site' => $site]);
        } else {
            $wpdb->insert($this->table, ['site' => $site, 'tokens' => $tokens, 'created_at' => current_time('mysql')]);
        }
    }

    public function getTokens(string $site): ?string
    {
        $row = $this->findBySite($site);
        return $row ? $row->tokens : null;
    }

    public function deleteBySite(string $site): void
    {
        $wpdb = $this->wpdb;
        $wpdb->delete($this->table, ['site' => $site]);
    }
}
