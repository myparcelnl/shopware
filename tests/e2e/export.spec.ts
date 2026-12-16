import {expect, test} from '@playwright/test';
import {loginToAdmin} from './support/admin';
import {getMockRequests, routeMyParcelApi} from './support/mockApi';
import {adminApi, allowTheNetherlands, createProduct, PRODUCT} from './support/shopApi';

// bin/smoke-test.sh --e2e installs and activates the plug-in, and connects an
// account on the API mock. These tests do the rest of the flow of a merchant:
// set up the checkout, take an order, and export it.
test.describe.serial('Install, set up, take an order and export it', () => {
  let orderId: string;

  test.beforeAll(async () => {
    const api = await adminApi();

    await allowTheNetherlands(api);
    await createProduct(api);
    await api.dispose();
  });

  test.beforeEach(async ({page}) => {
    await routeMyParcelApi(page);
  });

  test.afterEach(async () => {
    const requests = await getMockRequests();

    // Also a request to a MyParcel host that has no stub, such as acceptance.
    expect(requests.filter(({status}) => status === 404), 'Requests that the mock does not answer').toEqual([]);
    // The delivery options in the checkout use public endpoints without a key.
    expect(
      requests.filter(({fromBrowser, authorization}) => !fromBrowser && !authorization),
      'Requests of the shop without an API key',
    ).toEqual([]);
  });

  test('links the Standard shipping method to the package type', async ({page}) => {
    await loginToAdmin(page);
    await page.goto('/admin#/myparcel/settings/index');
    await expect(page.getByText('Connected to MyParcel')).toBeVisible();

    await page.getByText('Checkout', {exact: true}).first().click();

    const shippingMethods = page.locator('.shipping-methods');

    await shippingMethods.locator('.shipping-method-types').getByRole('button', {name: 'Package', exact: true}).click();

    const standard = shippingMethods.locator('label.shipping-method', {hasText: 'Standard'});

    await standard.locator('input[type="checkbox"]').check({force: true});
    await page.getByRole('button', {name: 'Save', exact: true}).click();

    await page.reload();
    await page.getByText('Checkout', {exact: true}).first().click();
    await shippingMethods.locator('.shipping-method-types').getByRole('button', {name: 'Package', exact: true}).click();
    await expect(standard.locator('input[type="checkbox"]')).toBeChecked();
  });

  test('offers PostNL standard delivery with a signature in the checkout', async ({page}) => {
    await loginToAdmin(page);
    await page.goto('/admin#/myparcel/settings/index');
    await page.getByText('Carriers', {exact: true}).first().click();

    const toggles = [
      'deliveryOptionsEnabled',
      'allowDeliveryOptions',
      'allowStandardDelivery',
      'allowSignature',
    ].map((name) => page.locator(`[id="myparcelcom-carrier.POSTNL.${name}__toggle"]`));

    for (const toggle of toggles) {
      await toggle.check({force: true});
    }

    // Drop off on each day, so that delivery tomorrow is always possible.
    for (let day = 0; day < 7; day++) {
      await page.locator(`[id="myparcelcom-toggle${day}__toggle"]`).check({force: true});
    }

    await page.locator('[id="myparcelcom-carrier.POSTNL.priceSignature"]').fill('1.50');
    await page.getByRole('button', {name: 'Save', exact: true}).click();

    await page.reload();
    await page.getByText('Carriers', {exact: true}).first().click();

    for (const toggle of toggles) {
      await expect(toggle).toBeChecked();
    }
  });

  test('takes an order of a guest with PostNL delivery and a signature', async ({page}) => {
    await page.goto(`/search?search=${encodeURIComponent(PRODUCT.name)}`);
    await page.getByRole('button', {name: 'Only technically required'}).click();
    await page.getByRole('link', {name: PRODUCT.name}).first().click();
    await page.getByRole('button', {name: /add to shopping cart/i}).click();
    await expect(page.locator('.offcanvas-cart')).toBeVisible();

    // A guest order. The address is synthetic.
    await page.goto('/checkout/register');
    await page.locator('#personalSalutation').selectOption({index: 1});
    await page.locator('#billingAddress-personalFirstName').fill('E2E');
    await page.locator('#billingAddress-personalLastName').fill('Consument');
    await page.locator('#personalMail').fill('e2e@example.com');
    await page.locator('#billingAddress-AddressStreet').fill('Teststraat 1');
    await page.locator('#billingAddressAddressZipcode').fill('2130 OO');
    await page.locator('#billingAddressAddressCity').fill('Teststad');
    await page.locator('#billingAddressAddressCountry').selectOption({label: 'Netherlands'});
    await page.getByRole('button', {name: 'Continue'}).click();
    await page.waitForURL('**/checkout/confirm');

    const deliveryOptions = page.locator('#myparcel-delivery-options');

    await expect(deliveryOptions.getByText('PostNL')).toBeVisible();
    await deliveryOptions.getByLabel('Signature').check();

    // The fee of the signature is a separate line in the cart, with the price
    // that the delivery options show.
    const amount = (text: string): string => (text.match(/€\s*([\d.,]+)/)?.[1] ?? '').replace(',', '.');
    const optionText = await deliveryOptions
      .locator('div, li', {has: page.getByLabel('Signature')})
      .filter({hasText: '€'})
      .last()
      .innerText();
    const feeLine = page.locator('.line-item', {hasText: 'Signature'});

    await expect(feeLine).toBeVisible();
    expect(amount(optionText)).not.toBe('');
    expect(amount(await feeLine.locator('.line-item-total-price').innerText())).toBe(amount(optionText));

    await page.getByLabel(/I have read and accepted the general terms/).check({force: true});
    await page.getByRole('button', {name: 'Submit order'}).click();
    await page.waitForURL('**/checkout/finish**');

    orderId = new URL(page.url()).searchParams.get('orderId') ?? '';
    expect(orderId).not.toBe('');
  });

  // The PDK creates concept shipments, and a concept has no barcode until it is
  // processed. A merchant who wants the label straight away turns this off,
  // which is the path the export below checks.
  test('turns off concept shipments', async ({page}) => {
    await loginToAdmin(page);
    await page.goto('/admin#/myparcel/settings/index');
    await expect(page.getByText('Connected to MyParcel')).toBeVisible();

    const toggle = page.locator('[id="myparcelcom-order.conceptShipments__toggle"]');

    await toggle.uncheck({force: true});
    await page.getByRole('button', {name: 'Save', exact: true}).click();

    await page.reload();
    await expect(toggle).not.toBeChecked();
  });

  test('exports the order to MyParcel from the order list', async ({page}) => {
    const shipmentPosts = async () =>
      (await getMockRequests()).filter(({method, path}) => method === 'POST' && path === '/shipments');
    const api = await adminApi();
    const response = await api.get(`/api/order/${orderId}`);
    const {data: order} = (await response.json()) as {data: {orderNumber: string}};

    await api.dispose();

    await loginToAdmin(page);
    await page.goto('/admin#/sw/order/index');

    const row = page.locator('.sw-data-grid__row', {hasText: order.orderNumber});

    await row.locator('.sw-data-grid__cell--selection input[type="checkbox"]').check();

    // The order is not exported yet, so the request below comes from the button.
    expect(await shipmentPosts()).toHaveLength(0);

    await page.locator('.myparcel-bulk-action', {hasText: /^Export$/}).click();

    // The plug-in sends the shipment with the options from the checkout.
    await expect.poll(shipmentPosts).toHaveLength(1);

    const [request] = await shipmentPosts();
    const [shipment] = (request.body as {data: {shipments: Array<Record<string, any>>}}).data.shipments;

    expect(shipment.carrier).toBe(1);
    expect(shipment.recipient).toMatchObject({cc: 'NL', city: 'Teststad', person: 'E2E Consument'});
    expect(shipment.options).toMatchObject({package_type: 1, delivery_type: 2, signature: 1});

    // The order shows the shipment with the barcode of the mock.
    await page.goto(`/admin#/sw/order/detail/${orderId}/myparcel`);
    await expect(page.getByText(/^3SE2E\d+$/)).toBeVisible();
  });
});
