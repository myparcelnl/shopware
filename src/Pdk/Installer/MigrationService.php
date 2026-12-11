<?php

declare(strict_types=1);

namespace MyParcel\Shopware\Pdk\Installer;

use MyParcelNL\Pdk\App\Installer\Contract\MigrationServiceInterface;

/**
 * Tells the PDK installer that the plug-in registers no migration class.
 *
 * The installer finds the PDK migrations of the plug-in by their file name in
 * migrationDirectory, so there is nothing to register here. The base class of
 * the PDK carries only the deprecated all(), on which the installer falls back
 * to the legacy path and logs a deprecation; the two methods below are what it
 * looks for instead.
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
