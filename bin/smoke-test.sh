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
# It needs docker. Everything runs in containers that the script removes at the
# end. --e2e also needs pnpm and the Playwright browser:
# pnpm exec playwright install chromium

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

ZIP="$(cd "$(dirname "$1")" && pwd)/$(basename "$1")"
SHOPWARE_VERSION="${SHOPWARE_VERSION:-~6.7.0}"
PHP_VERSION="${PHP_VERSION:-8.2}"
SHOP_PORT="${SHOP_PORT:-8100}"
MOCK_PORT="${MOCK_PORT:-8443}"
IMAGE="ghcr.io/shopware/docker-dev:php${PHP_VERSION}-node24-caddy"
NAME="myparcel-smoke-$$"
DB="${NAME}-db"
WEB="${NAME}-web"
MOCK="${NAME}-mock"
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
CERTS="$(mktemp -d)"

# The host names of the MyParcel API, one per line. In the shop container, they
# point to the mock in tests/e2e/mock-api. The E2E tests read the same file for
# the browser.
API_HOSTS=()
while IFS= read -r host; do
  [[ -n "${host}" ]] && API_HOSTS+=("${host}")
done < "${ROOT}/tests/e2e/mock-api/hosts.txt"

cleanup() {
  if [[ -n "${KEEP:-}" ]]; then
    echo "KEEP is set: the containers ${WEB}, ${DB} and ${MOCK} stay. Remove them with:"
    echo "  docker rm --force ${WEB} ${DB} ${MOCK} && docker network rm ${NAME}"
    return
  fi

  docker rm --force "${WEB}" "${DB}" "${MOCK}" > /dev/null 2>&1 || true
  docker network rm "${NAME}" > /dev/null 2>&1 || true
  rm -rf "${CERTS}"
}

trap cleanup EXIT

web() {
  docker exec "${WEB}" bash -c "$1"
}

echo "==> Starting MariaDB, the MyParcel API mock and ${IMAGE}"
docker network create "${NAME}" > /dev/null

san="$(printf 'DNS:%s,' "${API_HOSTS[@]}")"
openssl req -x509 -newkey rsa:2048 -nodes -days 2 -subj "/CN=${API_HOSTS[0]}" \
  -addext "subjectAltName=${san%,}" \
  -keyout "${CERTS}/key.pem" -out "${CERTS}/cert.pem" 2> /dev/null
chmod 644 "${CERTS}"/*.pem

docker run --detach --name "${MOCK}" --network "${NAME}" \
  --publish "127.0.0.1:${MOCK_PORT}:443" \
  --user root \
  --volume "${ROOT}/tests/e2e/mock-api:/mock:ro" \
  --volume "${CERTS}:/certs:ro" \
  --entrypoint node \
  "${IMAGE}" /mock/server.mjs > /dev/null

# Pins the API hosts to the mock in the shop container. Docker DNS sends a name
# that it does not know to the DNS of the host, so with a network alias, a
# stopped mock would let the shop send its requests to the real MyParcel API.
# With /etc/hosts, the shop gets a connection error instead.
MOCK_IP="$(docker inspect --format "{{(index .NetworkSettings.Networks \"${NAME}\").IPAddress}}" "${MOCK}")"
hosts=()
for host in "${API_HOSTS[@]}"; do
  hosts+=(--add-host "${host}:${MOCK_IP}")
done

docker run --detach --name "${DB}" --network "${NAME}" \
  --env MARIADB_ROOT_PASSWORD=root \
  --health-cmd 'healthcheck.sh --connect --innodb_initialized' \
  --health-interval 3s \
  mariadb:11 > /dev/null

docker run --detach --name "${WEB}" --network "${NAME}" "${hosts[@]}" \
  --env APP_ENV=prod \
  --publish "127.0.0.1:${SHOP_PORT}:8000" \
  --env APP_URL="http://localhost:${SHOP_PORT}" \
  --env APP_SECRET="$(openssl rand -hex 32)" \
  --env DATABASE_URL="mysql://root:root@${DB}:3306/shopware" \
  --env COMPOSER_HOME=/tmp/composer \
  --volume "${ZIP}:/tmp/MyParcelShopware.zip:ro" \
  --volume "${CERTS}/cert.pem:/usr/local/share/ca-certificates/myparcel-mock.crt:ro" \
  "${IMAGE}" > /dev/null

# Trust the certificate of the mock.
docker exec --user root "${WEB}" update-ca-certificates > /dev/null

echo "==> Creating a Shopware ${SHOPWARE_VERSION} project"
web "composer create-project shopware/production . '${SHOPWARE_VERSION}' --no-interaction --no-progress --quiet"
web "composer show shopware/core | grep -m1 '^versions'"

until [[ "$(docker inspect --format '{{.State.Health.Status}}' "${DB}")" == "healthy" ]]; do
  sleep 2
done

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
docker exec --env MYPARCEL_API_KEY=e2e-mock-key "${WEB}" bin/console myparcel:account:update

echo "==> Running the E2E tests"
SHOP_URL="http://localhost:${SHOP_PORT}" MOCK_URL="https://localhost:${MOCK_PORT}" \
  pnpm --dir "${ROOT}" exec playwright test --config tests/e2e/playwright.config.ts
