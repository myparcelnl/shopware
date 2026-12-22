<?php

declare(strict_types=1);

namespace MyParcel\Shopware;

use Composer\Semver\Semver;
use Doctrine\DBAL\Connection;
use Monolog\Handler\RotatingFileHandler;
use Monolog\Level;
use Monolog\Logger;
use MyParcelNL\Pdk\Base\Pdk as BasePdk;
use MyParcelNL\Pdk\Facade\Installer;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcel\Shopware\Pdk\PdkBootstrapper;
use MyParcel\Shopware\Pdk\Product\ProductCustomFieldSet;
use MyParcel\Shopware\Pdk\Storage\SystemConfigStorage;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Shopware\Core\Framework\Adapter\Cache\CacheInvalidator;
use Shopware\Core\Framework\Plugin;
use Shopware\Core\Framework\Plugin\Context\InstallContext;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;
use Shopware\Core\Framework\Plugin\Context\UpdateContext;
use Shopware\Core\System\SystemConfig\CachedSystemConfigLoader;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

class MyParcelShopware extends Plugin
{
    /**
     * Kept the same as max_files of the myparcel handler in
     * Resources/config/packages/monolog.yaml.
     */
    private const LOG_MAX_FILES = 14;

    /**
     * Checks the PHP version against the php entry in require of composer.json.
     * Shopware loads this class on each request, also right after an upload and
     * before its own check, so on a lower version a request loads no vendor and
     * registers no services or routes.
     *
     * @throws RuntimeException when composer.json cannot be read or has no php entry in require
     */
    public static function isPhpVersionSupported(string $basePath): bool
    {
        // PHP_VERSION can have a suffix, such as 8.3.6-0ubuntu0.24.04.5, that
        // Semver cannot parse.
        $phpVersion = sprintf('%d.%d.%d', PHP_MAJOR_VERSION, PHP_MINOR_VERSION, PHP_RELEASE_VERSION);

        return Semver::satisfies($phpVersion, self::readRequiredPhpVersion($basePath));
    }

    /**
     * Loads the plugin's own (php-scoper prefixed) vendor directory with the PDK.
     * Shopware only registers the plugin's PSR-4 prefix.
     */
    public static function loadVendor(string $basePath = __DIR__ . '/..'): void
    {
        $autoloader = $basePath . '/vendor/autoload.php';

        if (is_file($autoloader)) {
            require_once $autoloader;
        }
    }

    public function build(ContainerBuilder $container): void
    {
        if (!self::isPhpVersionSupported($this->getBasePath())) {
            error_log(sprintf(
                'MyParcel: the plugin needs PHP %s and does nothing on PHP %s. Update PHP, then update the plugin.',
                self::readRequiredPhpVersion($this->getBasePath()),
                PHP_VERSION
            ));

            return;
        }

        parent::build($container);

        // Registers Resources/config/packages/*.yaml, which declares the
        // "myparcel" Monolog channel. Bundle::build() does not do this by
        // itself; Shopware's own bundles call it explicitly too.
        $this->buildDefaultConfig($container);

        $container->setParameter('myparcel.plugin_version', $this->readVersion());
    }

    public function configureRoutes(RoutingConfigurator $routes, string $environment): void
    {
        if (!self::isPhpVersionSupported($this->getBasePath())) {
            return;
        }

        parent::configureRoutes($routes, $environment);
    }

    /**
     * Runs the PDK installer, which stores the default settings of the PDK and
     * the version it installed, and creates the custom field set for the product
     * settings. The tables come from the migrations in src/Migration.
     */
    public function install(InstallContext $installContext): void
    {
        parent::install($installContext);

        $this->bootPdkForLifecycle($installContext->getCurrentPluginVersion());

        Installer::install();

        $this->createProductCustomFieldSet()->sync($installContext->getContext());
    }

    /**
     * Without keepUserData, removes all plugin data: the PDK settings in
     * system_config, the custom field set "myparcel_product", the myparcel_* custom
     * field values of the products, and the tables myparcel_order_data and
     * myparcel_order_shipment. With keepUserData, it keeps all of this.
     */
    public function uninstall(UninstallContext $uninstallContext): void
    {
        parent::uninstall($uninstallContext);

        if ($uninstallContext->keepUserData()) {
            return;
        }

        $connection = $this->container->get(Connection::class);

        $this->createProductCustomFieldSet()->remove($uninstallContext->getContext());

        $connection->executeStatement('DROP TABLE IF EXISTS `myparcel_order_shipment`, `myparcel_order_data`');

        // Reverses the PDK migrations this shop ran. They read and write the
        // settings, so this goes after the steps that do not need them and
        // before the delete below. A migration that throws then leaves the two
        // steps above done and the settings in place, for a second uninstall.
        // Unlike an install or an update, Shopware runs an uninstall on any PHP
        // version. On a version that the plugin does not support, no request has
        // loaded the vendor yet.
        static::loadVendor($this->getBasePath());

        $this->bootPdkForLifecycle($uninstallContext->getCurrentPluginVersion());

        Installer::uninstall();

        // The settings go last: when a step above fails, the API key and the
        // settings stay, and a second uninstall cleans up.
        //
        // system_config keeps only what config.xml declares under
        // MyParcelShopware.config.*; the PDK's own keys, the API key among them,
        // are ours to remove. The raw DELETE bypasses SystemConfigService, so its
        // cache tag is not invalidated by it and we do that ourselves.
        $connection->executeStatement(
            'DELETE FROM system_config WHERE configuration_key LIKE :prefix',
            ['prefix' => SystemConfigStorage::KEY_PREFIX . '%']
        );

        $this->container->get(CacheInvalidator::class)->invalidate([CachedSystemConfigLoader::CACHE_TAG], true);
    }

