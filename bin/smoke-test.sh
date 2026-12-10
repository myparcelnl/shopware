#!/usr/bin/env bash

# Installs the plug-in zip on a new shop with the latest Shopware 6.7, and
# checks that the plug-in boots there.
#
# The tests and PHPStan run on Shopware 6.7.12: from 6.7.13, Shopware needs
# psr/container 2, and the PDK needs 1, so composer cannot put both in one
# install. A shop does not have that conflict, because the zip has a scoped
# vendor. This test checks the zip itself, on the version a shop gets today.
#
# With --e2e, it then connects an account and runs the Playwright tests in
# tests/e2e against the shop. The account and all calls to the MyParcel API go
# to the mock in tests/e2e/mock-api. No request goes to a real MyParcel
# environment.
#
# Usage: bin/smoke-test.sh [--e2e] <path to MyParcelShopware.zip>
#
# Environment:
#   SHOPWARE_VERSION  composer constraint for shopware/production (default ~6.7.0)
#   PHP_VERSION       PHP version of the image (default 8.2)
#   SHOP_PORT         port of the shop on 127.0.0.1 (default 8100)
#   MOCK_PORT         port of the API mock on 127.0.0.1 (default 8443)
#   KEEP              when set, the containers stay after the script
#
# It needs docker with compose. tests/e2e/compose.yaml has the containers, and
# the script removes them at the end. --e2e also needs pnpm and the Playwright
# browser: pnpm exec playwright install chromium

set -Eeuo pipefail

E2E=
if [[ "${1:-}" == "--e2e" ]]; then
  E2E=1
  shift
fi

