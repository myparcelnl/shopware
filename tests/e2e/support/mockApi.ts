import {type APIRequestContext, type Page, request as playwrightRequest} from '@playwright/test';

export const MOCK_URL = process.env.MOCK_URL ?? 'https://localhost:8443';

export interface MockRequest {
  method: string;
  host: string;
  path: string;
  query: Record<string, string>;
  body: unknown;
}

const API_HOSTS = /^https:\/\/((iam|order|printing|address)\.)?api\.myparcel\.nl\//;

/**
 * Sends each request of the page to the MyParcel API to the mock instead. The
 * shop reaches the mock by its docker network aliases; the browser runs on the
 * host, so it goes to the published port with the original host name in
 * X-Mock-Host.
 */
export const routeMyParcelApi = async (page: Page): Promise<void> => {
  await page.route(API_HOSTS, async (route) => {
    const original = new URL(route.request().url());
    const response = await route.fetch({
      url: `${MOCK_URL}${original.pathname}${original.search}`,
      headers: {...route.request().headers(), 'x-mock-host': original.host},
    });

    await route.fulfill({response});
  });
};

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
