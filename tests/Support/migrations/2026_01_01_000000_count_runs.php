<?php

declare(strict_types=1);

use MyParcel\Shopware\Tests\Support\MigrationCounter;
use MyParcelNL\Pdk\App\Installer\Migration\AbstractTimestampedMigration;

/*
 * A PDK migration for the installer tests, in the file name the installer looks
 * for. It counts its runs, so a test can see how often the installer ran it.
 */

return new class() extends AbstractTimestampedMigration {
    public function up(): void
    {
        MigrationCounter::increment();
    }
};
