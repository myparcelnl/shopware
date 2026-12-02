import {type APIRequestContext, request as playwrightRequest} from '@playwright/test';

export const SHOP_URL = process.env.SHOP_URL ?? 'http://localhost:8100';

// system:install --basic-setup creates this admin user.
export const ADMIN = {username: 'admin', password: 'shopware'};

export const PRODUCT = {name: 'E2E test product', productNumber: 'E2E-1'};

/**
 * Returns a request context that is logged in on the Admin API.
 */
export const adminApi = async (): Promise<APIRequestContext> => {
  const login = await playwrightRequest.newContext({baseURL: SHOP_URL});
  const response = await login.post('/api/oauth/token', {
    data: {grant_type: 'password', client_id: 'administration', scopes: 'write', ...ADMIN},
  });
  const {access_token: token} = (await response.json()) as {access_token: string};

  await login.dispose();

  return playwrightRequest.newContext({
    baseURL: SHOP_URL,
    extraHTTPHeaders: {Authorization: `Bearer ${token}`, Accept: 'application/json'},
  });
};

const searchFirstId = async (api: APIRequestContext, entity: string, filter: unknown[]): Promise<string> => {
  const response = await api.post(`/api/search/${entity}`, {data: {limit: 1, filter}});
  const {data} = (await response.json()) as {data: Array<{id: string}>};

  if (!data[0]) {
    throw new Error(`No ${entity} found for ${JSON.stringify(filter)}`);
  }

  return data[0].id;
};

// The type id of a Storefront sales channel.
const STOREFRONT_TYPE_ID = '8a243080f92e4c719546314b577cf82b';

const storefrontId = (api: APIRequestContext): Promise<string> =>
  searchFirstId(api, 'sales-channel', [{type: 'equals', field: 'typeId', value: STOREFRONT_TYPE_ID}]);

/**
 * Lets consumers of the Storefront sales channel choose the Netherlands as
 * their country. The delivery options need a Dutch address.
 */
export const allowTheNetherlands = async (api: APIRequestContext): Promise<void> => {
  const salesChannelId = await storefrontId(api);
  const countryId = await searchFirstId(api, 'country', [{type: 'equals', field: 'iso', value: 'NL'}]);
  const response = await api.patch(`/api/sales-channel/${salesChannelId}`, {
    data: {countries: [{id: countryId}]},
  });

  if (!response.ok()) {
    throw new Error(`Could not add the Netherlands to the sales channel: ${await response.text()}`);
  }
};

/**
 * Creates a product with stock that the Storefront sales channel shows, when
 * it does not exist yet.
 */
export const createProduct = async (api: APIRequestContext): Promise<void> => {
  const existing = await searchFirstId(api, 'product', [
    {type: 'equals', field: 'productNumber', value: PRODUCT.productNumber},
  ]).catch(() => null);

  if (existing) {
    return;
  }

  const salesChannelId = await storefrontId(api);
  const taxId = await searchFirstId(api, 'tax', [{type: 'equals', field: 'taxRate', value: 19}]).catch(() =>
    searchFirstId(api, 'tax', []),
  );
  const currencyId = await searchFirstId(api, 'currency', [{type: 'equals', field: 'isoCode', value: 'EUR'}]);
  const categoryId = await searchFirstId(api, 'category', [{type: 'equals', field: 'level', value: 1}]);

  const response = await api.post('/api/product', {
    data: {
      ...PRODUCT,
      stock: 100,
      active: true,
      weight: 0.5,
      taxId,
      price: [{currencyId, gross: 10, net: 8.26, linked: true}],
      visibilities: [{salesChannelId, visibility: 30}],
      categories: [{id: categoryId}],
    },
  });

  if (!response.ok()) {
    throw new Error(`Could not create the product: ${await response.text()}`);
  }
};
