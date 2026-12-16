<?php

declare(strict_types=1);

namespace MyParcel\Shopware\Tests\Support;

use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Settings\Contract\PdkSettingsRepositoryInterface;

/**
 * Counts the runs of the migration in tests/Support/migrations, in the settings
 * of the booted PDK, so a test can see how often the installer ran it.
 */
final class MigrationCounter
{
    public const KEY = 'test_migration_runs';

    public static function count(): int
    {
        return (int) self::repository()->get(self::KEY);
    }

    public static function increment(): void
    {
        self::repository()->store(self::KEY, self::count() + 1);
    }

    private static function repository(): PdkSettingsRepositoryInterface
    {
        return Pdk::get(PdkSettingsRepositoryInterface::class);
    }
}
