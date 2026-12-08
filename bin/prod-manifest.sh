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
# packages instead of 20, and a vendor directory of 160 MB instead of 23 MB,
# all of it a prefixed copy of a shop the plug-in already runs in. A manifest
# without require-dev has no shopware/core to reach for, and the polyfills
# install as themselves.
#
# Run this after every change to composer.json, and commit both files. Run it
# as well after `composer update myparcelnl/pdk` for a linked PDK: a path
# repository is part of the manifest too. bin/scope.sh stops when the two are
# out of date, because it would otherwise ship something nobody asked for.
#
# --check writes nothing. It reports whether composer.prod.json still matches
# composer.json, and nothing about the lock: the install in bin/scope.sh says
# that, and says it better.

set -Eeuo pipefail

# Composer puts vendor/bin on PATH while it runs a script, and a scoped vendor
# carries a prefixed composer there that fails on its own command line.
# COMPOSER_BINARY names the composer that started this script.
COMPOSER_CMD="${COMPOSER_BINARY:-composer}"

PLUGIN_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
MANIFEST="${PLUGIN_DIR}/composer.prod.json"

cd "${PLUGIN_DIR}"

# php rather than jq: ghcr.io/myparcelnl/php-xd, where bin/scope.sh runs in CI,
# is nothing without PHP and does not promise anything else.
#
# The scripts go too. They name bin/, which the zip leaves out, and Composer
# would run them on an install from this manifest.
generate() {
  php -r '
$manifest = json_decode(file_get_contents("composer.json"), true);

foreach (["require-dev", "autoload-dev", "scripts", "scripts-descriptions"] as $key) {
    unset($manifest[$key]);
}

$json = json_encode(
    $manifest,
    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
);

echo $json, PHP_EOL;
'
}

if [[ "${1:-}" == '--check' ]]; then
  if [[ ! -f "${MANIFEST}" ]]; then
    echo "composer.prod.json is missing." >&2
    exit 1
  fi

  if ! generate | diff -u "${MANIFEST}" - > /dev/null; then
    echo "composer.prod.json does not match composer.json." >&2
    exit 1
  fi

  exit 0
fi

echo "==> Writing composer.prod.json"
generate > "${MANIFEST}"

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
