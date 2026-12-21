<?php

declare(strict_types=1);

use Doctrine\DBAL\Connection;
use Monolog\Handler\RotatingFileHandler;
use Monolog\Logger;
use MyParcel\Shopware\MyParcelShopware;
use MyParcel\Shopware\Tests\Support\FakeEntityRepository;
use MyParcel\Shopware\Tests\Support\RecordingConnection;
use Shopware\Core\Framework\Adapter\Cache\CacheInvalidator;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Migration\MigrationCollection;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Config\Loader\Loader;
use Symfony\Component\Config\Loader\LoaderResolver;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Routing\Loader\PhpFileLoader;
use Symfony\Component\Routing\Loader\XmlFileLoader;
use Symfony\Component\Routing\RouteCollection;

/**
 * The lifecycle of the plug-in runs while Shopware has it inactive, so the
 * Monolog channel of the plug-in is not in the container there. Without a logger
 * of its own the PDK installer writes to a NullLogger, and a migration that
 * fails during an update leaves no trace for the merchant.
 */
it('gives the plug-in lifecycle a logger that writes to the myparcel log', function () {
    $container = new Container(new ParameterBag([
        'kernel.logs_dir'    => '/var/log/shopware',
        'kernel.environment' => 'prod',
    ]));

    $plugin = new MyParcelShopware(true, dirname(__DIR__, 2));
    $plugin->setContainer($container);

    $logger = (new ReflectionMethod($plugin, 'createLifecycleLogger'))->invoke($plugin);

    expect($logger)->toBeInstanceOf(Logger::class);
    expect($logger->getName())->toBe('myparcel');

    $handler = $logger->getHandlers()[0];

    expect($handler)->toBeInstanceOf(RotatingFileHandler::class);
    expect($handler->getUrl())->toStartWith('/var/log/shopware/myparcel_prod-');
    expect($handler->getUrl())->toEndWith('.log');
});

/**
 * The plug-in root, and a root whose composer.json requires PHP 99, so the
 * branch for a PHP version that is too low runs on the PHP of the test.
 */
function pluginRoot(): string
{
    return dirname(__DIR__, 2);
}

function unsupportedPhpRoot(): string
{
    return dirname(__DIR__) . '/Support/unsupported-php';
}

/**
 * Lets a plug-in configure its routes, and returns the controller directories
 * that its routes.xml imports. The attribute loader only records them, because
 * the controllers need the services of a running shop.
 *
 * @return list<string>
 */
function importedControllers(MyParcelShopware $plugin): array
{
    $attributes = new class() extends Loader {
        /** @var list<string> */
        public array $resources = [];

        public function load(mixed $resource, ?string $type = null): RouteCollection
        {
            $this->resources[] = (string) $resource;

            return new RouteCollection();
        }

        public function supports(mixed $resource, ?string $type = null): bool
        {
            return 'attribute' === $type;
        }
    };

    $locator = new FileLocator();
    $loader  = new PhpFileLoader($locator);

    $loader->setResolver(new LoaderResolver([$loader, new XmlFileLoader($locator), $attributes]));
    $plugin->configureRoutes(new RoutingConfigurator(new RouteCollection(), $loader, __FILE__, __FILE__), 'prod');

    return $attributes->resources;
}

/**
 * The services that a full uninstall uses, without the config service that the
 * PDK step needs, so the uninstall stops at that step.
 */
function uninstallContainer(PHPUnit\Framework\TestCase $test, RecordingConnection $connection): Container
{
    $container = new Container(new ParameterBag([
        'kernel.logs_dir'    => sys_get_temp_dir(),
        'kernel.environment' => 'test',
    ]));

    $container->set(Connection::class, $connection);
    $container->set('custom_field_set.repository', FakeEntityRepository::with());
    $container->set(CacheInvalidator::class, testMock($test, CacheInvalidator::class));

    return $container;
}

function uninstall(PHPUnit\Framework\TestCase $test, MyParcelShopware $plugin, RecordingConnection $connection): void
{
    $plugin->setContainer(uninstallContainer($test, $connection));

    $plugin->uninstall(new UninstallContext(
        $plugin,
        Context::createDefaultContext(),
        '6.7.17.1',
        '1.0.0',
        testMock($test, MigrationCollection::class),
        false
    ));
}

it('supports the PHP version that composer.json requires', function () {
    expect(MyParcelShopware::isPhpVersionSupported(pluginRoot()))->toBeTrue()
        ->and(MyParcelShopware::isPhpVersionSupported(unsupportedPhpRoot()))->toBeFalse();
});

it('registers no services and no parameters on a PHP version that is too low', function () {
    $container = new ContainerBuilder();
    $services  = array_keys($container->getDefinitions());
    $errorLog  = ini_set('error_log', '/dev/null');

    try {
        (new MyParcelShopware(true, unsupportedPhpRoot()))->build($container);
    } finally {
        ini_set('error_log', (string) $errorLog);
    }

    expect(array_keys($container->getDefinitions()))->toBe($services)
        ->and($container->hasParameter('myparcel.plugin_version'))->toBeFalse();
});

it('registers its routes on a supported PHP version', function () {
    expect(importedControllers(new MyParcelShopware(true, pluginRoot())))->not->toBeEmpty();
});

it('registers no routes on a PHP version that is too low', function () {
    expect(importedControllers(new MyParcelShopware(true, unsupportedPhpRoot())))->toBeEmpty();
});

it('runs the PDK step of the uninstall also on a PHP version that is too low', function () {
    $connection = new RecordingConnection();

    // Records the root that the uninstall loads the vendor from. The bootstrap
    // of PHPUnit has already loaded the real vendor, so loading it proves nothing.
    $plugin = new class(false, unsupportedPhpRoot()) extends MyParcelShopware {
        /** @var list<string> */
        public static array $loadedFrom = [];

        public static function loadVendor(string $basePath = __DIR__ . '/..'): void
        {
            self::$loadedFrom[] = $basePath;
        }
    };

    expect(fn () => uninstall($this, $plugin, $connection))
        ->toThrow(ServiceNotFoundException::class);

    expect($plugin::$loadedFrom)->toBe([unsupportedPhpRoot()])
        ->and(array_column($connection->statements, 'sql'))
        ->not->toContain('DELETE FROM system_config WHERE configuration_key LIKE :prefix');
});

/**
 * Loads a copy of the plug-in file in a new PHP process, the way Shopware does
 * on each request, next to the given composer.json and a vendor/autoload.php
 * that prints a marker. Returns what the process printed.
 */
function loadPluginFile(string $composerJson): string
{
    $root = sys_get_temp_dir() . '/myparcel-plugin-' . bin2hex(random_bytes(4));

    mkdir($root . '/src', 0777, true);
    mkdir($root . '/vendor');
    copy(pluginRoot() . '/src/MyParcelShopware.php', $root . '/src/MyParcelShopware.php');
    copy($composerJson, $root . '/composer.json');
    file_put_contents($root . '/vendor/autoload.php', "<?php echo 'vendor loaded';");

    $code = sprintf(
        'require %s; require %s;',
        var_export(pluginRoot() . '/vendor/autoload.php', true),
        var_export($root . '/src/MyParcelShopware.php', true)
    );

    exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' 2>&1', $output);

    return implode("\n", $output);
}

it('loads the vendor when Shopware loads the plug-in on a supported PHP version', function () {
    expect(loadPluginFile(pluginRoot() . '/composer.json'))->toBe('vendor loaded');
});

it('loads no vendor when Shopware loads the plug-in on a PHP version that is too low', function () {
    expect(loadPluginFile(unsupportedPhpRoot() . '/composer.json'))->toBe('');
});

