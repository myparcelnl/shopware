<?php

declare(strict_types=1);

use MyParcel\Shopware\Pdk\Installer\MigrationService;
use MyParcel\Shopware\Pdk\PdkBootstrapper;
use MyParcel\Shopware\Pdk\Storage\ConfigStorageInterface;
use MyParcel\Shopware\Tests\Support\InMemoryConfigStorage;
use MyParcel\Shopware\Tests\Support\MigrationCounter;
use MyParcel\Shopware\Tests\Support\TestPdk;
use MyParcelNL\Pdk\App\Installer\Contract\MigrationServiceInterface;
use MyParcelNL\Pdk\Facade\Installer;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Facade\Settings;
use MyParcelNL\Pdk\Settings\Contract\PdkSettingsRepositoryInterface;
use MyParcelNL\Pdk\Settings\Model\OrderSettings;

/*
 * The plug-in lifecycle runs the PDK installer, so these tests boot the PDK with
 * the plug-in's own settings and migration bindings over an in-memory store, and
 * read back what the installer persisted.
 */

/**
 * The definitions of PdkBootstrapper that the PDK installer resolves. The rest
 * stays as the PDK mock environment binds it.
 *
 * @return array<string, mixed>
 */
function installerDefinitions(): array
{
    return pdkBootstrapperDefinitions([
        ConfigStorageInterface::class,
        MigrationServiceInterface::class,
        PdkSettingsRepositoryInterface::class,
        'migrationDirectory',
        'settingKeyPrefix',
    ]);
}

beforeEach(function () {
    $this->config = new InMemoryConfigStorage();

    PdkBootstrapper::setConfigStorage($this->config);
    TestPdk::boot(installerDefinitions());
});

/**
 * Re-boots with the migration fixture in place of src/Pdk/Migration, so the
 * installer discovers a migration to run.
 */
function bootWithFixtureMigration(): void
{
    TestPdk::boot(array_replace(installerDefinitions(), [
        'migrationDirectory' => \_MyParcel\DI\value(dirname(__DIR__, 3) . '/Support/migrations'),
    ]));
}

it('binds the migration service of the plug-in', function () {
    expect(Pdk::get(MigrationServiceInterface::class))->toBeInstanceOf(MigrationService::class);
});

it('stores the installed version and the applied migrations on a fresh install', function () {
    Installer::install();

    expect($this->config->get(Pdk::get('settingKeyInstalledVersion')))->toBe(Pdk::getAppInfo()->version)
        ->and($this->config->get(Pdk::get('settingKeyAppliedMigrations')))->toBeArray();
});

it('stores the default settings of the pdk on a fresh install', function () {
    expect($this->config->get(OrderSettings::ID))->toBeNull();

    Installer::install();

    expect($this->config->get(OrderSettings::ID))->toBeArray();
});

it('keeps a setting the merchant changed when the plug-in is updated', function () {
    Installer::install();

    $repository = Pdk::get(PdkSettingsRepositoryInterface::class);

    $repository->storeSettings(new OrderSettings([OrderSettings::BARCODE_IN_NOTE => true]));
    // The shop runs an older version, so the next install() is the update path.
    $repository->store(Pdk::get('settingKeyInstalledVersion'), '0.0.0-previous');

    Installer::install();

    expect(Settings::get(OrderSettings::BARCODE_IN_NOTE, OrderSettings::ID))->toBeTrue()
        ->and($this->config->get(Pdk::get('settingKeyInstalledVersion')))->toBe(Pdk::getAppInfo()->version);
});

it('clears the installed version on uninstall', function () {
    Installer::install();
    Installer::uninstall();

    expect($this->config->get(Pdk::get('settingKeyInstalledVersion')))->toBeNull();
});

it('runs a pdk migration once, however often the plug-in is updated', function () {
    bootWithFixtureMigration();

    $repository = Pdk::get(PdkSettingsRepositoryInterface::class);
    $installed  = Pdk::get('settingKeyInstalledVersion');

    // A shop that installed before this migration existed.
    $repository->store($installed, '0.0.0-previous');
    Installer::install();

    expect(MigrationCounter::count())->toBe(1);

    $repository->store($installed, '0.0.0-previous');
    Installer::install();

    expect(MigrationCounter::count())->toBe(1);
});

it('logs no deprecation about the migration service, on install and on update', function () {
    $repository = Pdk::get(PdkSettingsRepositoryInterface::class);

    Installer::install();

    // A shop with a stored version takes the update path, which is where the
    // installer asks the migration service for its upgrade migrations.
    $repository->store(Pdk::get('settingKeyInstalledVersion'), '0.0.0-previous');
    Installer::install();

    $deprecations = array_filter(
        array_column(TestPdk::logs('notice'), 'message'),
        static fn (string $message): bool => str_contains($message, 'MigrationServiceInterface')
    );

    expect($deprecations)->toBe([]);
});