    /**
     * Clears the compiled PDK container, so the new plugin version does not
     * use the definitions of the old one. Then runs the PDK migrations of the new
     * version, and syncs the custom field set with the plugin definition: it adds
     * a field for each new PDK setting and resets the labels and the config of the
     * existing fields, also when a merchant edited them.
     */
    public function update(UpdateContext $updateContext): void
    {
        parent::update($updateContext);

        // The PDK compiles its container in production and never invalidates it, so
        // after an update the definitions still describe the version being replaced.
        //
        // Booting in development mode on purpose: clearCache() is mode-independent,
        // but a production boot would compile a container from the old
        // definitions right before clearCache() deletes it. Development mode
        // skips compilation, so this reaches the facade without building what we
        // are about to delete.
        //
        // Not routed through PdkInitializer: Shopware updates inactive plugins too,
        // and then our services are not in its container.
        $this->bootPdkForLifecycle($updateContext->getUpdatePluginVersion());

        Pdk::clearCache();

        // The installer runs the PDK migrations that this shop has not had yet.
        // It keeps the settings of the merchant as long as install() stored the
        // version. A shop without a stored version counts as a fresh install, so
        // the default settings go over the ones it has, the API key included.
        Installer::install();

        $this->createProductCustomFieldSet()->sync($updateContext->getContext());
    }

    /**
     * composer.json is the single source of truth for the version: Shopware reads
     * it from there too when refreshing the plugin list.
     */
    private function readVersion(): string
    {
        $version = self::readComposerJson($this->getBasePath())['version'] ?? null;

        if (!is_string($version)) {
            throw new RuntimeException('Cannot read the plugin version from composer.json');
        }

        return $version;
    }

    private static function readRequiredPhpVersion(string $basePath): string
    {
        $constraint = self::readComposerJson($basePath)['require']['php'] ?? null;

        if (!is_string($constraint)) {
            throw new RuntimeException('Cannot read the required PHP version from composer.json');
        }

        return $constraint;
    }

    /**
     * @return array<string, mixed>
     */
    private static function readComposerJson(string $basePath): array
    {
        $file     = rtrim($basePath, '/') . '/composer.json';
        $contents = is_file($file) ? file_get_contents($file) : false;
        $decoded  = false === $contents ? null : json_decode($contents, true);

        if (!is_array($decoded)) {
            throw new RuntimeException(sprintf('Cannot read %s', $file));
        }

        return $decoded;
    }

    /**
     * Boots the PDK without the Shopware services: the plugin's own services are
     * not in the container while it is installed, updated or uninstalled. The PDK
     * installer reads and writes settings and logs what it does, so it gets the
     * storage and the logger on their own, built from what is in the container.
     */
    private function bootPdkForLifecycle(string $version): void
    {
        PdkBootstrapper::setLogger($this->createLifecycleLogger());

        PdkBootstrapper::setConfigStorage(
            new SystemConfigStorage($this->container->get(SystemConfigService::class))
        );

        PdkBootstrapper::boot($version, dirname(__DIR__), '', BasePdk::MODE_DEVELOPMENT);
    }

    /**
     * The logger of the plug-in lifecycle, which writes to the file the rest of
     * the plug-in writes to.
     *
     * build() declares the Monolog channel "myparcel", and Shopware runs it only
     * while the plug-in is active. An install and an uninstall run while it is
     * not, so the channel is not in the container there. This builds the handler
     * that Resources/config/packages/monolog.yaml declares; keep the two in step.
     */
    private function createLifecycleLogger(): LoggerInterface
    {
        $path = sprintf(
            '%s/myparcel_%s.log',
            (string) $this->container->getParameter('kernel.logs_dir'),
            (string) $this->container->getParameter('kernel.environment')
        );

        return new Logger('myparcel', [new RotatingFileHandler($path, self::LOG_MAX_FILES, Level::Info)]);
    }

    private function createProductCustomFieldSet(): ProductCustomFieldSet
    {
        return new ProductCustomFieldSet(
            $this->container->get('custom_field_set.repository'),
            $this->container->get(Connection::class)
        );
    }
}

if (MyParcelShopware::isPhpVersionSupported(dirname(__DIR__))) {
    MyParcelShopware::loadVendor();
}
