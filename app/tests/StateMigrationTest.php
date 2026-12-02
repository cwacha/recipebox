<?php

declare(strict_types=1);

namespace Tests;

use App\Install\StateMigration;
use PHPUnit\Framework\TestCase;

final class StateMigrationTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/recipes-migration-test-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/old', 0775, true);
        mkdir($this->dir . '/new', 0775, true);
    }

    protected function tearDown(): void
    {
        $this->remove($this->dir);
    }

    public function testMovesTheFileAndItsSidecars(): void
    {
        file_put_contents($this->dir . '/old/recipes.sqlite', 'database');
        file_put_contents($this->dir . '/old/recipes.sqlite-wal', 'wal');
        file_put_contents($this->dir . '/old/recipes.sqlite-shm', 'shm');
        file_put_contents($this->dir . '/old/recipes.sqlite.lock', 'lock');

        StateMigration::move(
            $this->dir . '/old/recipes.sqlite',
            $this->dir . '/new/recipes.sqlite',
            ['-wal', '-shm'],
        );

        self::assertSame('database', file_get_contents($this->dir . '/new/recipes.sqlite'));
        self::assertSame('wal', file_get_contents($this->dir . '/new/recipes.sqlite-wal'));
        self::assertSame('shm', file_get_contents($this->dir . '/new/recipes.sqlite-shm'));
        self::assertFileDoesNotExist($this->dir . '/old/recipes.sqlite');
        self::assertFileDoesNotExist($this->dir . '/old/recipes.sqlite-wal');
        self::assertFileDoesNotExist($this->dir . '/old/recipes.sqlite-shm');
        self::assertFileDoesNotExist($this->dir . '/old/recipes.sqlite.lock');
    }

    public function testNeverOverwritesAnExistingTarget(): void
    {
        file_put_contents($this->dir . '/old/recipes.json', 'old');
        file_put_contents($this->dir . '/new/recipes.json', 'new');

        StateMigration::move($this->dir . '/old/recipes.json', $this->dir . '/new/recipes.json');

        self::assertSame('old', file_get_contents($this->dir . '/old/recipes.json'));
        self::assertSame('new', file_get_contents($this->dir . '/new/recipes.json'));
    }

    public function testDoesNothingWhenThereIsNoOldFile(): void
    {
        StateMigration::move($this->dir . '/old/recipes.json', $this->dir . '/new/recipes.json');

        self::assertFileDoesNotExist($this->dir . '/new/recipes.json');
    }

    public function testCreatesTheTargetDirectory(): void
    {
        file_put_contents($this->dir . '/old/recipes.json', 'data');

        StateMigration::move($this->dir . '/old/recipes.json', $this->dir . '/new/nested/recipes.json');

        self::assertSame('data', file_get_contents($this->dir . '/new/nested/recipes.json'));
    }

    private function remove(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            unlink($path);
        } elseif (is_dir($path)) {
            foreach (scandir($path) ?: [] as $item) {
                if ($item !== '.' && $item !== '..') {
                    $this->remove($path . '/' . $item);
                }
            }
            rmdir($path);
        }
    }
}
