// A mock of the MyParcel API for the E2E test.
//
// bin/smoke-test.sh runs this in its own container, on the docker network of
// the test shop. /etc/hosts of the shop points the host names of the MyParcel
// API to this container.
// The shop trusts the certificate of this server, so each request of the
// plug-in to the MyParcel API comes here. No request goes to a real MyParcel
// environment.
//
// GET /__requests returns each request that the server got, so a test can
// check what the plug-in sent. A request without a route gets 404 and a line in
// the log, and the E2E test fails on it.

import {createServer} from 'node:https';
import {readFileSync} from 'node:fs';
import {routes} from './routes.mjs';

const PORT = Number(process.env.PORT ?? 443);
const CERT_DIR = process.env.CERT_DIR ?? '/certs';

/** @type {Array<{method: string, host: string, path: string, query: Record<string, string>, body: unknown, authorization: string | null, status: number, fromBrowser: boolean}>} */
const requests = [];

const readBody = (request) =>
  new Promise((resolve) => {
    const chunks = [];

    request.on('data', (chunk) => chunks.push(chunk));
    request.on('end', () => {
      const text = Buffer.concat(chunks).toString('utf8');

      try {
        resolve(text ? JSON.parse(text) : null);
      } catch {
        resolve(text);
      }
    });
  });

const send = (response, status, body, headers = {}) => {
  if (Buffer.isBuffer(body)) {
    response.writeHead(status, {'Content-Type': 'application/pdf', ...headers});
    response.end(body);
    return;
  }

  response.writeHead(status, {
    'Content-Type': 'application/json',
    'Access-Control-Allow-Origin': '*',
    'Access-Control-Allow-Headers': '*',
    'Access-Control-Allow-Methods': '*',
    ...headers,
  });
  response.end(body === undefined ? '' : JSON.stringify(body));
};

const server = createServer(
  {cert: readFileSync(`${CERT_DIR}/cert.pem`), key: readFileSync(`${CERT_DIR}/key.pem`)},
  async (request, response) => {
    // The browser of the E2E test reaches the mock on a published port, and
    // sends the host name it asked for in X-Mock-Host.
    const url = new URL(request.url, `https://${request.headers['x-mock-host'] ?? request.headers.host}`);
    const host = url.hostname;
    const path = url.pathname.replace(/\/+$/, '') || '/';

    if (path === '/__requests') {
      send(response, 200, requests);
      return;
    }

    if (request.method === 'OPTIONS') {
      send(response, 204);
      return;
    }

    const body = await readBody(request);
    const route = routes.find(
      (candidate) =>
        candidate.method === request.method &&
        (candidate.host === undefined || candidate.host === host) &&
        candidate.path.test(path),
    );
    const entry = {
      method: request.method,
      host,
      path,
      query: Object.fromEntries(url.searchParams),
      body,
      authorization: request.headers.authorization ?? null,
      status: route ? route.status ?? 200 : 404,
      // Only the router of the E2E test sends X-Mock-Host.
      fromBrowser: 'x-mock-host' in request.headers,
    };

    requests.push(entry);

    if (!route) {
      console.log(`404 ${request.method} ${host}${url.pathname}${url.search}`);
      send(response, 404, {message: 'No mock for this request', errors: []});
      return;
    }

    console.log(`${route.status ?? 200} ${request.method} ${host}${url.pathname}${url.search}`);

    const result = typeof route.body === 'function' ? route.body({...entry, match: path.match(route.path)}) : route.body;

    send(response, route.status ?? 200, result, route.headers);
  },
);

server.listen(PORT, () => console.log(`MyParcel API mock listens on port ${PORT}`));
