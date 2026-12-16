<?php

declare(strict_types=1);

namespace MyParcel\Shopware\Pdk\Installer;

use MyParcelNL\Pdk\App\Installer\Contract\MigrationServiceInterface;

/**
 * Tells the PDK installer that the plug-in registers no migration class.
 *
 * The installer finds the PDK migrations of the plug-in by their file name in
 * migrationDirectory, so there is nothing to register here. This class replaces
 * the one the PDK binds by default, which carries only the deprecated all(): on
 * that one the installer falls back to the legacy path and logs a deprecation.
 * It looks for getInstallationMigrations() and getUpgradeMigrations() instead.
 */
final class MigrationService implements MigrationServiceInterface
{
    /**
     * @return string[]
     */
    public function all(): array
    {
        return [];
    }

    /**
     * @return string[]
     */
    public function getInstallationMigrations(): array
    {
        return [];
    }

    /**
     * @return string[]
     */
    public function getUpgradeMigrations(): array
    {
        return [];
    }
}
