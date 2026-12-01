<?php

/**
 * Adds shopware/core to "require" in the composer.json of the release zip.
 *
 * In the repository, shopware/core is in require-dev, so `composer install
 * --no-dev` in bin/scope.sh does not scope Shopware into the vendor directory.
 * A shop reads the constraint in "require" to see if the plug-in fits its
 * Shopware version, and `shopware-cli extension validate` stops without it.
 *
 * The constraint comes from require-dev, so there is one place to change it.
 * shopware-cli runs this script as a pack hook, in the folder it zips.
 *
 * Usage: php bin/release-composer-json.php <path to composer.json>
 */

declare(strict_types=1);

$path = $argv[1] ?? null;

if (null === $path || ! is_file($path)) {
    fwrite(STDERR, "Usage: php bin/release-composer-json.php <path to composer.json>\n");
    exit(1);
}

$composer = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

$constraint = $composer['require-dev']['shopware/core'] ?? null;

if (null === $constraint) {
    fwrite(STDERR, "shopware/core is not in require-dev of {$path}\n");
    exit(1);
}

$composer['require']['shopware/core'] = $constraint;

// The zip has no bin/, no tests/ and no development install, so these keys
// point to nothing there.
unset($composer['require-dev'], $composer['autoload-dev'], $composer['scripts']);

file_put_contents(
    $path,
    json_encode($composer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n"
);

echo "Added shopware/core {$constraint} to require in {$path}\n";
