import {readFileSync} from 'node:fs';
import {type APIRequestContext, type Page, request as playwrightRequest} from '@playwright/test';

export const MOCK_URL = process.env.MOCK_URL ?? 'https://localhost:8443';

export interface MockRequest {
  method: string;
  host: string;
  path: string;
  query: Record<string, string>;
  body: unknown;
  authorization: string | null;
  status: number;
  /** True for a request of the page, false for a request of the shop. */
  fromBrowser: boolean;
}

// bin/smoke-test.sh reads the same file for /etc/hosts of the shop.
const API_HOSTS = new Set(
  readFileSync(new URL('../mock-api/hosts.txt', import.meta.url), 'utf8')
    .split('\n')
    .map((host) => host.trim())
    .filter(Boolean),
);

const MYPARCEL_HOST = /(^|\.)(myparcel\.(nl|me|be|it)|sendmyparcel\.be)$/;

// Static files such as carrier logos. The page gets an empty answer.
const ASSET_HOST = /^(printing\.)?assets\.(myparcel\.(nl|it)|sendmyparcel\.be)$/;

const leakedRequests: string[] = [];

/**
 * Sends each request of the page to the MyParcel API to the mock instead. The
 * shop reaches the mock through its /etc/hosts; the browser runs on the
 * host, so it goes to the published port with the original host name in
 * X-Mock-Host.
 *
 * The page cannot reach any other MyParcel host. Use getLeakedRequests() to
 * check that it did not try.
 */
export const routeMyParcelApi = async (page: Page): Promise<void> => {
  await page.route(
    (url) => MYPARCEL_HOST.test(url.hostname),
    async (route) => {
      const original = new URL(route.request().url());

      if (API_HOSTS.has(original.hostname)) {
        const response = await route.fetch({
          url: `${MOCK_URL}${original.pathname}${original.search}`,
          headers: {...route.request().headers(), 'x-mock-host': original.host},
        });

        await route.fulfill({response});
        return;
      }

      if (ASSET_HOST.test(original.hostname)) {
        await route.fulfill({status: 204});
        return;
      }

      leakedRequests.push(`${route.request().method()} ${original.href}`);
      await route.abort('blockedbyclient');
    },
  );
};

/**
 * Returns each request to a MyParcel host that is not in the mock and not a
 * static file, and clears the list. The router blocked them.
 */
export const takeLeakedRequests = (): string[] => leakedRequests.splice(0);

const mockContext = (): Promise<APIRequestContext> => playwrightRequest.newContext({ignoreHTTPSErrors: true});

/**
 * Returns each request that the mock got, in order.
 */
export const getMockRequests = async (): Promise<MockRequest[]> => {
  const context = await mockContext();
  const response = await context.get(`${MOCK_URL}/__requests`);
  const requests = (await response.json()) as MockRequest[];

  await context.dispose();

  return requests;
};
