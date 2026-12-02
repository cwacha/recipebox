<?php

declare(strict_types=1);

namespace Tests;

use App\Repository\RepositoryFactory;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class RepositoryFactoryTest extends TestCase
{
    public function testUsesTheConfiguredDriver(): void
    {
        self::assertSame('json', $this->factory('json')->driver());
        self::assertSame('sqlite', $this->factory('sqlite')->driver());
    }

    public function testRejectsUnknownStorage(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->factory('mysql')->create();
    }

    public function testPutsOnlyTheBasenameIntoTheLibraryDirectory(): void
    {
        $factory = new RepositoryFactory([
            'storage' => 'json',
            'json_file' => '/somewhere/else/custom-recipes.json',
            'sqlite_file' => 'databases/custom-recipes.sqlite',
        ]);

        self::assertSame(LIBDIR . '/custom-recipes.json', $factory->file('json'));
        self::assertSame(LIBDIR . '/custom-recipes.sqlite', $factory->file('sqlite'));
    }

    public function testUsesTheGlobalLibraryDirectory(): void
    {
        self::assertSame(LIBDIR . '/recipes.json', $this->factory('json')->file('json'));
        self::assertSame(LIBDIR . '/recipes.sqlite', $this->factory('sqlite')->file('sqlite'));
    }

    public function testStorageNamesCannotReachSecurityStateFiles(): void
    {
        $factory = new RepositoryFactory([
            'storage' => 'json',
            'json_file' => 'accounts.json',
            'sqlite_file' => 'passkeys.json',
        ]);

        self::assertSame(LIBDIR . '/accounts.json', $factory->file('json'));
        self::assertSame(LIBDIR . '/passkeys.json', $factory->file('sqlite'));
        self::assertNotSame(CONFDIR . '/accounts.json', $factory->file('json'));
        self::assertNotSame(STATEDIR . '/passkeys.json', $factory->file('sqlite'));
    }

    public function testRejectsAnEmptyFileName(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new RepositoryFactory(['json_file' => '', 'sqlite_file' => 'recipes.sqlite']))->file('json');
    }

    public function testRejectsDotFileNames(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new RepositoryFactory(['json_file' => '..', 'sqlite_file' => 'recipes.sqlite']))->file('json');
    }

    public function testMovesALegacyRecipeFileIntoTheLibraryDirectory(): void
    {
        $name = 'legacy-' . bin2hex(random_bytes(4)) . '.json';
        $legacy = STATEDIR . '/' . $name;
        $target = LIBDIR . '/' . $name;

        if (!is_dir(STATEDIR)) {
            mkdir(STATEDIR, 0775, true);
        }
        file_put_contents($legacy, "{\n    \"recipes\": []\n}\n");

        try {
            $factory = new RepositoryFactory([
                'storage' => 'json',
                'json_file' => $name,
                'sqlite_file' => 'unused.sqlite',
            ]);

            self::assertTrue($factory->exists(), 'the old location counts as existing, so seeding is skipped');
            $repository = $factory->create();

            self::assertFileExists($target);
            self::assertFileDoesNotExist($legacy);
            self::assertSame([], $repository->all());
        } finally {
            @unlink($target);
            @unlink($target . '.lock');
            @unlink($legacy);
        }
    }

    public function testDoesNotOverwriteANewRecipeFileWithALegacyOne(): void
    {
        $name = 'legacy-' . bin2hex(random_bytes(4)) . '.json';
        $legacy = STATEDIR . '/' . $name;
        $target = LIBDIR . '/' . $name;

        if (!is_dir(STATEDIR)) {
            mkdir(STATEDIR, 0775, true);
        }
        if (!is_dir(LIBDIR)) {
            mkdir(LIBDIR, 0775, true);
        }
        file_put_contents($legacy, "{\n    \"recipes\": []\n}\n");
        file_put_contents($target, "{\n    \"recipes\": []\n}\n");

        try {
            $factory = new RepositoryFactory([
                'storage' => 'json',
                'json_file' => $name,
                'sqlite_file' => 'unused.sqlite',
            ]);
            $factory->create();

            self::assertFileExists($legacy, 'the old file is left alone on a conflict');
            self::assertFileExists($target);
        } finally {
            @unlink($target);
            @unlink($target . '.lock');
            @unlink($legacy);
        }
    }

    private function factory(string $storage): RepositoryFactory
    {
        return new RepositoryFactory([
            'storage' => $storage,
            'json_file' => 'recipes.json',
            'sqlite_file' => 'recipes.sqlite',
        ]);
    }
}
