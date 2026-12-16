<?php

declare(strict_types=1);

/*
 * src/ is not scoped and names the bundled dependencies by their _MyParcel
 * prefixed names, while the tests run against the unscoped development vendor.
 * Resolve a prefixed name to the unscoped class the first time it is used.
 *
 * Parents and interfaces are aliased eagerly: PHP does not autoload for a type
 * check or a catch block, so `catch (_MyParcel\...\GuzzleException)` would never
 * match an exception whose interface alias had not been loaded yet.
 *
 * A built-in PHP class or interface (e.g. RuntimeException, Throwable) is
 * skipped: it is never renamed by php-scoper in the first place, so it has no
 * _MyParcel-prefixed counterpart to resolve to, and class_alias() refuses to
 * alias an internal class at all (`must be a user-defined class name`).
 */
spl_autoload_register(static function (string $class): void {
    $prefix = '_MyParcel\\';

    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $original = substr($class, strlen($prefix));

    if (!class_exists($original) && !interface_exists($original) && !trait_exists($original)) {
        return;
    }

    foreach ([$original, ...array_values(class_parents($original)), ...array_values(class_implements($original))] as $name) {
        if ((class_exists($name, false) || interface_exists($name, false)) && (new ReflectionClass($name))->isInternal()) {
            continue;
        }

        $alias = $prefix . $name;

        if (!class_exists($alias, false) && !interface_exists($alias, false)) {
            class_alias($name, $alias);
        }
    }
});

require_once __DIR__ . '/Support/scoped-di-functions.php';

/*
 * PDK models resolve services through the Pdk facade, so a test that builds one
 * needs a booted PDK. The PDK ships its own mock environment in its tests/
 * directory (MockPdkFactory, TestBootstrapper, model factories). Composer does not
 * autoload a dependency's autoload-dev, so map those namespaces here. Only the
 * test run sees this: the shop's scoped vendor never loads tests/Pest.php.
 */
$pdkTestsDir = dirname(__DIR__) . '/vendor/myparcelnl/pdk/tests';

require_once $pdkTestsDir . '/functions.php';

spl_autoload_register(static function (string $class) use ($pdkTestsDir): void {
    $candidates = [];

    if (str_starts_with($class, 'MyParcelNL\\Pdk\\Tests\\')) {
        $candidates[] = $pdkTestsDir . '/' . str_replace('\\', '/', substr($class, strlen('MyParcelNL\\Pdk\\Tests\\'))) . '.php';
    } elseif (str_starts_with($class, 'MyParcelNL\\Pdk\\')) {
        $candidates[] = $pdkTestsDir . '/factories/' . str_replace('\\', '/', substr($class, strlen('MyParcelNL\\Pdk\\'))) . '.php';
    }

    foreach ($candidates as $file) {
        if (is_file($file)) {
            require_once $file;

            return;
        }
    }
});

/*
 * PHPUnit 11 made createMock() and getMockBuilder() protected, so a global test
 * helper can no longer call them on the TestCase it receives. Binding to the
 * TestCase scope reaches the method without exposing it anywhere else.
 *
 * createMock() already disables the original constructor, so it replaces
 * getMockBuilder(...)->disableOriginalConstructor()->getMock() one for one.
 *
 * @template T of object
 * @param  class-string<T> $class
 * @return T&\PHPUnit\Framework\MockObject\MockObject
 */
function testMock(\PHPUnit\Framework\TestCase $test, string $class): object
{
    $create = Closure::bind(
        static fn (\PHPUnit\Framework\TestCase $case, string $name): object => $case->createMock($name),
        null,
        \PHPUnit\Framework\TestCase::class
    );

    return $create($test, $class);
}

/**
 * The named definitions of PdkBootstrapper::getAdditionalConfig(), so a test can
 * boot the PDK mock with the bindings of the plug-in in place of the mock ones.
 *
 * @param  list<string> $keys
 *
 * @return array<string, mixed>
 */
function pdkBootstrapperDefinitions(array $keys): array
{
    $bootstrapper = new \MyParcel\Shopware\Pdk\PdkBootstrapper();

    $definitions = (new ReflectionMethod($bootstrapper, 'getAdditionalConfig'))
        ->invoke($bootstrapper, 'myparcel', 'MyParcel', '0.0.0-test', dirname(__DIR__), 'https://shop.test');

    return array_intersect_key($definitions, array_flip($keys));
}