if [[ $# -ne 1 || ! -f "$1" ]]; then
  echo "Usage: bin/smoke-test.sh [--e2e] <path to MyParcelShopware.zip>" >&2
  exit 1
fi

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
CERTS="$(mktemp -d)"
SHOPWARE_VERSION="${SHOPWARE_VERSION:-~6.7.0}"

ZIP="$(cd "$(dirname "$1")" && pwd)/$(basename "$1")"
APP_SECRET="$(openssl rand -hex 32)"
PHP_VERSION="${PHP_VERSION:-8.2}"
SHOP_PORT="${SHOP_PORT:-8100}"
MOCK_PORT="${MOCK_PORT:-8443}"
# tests/e2e/compose.yaml reads these.
export ZIP APP_SECRET PHP_VERSION SHOP_PORT MOCK_PORT CERTS

COMPOSE=(docker compose --project-name "myparcel-smoke-$$" --file "${ROOT}/tests/e2e/compose.yaml")

cleanup() {
  if [[ -n "${KEEP:-}" ]]; then
    echo "KEEP is set: the containers stay. Remove them with:"
    echo "  docker compose --project-name myparcel-smoke-$$ down --volumes"
    return
  fi

  "${COMPOSE[@]}" down --volumes > /dev/null 2>&1 || true
  rm -rf "${CERTS}"
}

trap cleanup EXIT

web() {
  "${COMPOSE[@]}" exec -T shop bash -c "$1"
}

# Runs a command in the shop and keeps its output out of the log, but shows the
# output when the command fails. composer --quiet also hides the reason why
# composer stops, and a failure then says nothing.
quiet() {
  local output
  if ! output="$(web "$1" 2>&1)"; then
    printf '%s\n' "${output}" >&2
    return 1
  fi
}

# A certificate for each host under the domains of the mock, also for a host
# that has no stub, so the shop gets a 404 from the mock and not a TLS error.
san=''
while IFS= read -r domain; do
  [[ -n "${domain}" ]] || continue
  for prefix in '' '*.' '*.api.' '*.acceptance.' '*.api.acceptance.'; do
    san+="DNS:${prefix}${domain},"
  done
done < "${ROOT}/tests/e2e/mock-api/domains.txt"

openssl req -x509 -newkey rsa:2048 -nodes -days 2 -subj '/CN=MyParcel API mock' \
  -addext "subjectAltName=${san%,}" \
  -keyout "${CERTS}/key.pem" -out "${CERTS}/cert.pem" 2> /dev/null
# WireMock reads the certificate from a PKCS12 keystore.
openssl pkcs12 -export -in "${CERTS}/cert.pem" -inkey "${CERTS}/key.pem" \
  -out "${CERTS}/mock.p12" -passout pass:mock-only
chmod 644 "${CERTS}"/*

echo "==> Starting MariaDB, the MyParcel API mock, the DNS server and the shop with PHP ${PHP_VERSION}"
"${COMPOSE[@]}" up --detach --wait --quiet-pull

# Trust the certificate of the mock.
"${COMPOSE[@]}" exec -T --user root shop update-ca-certificates > /dev/null

echo "==> Creating a Shopware ${SHOPWARE_VERSION} project"
quiet "composer create-project shopware/production . '${SHOPWARE_VERSION}' --no-interaction --no-progress --no-install"

# Composer 2.11 does not install a package that a security advisory covers.
# Shopware gives the range of an advisory as ">=6.7.0.0<6.7.13.1", without a
# separator between the two bounds, and composer also matches the releases
# above the fix. Every Shopware 6.7 release is blocked that way, the newest
# one too, so the project cannot be created.
#
# An ignore per advisory id does not hold, because the next advisory of
# Shopware blocks the newest release again, and --no-blocking turns the
# policy off for every package. The ignore is therefore on the packages of
# Shopware itself, and the other packages of the shop keep the check. There
# is no newer Shopware release to install, and the script removes the shop
# again at the end.
quiet "composer config --json policy.advisories.ignore '[\"shopware/administration\", \"shopware/core\", \"shopware/elasticsearch\", \"shopware/storefront\"]'"
quiet "composer install --no-interaction --no-progress"
web "composer show shopware/core | grep -m1 '^versions'"

echo "==> Installing Shopware"
web "bin/console system:install --basic-setup --create-database --force --no-interaction > /dev/null"
# Skip the first run wizard of the admin.
web "bin/console system:config:set core.frw.completedAt '2026-01-01T00:00:00+00:00'"

echo "==> Installing the plug-in"
web "unzip -q /tmp/MyParcelShopware.zip -d custom/plugins"
web "bin/console plugin:refresh --quiet"
web "bin/console plugin:install --activate MyParcelShopware"
web "bin/console cache:clear --quiet"
web "bin/console plugin:list --json | php -r '
  \$plugins = json_decode(stream_get_contents(STDIN), true);
  foreach (\$plugins as \$plugin) {
    if (\$plugin[\"name\"] === \"MyParcelShopware\" && \$plugin[\"active\"] && \$plugin[\"installedAt\"]) {
      echo \"MyParcelShopware \" . \$plugin[\"version\"] . \" is installed and active\n\";
      exit(0);
    }
  }
  fwrite(STDERR, \"MyParcelShopware is not installed and active\n\");
  exit(1);
'"

echo "==> Checking that the PDK boots"
# Without an account, the command boots the PDK and says that no key is set.
web "bin/console myparcel:account:show"

# The admin view route boots the PDK in a request and renders the settings
# screen. basic-setup creates the user admin with the password shopware.
echo "==> Checking the admin view route"
web '
  set -e
  token=$(curl -sf http://localhost:8000/api/oauth/token \
    -H "Content-Type: application/json" \
    -d "{\"grant_type\":\"password\",\"client_id\":\"administration\",\"username\":\"admin\",\"password\":\"shopware\"}" \
    | php -r "echo json_decode(stream_get_contents(STDIN), true)[\"access_token\"];")
  curl -sf "http://localhost:8000/api/_action/myparcel/view?view=pluginSettings" \
    -H "Authorization: Bearer ${token}" \
    -o /tmp/view.json
  php -r "
    \$view = json_decode(file_get_contents(\"/tmp/view.json\"), true);
    if (! is_string(\$view[\"html\"] ?? null) || \"\" === \$view[\"html\"]) {
      fwrite(STDERR, \"The view route returned no html: \" . file_get_contents(\"/tmp/view.json\") . \"\n\");
      exit(1);
    }
    echo \"The view route returned \" . strlen(\$view[\"html\"]) . \" bytes of html\n\";
  "
'

echo "Done. MyParcelShopware installs and boots on Shopware ${SHOPWARE_VERSION}."

if [[ -z "${E2E}" ]]; then
  exit 0
fi

echo "==> Connecting an account on the API mock"
"${COMPOSE[@]}" exec -T --env MYPARCEL_API_KEY=e2e-mock-key shop bin/console myparcel:account:update

echo "==> Running the E2E tests"
SHOP_URL="http://localhost:${SHOP_PORT}" MOCK_URL="https://localhost:${MOCK_PORT}" \
  pnpm --dir "${ROOT}" exec playwright test --config tests/e2e/playwright.config.ts
