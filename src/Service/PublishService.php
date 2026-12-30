<?php

namespace SimpleCMP\WpSimpleCmp\Service;

use SimpleCMP\WpSimpleCmp\Database\Repositories\ConfigSnapshotRepository;
use SimpleCMP\WpSimpleCmp\Database\Repositories\PublishEventRepository;
use SimpleCMP\WpSimpleCmp\Frontend\LiveConfig;

/**
 * Draft → live. Publishing stores the complete draft state as a config
 * snapshot (deduplicated by content), records who published it in the
 * append-only publish log and points the frontend at it.
 */
final class PublishService
{
    /** sha256 of the live configuration; the frontend renders from its snapshot. */
    public const LIVE_OPTION = 'simplecmp_live_version';

    public static function liveHash(): string
    {
        return (string) get_option(self::LIVE_OPTION, '');
    }

    /**
     * @return string the version hash that is live now
     */
    public static function publish(string $trigger, int $userId, string $note = ''): string
    {
        global $wpdb;
        $state = ConfigState::fromDraft();
        $json = ConfigState::encode($state);
        $hash = hash('sha256', $json);

        (new ConfigSnapshotRepository($wpdb))->insert(ConfigState::SITE, $hash, $json, $trigger, $userId);
        (new PublishEventRepository($wpdb))->insert(ConfigState::SITE, $hash, $trigger, $userId, $note);
        update_option(self::LIVE_OPTION, $hash, true);
        LiveConfig::reset();

        /**
         * Fires after a SimpleCMP configuration went live — page caches
         * holding the old banner configuration should be purged here.
         *
         * @param string $hash version hash of the published configuration
         */
        do_action('simplecmp_published', $hash);

        return $hash;
    }

    /**
     * Makes an earlier published version the draft again; it goes live
     * with the next publish.
     */
    public static function restoreToDraft(string $hash): void
    {
        $state = self::loadState($hash);
        if ($state === null) {
            throw new \InvalidArgumentException('Unknown or incomplete configuration version.');
        }
        ConfigState::applyToDraft($state);
    }

    /** Throws away unpublished changes: the draft becomes the live version again. */
    public static function discardDraft(): void
    {
        $live = self::liveHash();
        if ($live !== '') {
            self::restoreToDraft($live);
        }
    }

    public static function hasUnpublishedChanges(): bool
    {
        return ConfigState::hash(ConfigState::fromDraft()) !== self::liveHash();
    }

    public static function loadState(string $hash): ?array
    {
        global $wpdb;
        $row = (new ConfigSnapshotRepository($wpdb))->find(ConfigState::SITE, $hash);
        if (!$row) {
            return null;
        }
        $state = json_decode((string) $row->canonical_json, true);
        return ConfigState::isComplete($state) ? $state : null;
    }
}
