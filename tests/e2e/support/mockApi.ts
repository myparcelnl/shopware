import {readFileSync} from 'node:fs';
import {type Page, request as playwrightRequest} from '@playwright/test';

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

// The DNS server in tests/e2e/compose.yaml reads the same file for the shop.
const DOMAINS = readFileSync(new URL('../mock-api/domains.txt', import.meta.url), 'utf8')
  .split('\n')
  .map((domain) => domain.trim())
  .filter(Boolean);

const isMyParcelHost = (hostname: string): boolean =>
  DOMAINS.some((domain) => hostname === domain || hostname.endsWith(`.${domain}`));

// Static files such as carrier logos. The page gets an empty answer.
const ASSET_HOST = /^(printing\.)?assets\./;

/**
 * Sends each request of the page to a MyParcel host to the mock instead, as the
 * DNS server does for the shop. The browser runs on the host, so it goes to the
 * published port of the mock, with the original host name in the Host header
 * and in X-Mock-Host. A host without a stub gets 404 from the mock.
 */
export const routeMyParcelApi = async (page: Page): Promise<void> => {
  await page.route(
    (url) => isMyParcelHost(url.hostname),
    async (route) => {
      const original = new URL(route.request().url());

      if (ASSET_HOST.test(original.hostname)) {
        await route.fulfill({status: 204});
        return;
      }

      const response = await route.fetch({
        url: `${MOCK_URL}${original.pathname}${original.search}`,
        headers: {...route.request().headers(), host: original.host, 'x-mock-host': original.host},
      });

      await route.fulfill({response});
    },
  );
};

interface JournalEntry {
  request: {
    url: string;
    host: string;
    method: string;
    headers: Record<string, string>;
    body: string;
    loggedDate: number;
  };
  response: {status: number};
}

const header = (headers: Record<string, string>, name: string): string | null =>
  Object.entries(headers).find(([key]) => key.toLowerCase() === name)?.[1] ?? null;

const parseBody = (body: string): unknown => {
  try {
    return body ? JSON.parse(body) : null;
  } catch {
    return body;
  }
};

/**
 * Returns each request that the mock got, in order, from the request journal of
 * WireMock. The preflight requests of the browser are left out.
 */
export const getMockRequests = async (): Promise<MockRequest[]> => {
  const context = await playwrightRequest.newContext({ignoreHTTPSErrors: true});
  const response = await context.get(`${MOCK_URL}/__admin/requests`);
  const {requests} = (await response.json()) as {requests: JournalEntry[]};

  await context.dispose();

  return requests
    .filter(({request}) => request.method !== 'OPTIONS')
    .sort((a, b) => a.request.loggedDate - b.request.loggedDate)
    .map(({request, response: answer}) => {
      const url = new URL(request.url, `https://${request.host}`);

      return {
        method: request.method,
        host: request.host,
        path: url.pathname,
        query: Object.fromEntries(url.searchParams),
        body: parseBody(request.body),
        authorization: header(request.headers, 'authorization'),
        status: answer.status,
        fromBrowser: header(request.headers, 'x-mock-host') !== null,
      };
    });
};
