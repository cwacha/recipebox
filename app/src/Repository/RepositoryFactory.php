<?php

declare(strict_types=1);

namespace App\Repository;

use App\Install\StateMigration;
use InvalidArgumentException;

/** Creates the configured recipe repository (see defaults/config.php and config/config.php). */
final class RepositoryFactory
{
    public const DRIVERS = ['json', 'sqlite'];

    /** @param array<string, mixed> $config */
    public function __construct(private readonly array $config)
    {
    }

    public function driver(): string
    {
        return (string) ($this->config['storage'] ?? 'json');
    }

    public function create(?string $driver = null): RecipeRepositoryInterface
    {
        $driver ??= $this->driver();
        $file = $this->file($driver);

        // Upgrades from the old layout kept recipes next to the security state files in var/state.
        StateMigration::move(
            $this->legacyFile($driver),
            $file,
            $driver === 'sqlite' ? ['-wal', '-shm'] : [],
        );

        return match ($driver) {
            'json' => new JsonFileRecipeRepository($file),
            'sqlite' => new SqliteRecipeRepository($file),
        };
    }

    /** Whether the storage has been created before (before the first start nothing exists yet). */
    public function exists(?string $driver = null): bool
    {
        $driver ??= $this->driver();

        return is_file($this->file($driver)) || is_file($this->legacyFile($driver));
    }

    public function file(string $driver): string
    {
        $this->assertDriver($driver);

        // The configured values are only file names; the dedicated library directory is always
        // added here. Keeping recipes out of var/state means a file name can never collide with
        // accounts.json, roles.json, access.json, passkeys.json or auth_tokens.json.
        return LIBDIR . '/' . $this->name($driver);
    }

    private function assertDriver(string $driver): void
    {
        if (!in_array($driver, self::DRIVERS, true)) {
            throw new InvalidArgumentException(sprintf(
                'Unknown storage "%s". Use one of: %s.',
                $driver,
                implode(', ', self::DRIVERS),
            ));
        }
    }

    private function name(string $driver): string
    {
        // basename() keeps older configurations that still contain a full path working.
        $name = basename((string) $this->config[$driver . '_file']);

        if ($name === '' || $name === '.' || $name === '..') {
            throw new InvalidArgumentException(sprintf(
                'The "%s_file" setting must contain a file name.',
                $driver,
            ));
        }

        return $name;
    }

    private function legacyFile(string $driver): string
    {
        return STATEDIR . '/' . $this->name($driver);
    }
}
