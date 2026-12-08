#!/usr/bin/env bash

# Installs the plug-in zip on a new shop with the latest Shopware 6.7, and
# checks that the plug-in boots there.
#
# The tests and PHPStan run on Shopware 6.7.12: from 6.7.13, Shopware needs
# psr/container 2, and the PDK needs 1, so composer cannot put both in one
# install. A shop does not have that conflict, because the zip has a scoped
# vendor. This test checks the zip itself, on the version a shop gets today.
#
# Usage: bin/smoke-test.sh <path to MyParcelShopware.zip>
#
# Environment:
#   SHOPWARE_VERSION  composer constraint for shopware/production (default ~6.7.0)
#   PHP_VERSION       PHP version of the image (default 8.2)
#
# It needs docker. Everything runs in containers that the script removes at the
# end.

set -Eeuo pipefail

if [[ $# -ne 1 || ! -f "$1" ]]; then
  echo "Usage: bin/smoke-test.sh <path to MyParcelShopware.zip>" >&2
  exit 1
fi

ZIP="$(cd "$(dirname "$1")" && pwd)/$(basename "$1")"
SHOPWARE_VERSION="${SHOPWARE_VERSION:-~6.7.0}"
PHP_VERSION="${PHP_VERSION:-8.2}"
IMAGE="ghcr.io/shopware/docker-dev:php${PHP_VERSION}-node24-caddy"
NAME="myparcel-smoke-$$"
DB="${NAME}-db"
WEB="${NAME}-web"

cleanup() {
  docker rm --force "${WEB}" "${DB}" > /dev/null 2>&1 || true
  docker network rm "${NAME}" > /dev/null 2>&1 || true
}

trap cleanup EXIT

web() {
  docker exec "${WEB}" bash -c "$1"
}

echo "==> Starting MariaDB and ${IMAGE}"
docker network create "${NAME}" > /dev/null

docker run --detach --name "${DB}" --network "${NAME}" \
  --env MARIADB_ROOT_PASSWORD=root \
  --health-cmd 'healthcheck.sh --connect --innodb_initialized' \
  --health-interval 3s \
  mariadb:11 > /dev/null

docker run --detach --name "${WEB}" --network "${NAME}" \
  --env APP_ENV=prod \
  --env APP_URL=http://localhost:8000 \
  --env APP_SECRET="$(openssl rand -hex 32)" \
  --env DATABASE_URL="mysql://root:root@${DB}:3306/shopware" \
  --env COMPOSER_HOME=/tmp/composer \
  --volume "${ZIP}:/tmp/MyParcelShopware.zip:ro" \
  "${IMAGE}" > /dev/null

echo "==> Creating a Shopware ${SHOPWARE_VERSION} project"
web "composer create-project shopware/production . '${SHOPWARE_VERSION}' --no-interaction --no-progress --quiet"
web "composer show shopware/core | grep -m1 '^versions'"

until [[ "$(docker inspect --format '{{.State.Health.Status}}' "${DB}")" == "healthy" ]]; do
  sleep 2
done

echo "==> Installing Shopware"
web "bin/console system:install --basic-setup --create-database --force --no-interaction > /dev/null"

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
