# Contributing

This document tells you how to get the plug-in running and how to add code to
it. The scripts in `bin/` explain in their headers how they work.

Run the `pnpm` commands on the host, from the plug-in root. The web container
has no pnpm. Run all other commands in the web container, from the plug-in root,
unless a step says otherwise. The container has the PHP version that the shop
and CI use.

## Requirements

|         |                                                   |
| ------- | ------------------------------------------------- |
| Node.js | 24, version 24.21 or later                        |
| pnpm    | 12, version 12.11 or later. It installs Node.js.  |

Do not install Volta: its `yarn` does not go through corepack, so the
`packageManager` field in `package.json` does not stop it.

## Setup

Use [docker-shopware](https://github.com/myparcelnl/docker-shopware) for a running
Shopware 6.7 environment. Check this repository out at
`custom/plugins/MyParcelShopware`. Shopware installs the plug-in by that
directory name.

1. Scope the dependencies:

   ```shell
   composer scope
   ```

   The PDK needs Symfony 6 and Shopware 6.7 runs on Symfony 7.4, so the plug-in
   cannot boot from an unscoped `vendor/`. Run this again after each dependency
   change. `make scope`, from the root of the docker environment, does the same
   and clears the Shopware cache.

2. Import the translations:

   ```shell
   pnpm install
   pnpm translations:import
   ```

   The translations are not in git. Without them, `composer test` fails.

3. Build the PDK admin app:

   ```shell
   pnpm build:pdk
   ```

4. Build the Shopware admin module:

   ```shell
   shopware-cli extension build .
   ```

   shopware-cli builds the module with esbuild, as
   `.shopware-extension.yml` tells it. It needs no Shopware sources and no npm.
   Run step 2 first: when `node_modules` does not exist, shopware-cli runs
   `npm install` in the plug-in, which uses pnpm. Do not use
   `bin/build-administration.sh` either: it runs `npm ci` in the plug-in.

   To rebuild the module on each change, run this in the web container, and
   open the admin on port 5773 instead of the shop URL:

   ```shell
   shopware-cli extension admin-watch . http://localhost:8000 --listen :5773
   ```

   The watcher only builds the Shopware admin module. After a change to the
   PDK admin app, run step 3 again.

5. Build the checkout script on the host, then compile the theme in the web
   container. The theme compile copies the script to the shop:

   ```shell
   pnpm build:storefront
   ```

   ```shell
   bin/console theme:compile
   ```

   Vite builds the script to the path where Shopware finds the script of a
   plug-in without building it. Its entry is
   `src/Resources/app/storefront/src/index.ts`, not `main.js` or `main.ts`, so
   `bin/build-storefront.sh` skips it.

After each build of a bundle, run `bin/console assets:install` from the shop root.
The shop serves the copy in `public/bundles`, not the build output.

## Checks

```shell
composer test
composer analyse
pnpm test:pdk
pnpm test:storefront
```

- `composer test` swaps `vendor/` with a development install while it runs. The
  shop does not boot during the run. Arguments go to Pest, for example
  `composer test -- --filter=logger`.
- Do not run `composer test` while `composer watch` runs.
- The PHPStan baseline in `phpstan-baseline.php` is empty. Fix what PHPStan
  reports, and do not add to the baseline.
- `pnpm test:pdk:coverage` runs the JS tests with coverage, as CI does.
- The Shopware versions that the plug-in supports are in two places: in
  `require-dev` of `composer.json` and in `shopwareVersionConstraint` of
  `.shopware-extension.yml`. Change both.
- The tests and PHPStan run on Shopware 6.7.12. From 6.7.13, Shopware needs
  `psr/container` 2 and the PDK needs 1, so composer cannot install both.
  `bin/smoke-test.sh <zip>` installs a release zip on a new shop with the
  latest Shopware 6.7, and checks that the plug-in boots. Run it on the host:
  it starts its own containers. CI runs it on each pull request.

### Security advisories in the smoke test

`bin/smoke-test.sh` puts `shopware/administration`, `shopware/core`,
`shopware/elasticsearch` and `shopware/storefront` on
`policy.advisories.ignore` in the shop that it creates. Composer 2.11 does not
install a package that a security advisory covers, and the ranges that
Packagist gives for the advisories of Shopware reach past the release that
fixes them. Without the ignore, composer blocks every Shopware 6.7 release and
the shop cannot be created.

- The ignore holds for those four packages. The other packages of the shop
  keep the check. `--no-blocking` and `policy.advisories.block: false` would
  drop the check for all of them.
- An ignore per advisory id does not work, because each new advisory of
  Shopware blocks the newest release again.
- The shop installs the newest Shopware release, which no newer release fixes,
  and the plug-in from the zip. The zip brings its own scoped vendor, so
  composer installs no dependency of the plug-in there. The shop listens on
  127.0.0.1, holds no data, and the script removes the containers and their
  volumes at the end.
- The ignore is temporary. Packagist caps these ranges in
  [composer/packagist#2027](https://github.com/composer/packagist/issues/2027).
  Remove the ignore when the ranges are correct again, and check that the
  smoke test still creates the shop.

## E2E tests

`bin/smoke-test.sh --e2e <zip>` also runs the Playwright tests in `tests/e2e`.
They link a shipping method, turn on PostNL in the checkout, take an order as a
guest and export it. Run `pnpm exec playwright install chromium` once before
the first run. CI runs them with the smoke test.

`tests/e2e/compose.yaml` has the containers: the shop, MariaDB, a mock of the
MyParcel API and a DNS server. The tests need no API key, and no request goes
to a real MyParcel environment:

- The mock is [WireMock](https://wiremock.org/docs/). Each file in
  `tests/e2e/mock-api/mappings` is a
  [stub](https://wiremock.org/docs/stubbing/) for one endpoint, in the shape
  that the SDK models expect. Some use
  [response templating](https://wiremock.org/docs/response-templating/).
- The DNS server sends each host under the domains in
  `tests/e2e/mock-api/domains.txt` to the mock, also a host without a stub,
  such as the acceptance API. The shop trusts the certificate of the mock.
- The browser sends its requests to those domains to the published port of
  the mock. It gets an empty answer from the asset hosts, such as
  `assets.myparcel.nl`.

After each test, the tests read the
[request journal](https://wiremock.org/docs/verifying/) of the mock. A test
fails on a request that has no stub, and on a request of the shop without an
API key.

- When the plug-in calls an endpoint without a stub, the mock answers `404`.
  Add a stub to `tests/e2e/mock-api/mappings`.
- `KEEP=1 bin/smoke-test.sh --e2e <zip>` keeps the containers. Run the tests
  again with
  `SHOP_URL=http://localhost:8100 pnpm exec playwright test --config tests/e2e/playwright.config.ts`,
  and see the requests at `https://localhost:8443/__admin/requests`.
- The network of `tests/e2e/compose.yaml` has fixed addresses, so run one
  smoke test at a time.
- When a test fails, CI uploads the trace as the artifact
  `e2e-results-php<version>`.

## A build with an unreleased PDK

To test changes of the PDK or the JS-PDK that are not released yet, run the
workflow "🔨 Build with custom pdk versions" on the branch of the plug-in. Give
a branch or commit of myparcelnl/pdk and of myparcelnl/js-pdk. `main` uses the
released version. The zip is in the artifacts of the run, with
`+custom.<run id>` in its version. With the GitHub CLI:

```shell
gh workflow run build-custom.yml --ref <plug-in branch> -f php-pdk-ref=<ref> -f js-pdk-ref=<ref>
```

## Working on the PDK

To use a local PDK checkout:

1. Uncomment the mount in `docker-compose.override.yml` of the docker environment,
   and run `make up`.
2. Add the path repository to `composer.json` and install it:

   ```json
   "repositories": [{"type": "path", "url": "/Users/<user>/Projects/pdk"}]
   ```

   ```shell
   composer update myparcelnl/pdk
   composer scope; bin/scope-pdk.sh
   ```

   Use `;`, not `&&`. On a linked PDK, `composer scope` stops with exit code 3,
   and `bin/scope-pdk.sh` adds the PDK.

3. Run `composer watch` **on the host**. It scopes the PDK again after each change.

Before you commit, remove the path repository and run `composer update myparcelnl/pdk`
and `composer scope` again.

To use a local js-pdk checkout, mount it in the web container on its host path,
and add `link:` overrides to `pnpm-workspace.yaml`. Do not commit them.

```yaml
overrides:
  '@myparcel-dev/pdk-admin': 'link:/Users/<user>/Projects/js-pdk/apps/admin'
  '@myparcel-dev/pdk-admin-preset-default': 'link:/Users/<user>/Projects/js-pdk/apps/admin-preset-default'
```

## Admin code

The admin has two bundles:

| Bundle                | Source                             | Vue                                 |
| --------------------- | ---------------------------------- | ----------------------------------- |
| Shopware admin module | `src/Resources/app/administration` | The Vue of the Shopware admin       |
| PDK admin app         | `src/Resources/app/pdk`            | Its own Vue, in a separate IIFE     |

Put a component in the place for its kind:

| Kind                                      | Location                                                     | Name                         |
| ----------------------------------------- | ------------------------------------------------------------ | ---------------------------- |
| Change to a Shopware component            | `administration/src/module/<module>/extension/<sw-name>/`    | The Shopware name            |
| New component in the Shopware admin       | `administration/src/module/<module>/{component,view,page}/<name>/` | `myparcel-<name>` |
| Replacement of a PDK component            | `pdk/src/components/`                                        | `Shopware<Name>.vue`         |

- A change to a Shopware component uses `Shopware.Component.override`. A new
  component uses `Shopware.Component.register`. The module `index.js` registers
  them.
- A PDK replacement goes into `components` in `pdk/src/config.ts`, on its
  `AdminComponent` key.
- Write a `Shopware<Name>.vue` only when the markup or the behaviour differs from
  the `Default<Name>` of preset-default. When only the class differs, use
  `withClass(Default<Name>, 'mypa-<name>')` in `config.ts`, so changes in
  preset-default come along.
- Style PDK components with BEM classes (`mypa-<block>__<element>`) in the SCSS
  partials in `pdk/src/styles/`, on the Meteor tokens that the Shopware admin sets
  on `:root`. Use the prefixed Tailwind utilities (`mypa-*`) only for layout, not
  for colours or surfaces.
- Components in the Shopware admin module use the Options API, as Shopware does.
- Components in the PDK admin app follow the
  [Vue style guide](https://vuejs.org/style-guide/) and use the Composition API
  with `<script setup>`, as the PDK does.

## Translations

All texts come from the PDK translations sheet. Texts for Shopware are in the tab
`app:shopware`. To add a text to the admin module:

1. Add a key that starts with `shopware_admin_` to the tab `app:shopware`.
2. Run `pnpm translations:import`.
3. Use it as `$tc('myparcel.<key>')`.

`fast-glob` is in `devDependencies` only because `@myparcel-dev/pdk-app-builder`
uses it and does not declare it. Remove it when the builder declares it.

## Migrations

| Directory           | Runner                                   | Use it for                                                                  |
| ------------------- | ---------------------------------------- | --------------------------------------------------------------------------- |
| `src/Migration`     | Shopware, on plug-in install and update  | The plug-in's own tables: `myparcel_order_data`, `myparcel_order_shipment`  |
| `src/Pdk/Migration` | The PDK installer (`migrationDirectory`) | Changes to the PDK's own data, such as stored settings                      |

Each runner keeps its own list of migrations, so never put a migration in both
directories. A Shopware migration is a `MigrationStep` class named
`Migration<timestamp><Name>`. A PDK migration is a file named
`YYYY_MM_DD_HHMMSS_<name>.php`. Do not add a PDK migration before
[INT-2154](https://myparcelnl.atlassian.net/browse/INT-2154) is done: the plug-in
does not run the PDK installer yet.

## Account from the console

To connect an account in the docker environment, run these commands on the
host, from the docker-shopware root:

```shell
read -rs MYPARCEL_API_KEY && export MYPARCEL_API_KEY
docker compose exec -e MYPARCEL_API_KEY web bin/console myparcel:account:update --acceptance
unset MYPARCEL_API_KEY
docker compose exec web bin/console myparcel:account:show
```

`-e MYPARCEL_API_KEY` without `=value` copies the variable from your shell, so
the key is not on a command line, in `ps` or in the shell history.
`--acceptance` uses the acceptance API. Leave it out to use the production API.

The settings and the account are in `system_config`, under
`MyParcelShopware.pdk.*`.

## Product settings

The MyParcel settings of a product are custom fields named `myparcel_*`, in the
custom field set `myparcel_product`. `ProductCustomFieldSet` creates the set on
install and brings it in line with the product settings of the PDK on every
plug-in update. An uninstall without "keep user data" removes the set and the
values of its fields from every product.

The set has no relation to the product entity, so the fields do not show in the
"Custom fields" card of the product page. The "MyParcel" tab shows them. The
settings stay on the page while the merchant opens another tab. The Shopware
Save sends the changed settings to the PDK first, then saves the product without
the `myparcel_*` fields, so it cannot write old values back.

## Order data

The plug-in stores the delivery options of an order, its notes and its shipments
in its own tables, `myparcel_order_data` and `myparcel_order_shipment`, with an
extension on the order entity. It uses no custom fields on the order.

## Routes

The plug-in sends these requests to the PDK:

| Route                          | Used by          | Access                                     |
| ------------------------------ | ---------------- | ------------------------------------------ |
| `/api/_action/myparcel/pdk`    | Admin app        | Admin API token with `myparcel:access`     |
| `/api/_action/myparcel/view`   | Admin module     | Admin API token with `myparcel:access`     |
| `/myparcel/pdk`                | Checkout         | Storefront, also via XMLHttpRequest        |
| `/myparcel/delivery-options`   | Checkout         | Storefront, XMLHttpRequest, POST only      |
| `/api/myparcel/webhook/{hash}` | MyParcel webhook | Public; only the stored hash is accepted   |

The view route returns the PDK markup of one admin screen (`?view=pluginSettings`)
as JSON, with the URLs of the PDK admin app. The Shopware admin is a single-page
app, so no PHP page holds that markup. Some screens need a context: `orderIds[]`
for the order list, `orderId` for the order detail and `productId` for the product
detail.

A webhook with a missing or wrong hash gets `404`. Until the webhooks are
registered at MyParcel, no hash is stored, and every webhook gets `404`.

`src/Pdk/Http/PdkHttpBridge.php` is the only class that converts between the
Symfony classes of Shopware and the `_MyParcel`-scoped copies in the PDK.

## Logging

The plug-in writes to its own Monolog channel, `myparcel`. It goes to
`var/log/myparcel_<env>-<date>.log`, at level `info`, and the shop keeps the
logs of 14 days. `src/Resources/config/packages/monolog.yaml` sets this.

## Code conventions

- Give every public method a docblock that says what it does and when to use it.
  Add `@param` and `@return` only when the signature does not show the type.
  - A constructor that only takes dependencies needs none.
  - A method that only fulfils an interface without logic of its own, such as
    `DeliveryOptionsView::getApiAlias()`, needs none.
- Mark follow-up work with `@TODO INT-<number>: <what to do>`, with the key of a
  real ticket.
