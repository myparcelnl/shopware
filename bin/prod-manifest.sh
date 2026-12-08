#!/usr/bin/env bash

# Writes composer.prod.json, the manifest that bin/scope.sh installs the
# shipped vendor directory from, and refreshes composer.prod.lock next to it.
# That lock holds the versions of composer.lock, so the plug-in ships what the
# tests and PHPStan ran against.
#
# composer.json keeps shopware/core in require-dev, for PHPStan and the tests.
# That package replaces paragonie/random_compat and twelve symfony/polyfill-*
# packages. Packages in require need those polyfills, Composer is free to
# satisfy them with the replacement, and it picks shopware/core. Shopware is
# then reachable from require, so `composer install --no-dev` installs it: 157
# packages instead of 20, and a scoped vendor directory of 160 MB instead of
# 18 MB, all of it a prefixed copy of a shop the plug-in already runs in. A
# manifest without require-dev has no shopware/core to reach for, and the
# polyfills install as themselves.
#
# Run this after every change to composer.json, and commit both files. Run it
# as well after `composer update myparcelnl/pdk` for a linked PDK: a path
# repository is part of the manifest too. bin/scope.sh stops when the two are
# out of date, because it would otherwise ship something nobody asked for.
#
# --check writes nothing. It reports on all three ways the pair goes stale:
# composer.prod.json against composer.json, composer.prod.lock against
# composer.prod.json, and the versions in composer.prod.lock against the ones
# in composer.lock.

set -Eeuo pipefail

# Composer puts vendor/bin on PATH while it runs a script, and a scoped vendor
# carries a prefixed composer there that fails on its own command line.
# COMPOSER_BINARY names the composer that started this script.
COMPOSER_CMD="${COMPOSER_BINARY:-composer}"

PLUGIN_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
MANIFEST="${PLUGIN_DIR}/composer.prod.json"
# Written first and moved into place after, so that a composer.json this cannot
# read leaves the manifest of the last good run behind rather than an empty one.
GENERATED="${PLUGIN_DIR}/.tmp/composer.prod.json"

cd "${PLUGIN_DIR}"

# php rather than jq: ghcr.io/myparcelnl/php-xd, where bin/scope.sh runs in CI,
# is nothing without PHP and does not promise anything else.
#
# The scripts go too. They name bin/, which the zip leaves out, and Composer
# would run them on an install from this manifest.
# JSON_THROW_ON_ERROR, because json_decode answers unreadable JSON with null,
# and the manifest this writes from that null is an empty object that installs
# nothing at all.
generate() {
  php -r '
$manifest = json_decode(file_get_contents("composer.json"), true, 512, JSON_THROW_ON_ERROR);

foreach (["require-dev", "autoload-dev", "scripts", "scripts-descriptions"] as $key) {
    unset($manifest[$key]);
}

$json = json_encode(
    $manifest,
    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
);

echo $json, PHP_EOL;
'
}

mkdir -p "$(dirname "${GENERATED}")"
trap 'rm -f "${GENERATED}"' EXIT

# On its own line, so that `set -e` stops here when composer.json cannot be
# read. Inside the `if` below, that failure would read as a mismatch.
generate > "${GENERATED}"

if [[ "${1:-}" == '--check' ]]; then
  if [[ ! -f "${MANIFEST}" ]]; then
    echo "composer.prod.json is missing." >&2
    exit 1
  fi

  if ! diff -u "${MANIFEST}" "${GENERATED}" > /dev/null; then
    echo "composer.prod.json does not match composer.json." >&2
    exit 1
  fi

  # Composer answers this one itself. It reports a stale lock as an error and
  # exits 2; --strict is no use here, because it also fails on the version
  # field that release-please writes.
  if ! COMPOSER=composer.prod.json "${COMPOSER_CMD}" validate \
    --no-check-publish \
    --no-interaction \
    > /dev/null 2>&1; then
    echo "composer.prod.lock does not match composer.prod.json." >&2
    exit 1
  fi

  # The versions, which the two checks above never see: both locks resolve on
  # their own, so composer.lock can move while composer.prod.lock stays behind.
  # The plug-in would ship a package that no test and no analysis ever saw.
  php -r '
$locked = [];

foreach (json_decode(file_get_contents("composer.lock"), true, 512, JSON_THROW_ON_ERROR)["packages"] as $package) {
    $locked[$package["name"]] = $package["version"];
}

$behind = [];

foreach (json_decode(file_get_contents("composer.prod.lock"), true, 512, JSON_THROW_ON_ERROR)["packages"] as $package) {
    $name = $package["name"];

    if (isset($locked[$name]) && $locked[$name] !== $package["version"]) {
        $behind[] = sprintf("  %s: %s in composer.lock, %s in composer.prod.lock", $name, $locked[$name], $package["version"]);
    }
}

if ($behind) {
    fwrite(STDERR, "composer.prod.lock holds other versions than composer.lock:" . PHP_EOL);
    fwrite(STDERR, implode(PHP_EOL, $behind) . PHP_EOL);

    exit(1);
}
'

  exit 0
fi

echo "==> Writing composer.prod.json"
mv "${GENERATED}" "${MANIFEST}"

# Two resolves, because the second one needs the package list of the first.
#
# A free resolve takes the newest version each constraint allows, which is not
# always the version composer.lock holds. The plug-in would then ship what the
# tests and PHPStan never saw. The second resolve pins every package that
# composer.lock also has to the version in there, so the two locks say the same
# thing and a dependency moves in one place: composer.lock. The packages that
# composer.lock does not have are the polyfills that shopware/core replaced
# away, and those resolve on their own.
#
# --no-install: the lock is the point here. bin/scope.sh does the install, and
# into a vendor directory it moves aside first.
echo "==> Resolving composer.prod.lock"
COMPOSER=composer.prod.json "${COMPOSER_CMD}" update \
  --no-install \
  --no-interaction \
  --no-progress

echo "==> Pinning it to composer.lock"
# A read loop rather than mapfile: macOS ships bash 3.2, which has no mapfile.
PINS=()
while IFS= read -r pin; do
  PINS+=("${pin}")
done < <(php -r '
$locked = [];

foreach (json_decode(file_get_contents("composer.lock"), true)["packages"] as $package) {
    $locked[$package["name"]] = $package["version"];
}

foreach (json_decode(file_get_contents("composer.prod.lock"), true)["packages"] as $package) {
    if (isset($locked[$package["name"]])) {
        echo "--with", PHP_EOL, $package["name"], ":", $locked[$package["name"]], PHP_EOL;
    }
}
')

# The expansion carries its own default: an empty array under `set -u` is an
# error in bash 3.2, and there are no pins the first time this runs.
COMPOSER=composer.prod.json "${COMPOSER_CMD}" update \
  --no-install \
  --no-interaction \
  --no-progress \
  ${PINS[@]+"${PINS[@]}"}

echo "Done. Commit composer.prod.json and composer.prod.lock."
