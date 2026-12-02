<?php

declare(strict_types=1);

namespace App\Install;

use App\Exception\StorageFailed;

/**
 * Moves files from the old layout (everything in var/state) to their new locations once.
 *
 * Recipes now live in var/lib and the local account/role/access changes in config/. An existing
 * target file always wins, so an upgrade can never overwrite data that was already written in the
 * new location. The old file is then left untouched.
 */
final class StateMigration
{
    /**
     * @param list<string> $suffixes extra files that belong to $from, e.g. SQLite -wal and -shm
     */
    public static function move(string $from, string $to, array $suffixes = []): void
    {
        if ($from === $to || !is_file($from)) {
            return;
        }

        $dir = dirname($to);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new StorageFailed('Cannot create directory ' . $dir);
        }

        if (is_file($to)) {
            return;
        }

        // Sidecars first: a database must never be opened at its new path without its WAL file.
        foreach ($suffixes as $suffix) {
            if (is_file($to)) {
                return;
            }
            self::rename($from . $suffix, $to . $suffix);
        }

        self::rename($from, $to);

        if (!is_file($from)) {
            @unlink($from . '.lock');
        }
    }

    private static function rename(string $from, string $to): void
    {
        if (!is_file($from) || is_file($to)) {
            return;
        }

        if (@rename($from, $to)) {
            return;
        }

        // Another request may have moved the file between our check and the rename.
        if (is_file($to)) {
            return;
        }

        if (!@copy($from, $to)) {
            if (is_file($to)) {
                return;
            }

            throw new StorageFailed('Cannot move ' . basename($from) . ' to ' . $to);
        }

        @unlink($from);
    }
}
