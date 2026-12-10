#!/usr/bin/env bash

# Produces a scoped vendor directory: every third-party dependency gets the
# _MyParcel prefix so the PDK's Symfony 6 and php-di 6 can coexist with the
# Symfony 7 runtime Shopware 6.7 ships. Without this the plugin cannot boot.
#
# Unlike the WooCommerce and PrestaShop plugins, which only scope when building a
# release, this plugin also has to run scoped locally — hence a command rather
# than a CI-only step. Its own src/ stays unscoped: it talks to real Shopware.
#
# Run it from the plugin root, or via `composer scope`.

set -Eeuo pipefail

# COMPOSER_BINARY names the composer that started this script. Use it, so a run
# through a composer script takes the same binary, and the script does not need
# composer on PATH.
COMPOSER_CMD="${COMPOSER_BINARY:-composer}"

PLUGIN_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
TMP_DIR="${PLUGIN_DIR}/.tmp"
SCOPER_DIR="${TMP_DIR}/php-scoper"
SCOPER_STAMP="${SCOPER_DIR}/.installed-for"
SCOPED_DIR="${TMP_DIR}/scoped/vendor"
VENDOR_DIR="${PLUGIN_DIR}/vendor"
BACKUP_DIR="${TMP_DIR}/vendor.previous"

cd "${PLUGIN_DIR}"

# The version lives in require-dev so it is managed like any other dependency.
SCOPER_VERSION="$(php -r 'echo json_decode(file_get_contents("composer.json"), true)["require-dev"]["humbug/php-scoper"];')"
# Reinstall when either the requested version or the PHP running it changed;
# Composer resolves php-scoper's dependencies against the PHP that installed it.
SCOPER_TARGET="${SCOPER_VERSION} on PHP $(php -r 'echo PHP_VERSION;')"

# Until the swap succeeds there is no usable vendor directory. Keep the old one so
# a failure leaves a working plugin behind. On EXIT rather than ERR: the checks
# below bail out with an explicit exit, which an ERR trap never sees.
restore_vendor() {
  if [[ -d "${BACKUP_DIR}" ]]; then
    rm -rf "${VENDOR_DIR}"
    mv "${BACKUP_DIR}" "${VENDOR_DIR}"
    echo "Restored the previous vendor directory." >&2
  fi
}

trap restore_vendor EXIT

# Composer considers an already scoped vendor up to date ("Nothing to install"),
# which would feed php-scoper its own output.
echo "==> Installing dependencies"
mkdir -p "${TMP_DIR}"
rm -rf "${BACKUP_DIR}"
if [[ -d "${VENDOR_DIR}" ]]; then
  mv "${VENDOR_DIR}" "${BACKUP_DIR}"
fi
"${COMPOSER_CMD}" install --no-dev --no-interaction --no-progress

# shopware/core replaces the Symfony polyfills, so Composer can pick it to supply
# one that a production package needs. That makes Shopware a production package
# and pulls its whole tree into the shipped vendor: a zip of 38 MB instead of
# 3 MB. The "provide" block in composer.json keeps it out. The install stays
# green when a name goes missing from that block, so assert the result here.
# @TODO INT-2433: drop this check and the "provide" block once the lock can move
# past shopware/core 6.7.13: from 6.7.14.0 it has no replace list any more.
if [[ -d "${VENDOR_DIR}/shopware" ]]; then
  echo "error: vendor/shopware exists, so the production install pulled in Shopware." >&2
  echo "Compare the \"provide\" block in composer.json with the \"replace\" list of shopware/core." >&2
  exit 1
fi

# Installed outside vendor/ because everything in there gets scoped, and a scoped
# scoper cannot scope. That is also why --no-dev above does not lose it.
if [[ ! -f "${SCOPER_STAMP}" ]] || [[ "$(cat "${SCOPER_STAMP}")" != "${SCOPER_TARGET}" ]]; then
  echo "==> Installing php-scoper ${SCOPER_TARGET}"
  rm -rf "${SCOPER_DIR}"
  mkdir -p "${SCOPER_DIR}"
  "${COMPOSER_CMD}" require "humbug/php-scoper:${SCOPER_VERSION}" \
    --working-dir="${SCOPER_DIR}" \
    --ignore-platform-req=ext-* \
    --no-interaction \
    --no-progress
  printf '%s' "${SCOPER_TARGET}" > "${SCOPER_STAMP}"
else
  echo "==> Reusing php-scoper ${SCOPER_TARGET}"
fi

echo "==> Scoping vendor"
rm -rf "${SCOPED_DIR}"
php -d memory_limit=-1 "${SCOPER_DIR}/vendor/bin/php-scoper" add-prefix \
  --config=scoper.vendor.inc.php \
  --output-dir="${SCOPED_DIR}" \
  --force \
  --no-ansi \
  --no-interaction

echo "==> Replacing vendor with the scoped copy"
# php-scoper writes the finder's contents to the output root, so SCOPED_DIR is the
# vendor directory itself rather than a parent holding one.
rm -rf "${VENDOR_DIR}"
mv "${SCOPED_DIR}" "${VENDOR_DIR}"

# The scoped packages declare prefixed namespaces, so the autoload maps from the
# unscoped install no longer match. Optimized but not authoritative, so a new
# class in src/ still resolves via PSR-4 without re-scoping.
echo "==> Dumping autoloader"
"${COMPOSER_CMD}" dump-autoload --no-dev --optimize --no-interaction

# The one thing worth asserting: a silently unprefixed http-foundation would mean
# two Symfony versions in one process, which fails far away from here.
if grep -rq '^namespace Symfony\\Component\\HttpFoundation;' "${VENDOR_DIR}" \
  || ! grep -rq '^namespace _MyParcel\\Symfony\\Component\\HttpFoundation;' "${VENDOR_DIR}"; then
  echo "FAILED: Symfony\\Component\\HttpFoundation is not correctly prefixed" >&2
  exit 1
fi

# The prefix check above passes on a vendor directory with no PDK in it at all,
# which is exactly what a linked checkout produces: composer installs a path
# repository as a symlink, php-scoper's finder does not follow symlinks, and the
# mv above replaces vendor/ with what the finder returned. Without this check the
# script prints "Done" over a plug-in that cannot boot.
#
# Exit 3, not 1, so bin/watch.sh can tell this apart from a real failure. And the
# backup goes first, on purpose: bin/scope-pdk.sh writes into the vendor
# directory that is here now, so restoring the previous one would put the
# dependency change that prompted this scope back out of reach. The plug-in
# cannot boot until the remedy below has run, which is what the message says.
if [[ ! -d "${VENDOR_DIR}/myparcelnl/pdk" ]]; then
  rm -rf "${BACKUP_DIR}"
  cat >&2 <<'MESSAGE'
FAILED: vendor/myparcelnl/pdk is missing.

php-scoper cannot follow the symlink a composer path repository installs, so a
full scope leaves the linked PDK out. The rest of vendor/ is scoped and in place;
the plug-in cannot boot until you add the PDK to it:

  bin/scope-pdk.sh

See "Working on the PDK" in CONTRIBUTING.md.
MESSAGE
  exit 3
fi

rm -rf "${BACKUP_DIR}"
echo "Done. vendor/ is scoped with the _MyParcel prefix."
