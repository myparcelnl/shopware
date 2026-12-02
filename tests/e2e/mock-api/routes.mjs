// The responses of the MyParcel API mock. Each route has a method, a path
// pattern and, when two hosts share a path, a host. The data is synthetic.

const API = 'api.myparcel.nl';

const ACCOUNT_ID = 9001;
const SHOP_ID = 9002;

const data = (property, value) => ({data: {[property]: value}});

const option = {isSelectedByDefault: false, isRequired: false, requires: [], excludes: []};

const money = (amount) => ({amount, currency: 'EUR'});

// One PostNL contract, with the options the checkout and the export use.
const postNl = {
  carrier: 'POSTNL',
  contract: {id: 100, type: 'MAIN'},
  packageTypes: ['PACKAGE', 'MAILBOX', 'DIGITAL_STAMP'],
  deliveryTypes: ['STANDARD_DELIVERY', 'MORNING_DELIVERY', 'EVENING_DELIVERY', 'PICKUP_DELIVERY'],
  transactionTypes: [],
  collo: {max: 1},
  physicalProperties: {weight: {min: {value: 0, unit: 'g'}, max: {value: 30000, unit: 'g'}}},
  options: {
    requiresSignature: option,
    recipientOnlyDelivery: option,
    requiresAgeVerification: option,
    oversizedPackage: option,
    returnOnFirstFailedDelivery: option,
    insurance: {
      ...option,
      insuredAmount: {default: money(0), min: money(0), max: money(500000)},
    },
  },
};

// A timestamp as the API sends it, for a date in the format yyyy-MM-dd.
const timestamp = (date, time) => ({
  date: `${date} ${time}.000000`,
  timezone_type: 3,
  timezone: 'Europe/Amsterdam',
});

// Standard delivery tomorrow, with the shipment options the consumer can
// choose.
const deliveries = () => {
  const date = new Date(Date.now() + 24 * 60 * 60 * 1000).toISOString().slice(0, 10);
  const shipmentOption = (name) => ({name, schema: {type: 'boolean', enum: [true, false]}});

  return [
    {
      date: timestamp(date, '00:00:00'),
      possibilities: [
        {
          type: 'standard',
          package_type: 'package',
          delivery_time_frames: [
            {type: 'start', date_time: timestamp(date, '08:30:00')},
            {type: 'end', date_time: timestamp(date, '18:00:00')},
          ],
          shipment_options: [shipmentOption('only_recipient'), shipmentOption('signature')],
        },
      ],
    },
  ];
};

// The shipments that the plug-in created, by id. POST /shipments adds them and
// GET /shipments/:ids returns them with a barcode, as the API does after it
// made the label.
const shipments = new Map();
let nextShipmentId = 7001;

const createShipments = ({body}) => {
  const ids = (body?.data?.shipments ?? []).map((shipment) => {
    const id = nextShipmentId++;

    shipments.set(id, {
      ...shipment,
      id,
      account_id: ACCOUNT_ID,
      shop_id: SHOP_ID,
      status: 2,
      barcode: `3SE2E${String(id).padStart(10, '0')}`,
    });

    return {id, reference_identifier: shipment.reference_identifier};
  });

  return data('ids', ids);
};

const getShipments = ({match}) =>
  data(
    'shipments',
    match[1]
      .split(';')
      .map(Number)
      .filter((id) => shipments.has(id))
      .map((id) => shipments.get(id)),
  );

export const routes = [
  {
    method: 'GET',
    host: API,
    path: /^\/accounts$/,
    body: data('accounts', [
      {
        id: ACCOUNT_ID,
        platform_id: 1,
        status: 2,
        general_settings: {order_mode: 0, is_test: 1, has_carrier_contract: 0},
        shops: [{id: SHOP_ID, name: 'E2E test shop'}],
      },
    ]),
  },
  {
    method: 'GET',
    host: API,
    path: /^\/shops$/,
    body: data('shops', [{id: SHOP_ID, name: 'E2E test shop', account_id: ACCOUNT_ID}]),
  },
  {
    method: 'GET',
    host: 'iam.api.myparcel.nl',
    path: /^\/whoami$/,
    body: {
      accountId: String(ACCOUNT_ID),
      platform: 'MYPARCEL_NL',
      features: ['ORDER_NOTES'],
      shopIds: [String(SHOP_ID)],
      principal: {type: 'shop', id: String(SHOP_ID), accountId: String(ACCOUNT_ID), platform: 'MYPARCEL_NL', features: ['ORDER_NOTES']},
    },
  },
  {
    method: 'GET',
    host: API,
    path: /^\/shops\/\d+\/shipping_rules\/implications$/,
    // carrier_id 1 is PostNL.
    body: data('implications', [{carrier_id: 1}]),
  },
  // The delivery options in the checkout call these from the browser.
  {
    method: 'GET',
    host: API,
    path: /^\/carriers(\/\w+)?$/,
    body: data('carriers', [{id: 1, name: 'postnl', human: 'PostNL', meta: {}}]),
  },
  {
    method: 'GET',
    host: API,
    path: /^\/delivery_options$/,
    body: () => data('deliveries', deliveries()),
  },
  {
    method: 'GET',
    host: API,
    path: /^\/pickup_locations$/,
    body: data('pickup_locations', []),
  },
  {
    method: 'POST',
    host: API,
    path: /^\/shipments\/capabilities\/contract-definitions$/,
    body: {items: [postNl]},
  },
  {
    method: 'POST',
    host: API,
    path: /^\/shipments\/capabilities$/,
    body: {results: [postNl]},
  },
  {
    method: 'POST',
    host: API,
    path: /^\/shipments$/,
    body: createShipments,
  },
  {
    method: 'GET',
    host: API,
    path: /^\/shipments\/([\d;]+)$/,
    body: getShipments,
  },
  {
    method: 'GET',
    host: API,
    path: /^\/shipment_labels\/[\d;]+$/,
    body: data('pdfs', {url: '/pdfs/e2e-label'}),
  },
  {
    method: 'GET',
    host: API,
    path: /^\/pdfs\/[\w-]+$/,
    // The smallest valid PDF: one empty page.
    body: Buffer.from(
      '%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj 2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj ' +
        '3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 298 420]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n',
    ),
  },
];
