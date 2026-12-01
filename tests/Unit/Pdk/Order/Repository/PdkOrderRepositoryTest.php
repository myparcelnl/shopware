<?php

declare(strict_types=1);

use MyParcel\Shopware\Pdk\Currency\EuroCurrency;
use MyParcel\Shopware\Pdk\Order\Mapper\AddressMapper;
use MyParcel\Shopware\Pdk\Order\Mapper\MoneyConverter;
use MyParcel\Shopware\Pdk\Order\Mapper\PdkOrderMapper;
use MyParcel\Shopware\Pdk\Order\Mapper\StreetSplitter;
use MyParcel\Shopware\Pdk\Order\Repository\PdkOrderNoteRepository;
use MyParcel\Shopware\Pdk\Order\Repository\PdkOrderRepository;
use MyParcel\Shopware\Pdk\Order\Writer\OrderDataWriter;
use MyParcel\Shopware\Pdk\Product\Mapper\PdkProductMapper;
use MyParcel\Shopware\Pdk\Product\Repository\PdkProductRepository;
use MyParcel\Shopware\Pdk\Product\Writer\ProductSettingsWriter;
use MyParcel\Shopware\Tests\Support\Entities;
use MyParcel\Shopware\Tests\Support\FakeEntityRepository;
use MyParcel\Shopware\Tests\Support\RecordingConnection;
use MyParcel\Shopware\Tests\Support\TestPdk;
use MyParcelNL\Pdk\App\Order\Repository\AbstractPdkOrderRepository;
use MyParcelNL\Pdk\Base\Exception\ModelNotFoundException;
use MyParcelNL\Pdk\Base\Service\CurrencyService;
use MyParcelNL\Pdk\Base\Service\WeightService;
use MyParcelNL\Pdk\Fulfilment\Collection\OrderNoteCollection;
use MyParcelNL\Pdk\Settings\Model\OrderSettings;
use MyParcelNL\Pdk\Shipment\Collection\ShipmentCollection;
use MyParcelNL\Pdk\Storage\MemoryCacheStorage;
use Shopware\Core\Checkout\Order\OrderCollection;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\Uuid\Uuid;
use function MyParcelNL\Pdk\Tests\factory as pdkFactory;

beforeEach(fn () => TestPdk::boot());

function euroCurrency(float $factor = 1.0): EuroCurrency
{
    return new EuroCurrency(FakeEntityRepository::with(Entities::currency('EUR', $factor)));
}

/**
 * A repository on these orders. The writes go to $orderData and $shipments.
 */
function orderRepository(
    FakeEntityRepository $orders,
    ?FakeEntityRepository $orderData = null,
    ?FakeEntityRepository $shipments = null,
    float $euroFactor = 1.0
): PdkOrderRepository {
    $currency = new CurrencyService();

    return new PdkOrderRepository(
        new MemoryCacheStorage(),
        $orders,
        euroCurrency($euroFactor),
        new PdkProductRepository(
            new MemoryCacheStorage(),
            FakeEntityRepository::with(Entities::product(['customFields' => ['myparcel_package_type' => 'mailbox']])),
            euroCurrency($euroFactor),
            new PdkProductMapper($currency, new WeightService()),
            new ProductSettingsWriter(FakeEntityRepository::with())
        ),
        new PdkOrderMapper(new AddressMapper(new StreetSplitter()), new MoneyConverter($currency)),
        new OrderDataWriter($orderData ?? FakeEntityRepository::with(), $shipments ?? FakeEntityRepository::with(), new RecordingConnection())
    );
}

it('is a pdk order repository', function () {
    expect(orderRepository(FakeEntityRepository::with()))->toBeInstanceOf(AbstractPdkOrderRepository::class);
});

it('finds an order by id, by array and by model, and reads it once per request', function () {
    $orders     = FakeEntityRepository::with(Entities::order());
    $repository = orderRepository($orders);

    $order = $repository->find(Entities::ORDER_ID);

    expect($order->externalIdentifier)->toBe(Entities::ORDER_ID)
        ->and($repository->get(['externalIdentifier' => Entities::ORDER_ID])->referenceIdentifier)->toBe('10001')
        ->and($repository->get($order)->externalIdentifier)->toBe(Entities::ORDER_ID)
        ->and($orders->criteria)->toHaveCount(1);
});

it('reads the products of the order lines through the product repository', function () {
    $line = orderRepository(FakeEntityRepository::with(Entities::order()))->find(Entities::ORDER_ID)->lines->first();

    expect($line->product->sku)->toBe('SW-1')
        ->and($line->product->weight)->toBe(250)
        ->and($line->product->settings->packageType)->toBe('mailbox');
});

it('converts the amounts with the factor of the euro currency', function () {
    $repository = orderRepository(FakeEntityRepository::with(Entities::order()), null, null, 0.9);

    // 12.10 * 0.9 = 10.89 euro. A factor of 1.0 gives 1210.
    expect($repository->find(Entities::ORDER_ID)->lines->first()->priceAfterVat)->toBe(1089);
});

it('returns null for an unknown or malformed id, and get throws', function () {
    $repository = orderRepository(FakeEntityRepository::with());

    expect($repository->find(Entities::id()))->toBeNull()
        ->and($repository->find('not-an-order'))->toBeNull()
        ->and(fn () => $repository->get('not-an-order'))->toThrow(ModelNotFoundException::class)
        ->and(fn () => $repository->findOrFail('not-an-order'))->toThrow(ModelNotFoundException::class);
});

it('gets many orders in one read and leaves unknown ids out', function () {
    $orders = FakeEntityRepository::with(Entities::order());
    $found  = orderRepository($orders)->getMany([Entities::ORDER_ID, Entities::id()]);

    expect($found)->toHaveCount(1)
        ->and($found->first()->externalIdentifier)->toBe(Entities::ORDER_ID)
        ->and($orders->criteria)->toHaveCount(1);
});

it('finds an order by its api identifier', function () {
    $order  = Entities::order();
    $orders = new FakeEntityRepository(static function (Criteria $criteria) use ($order): OrderCollection {
        foreach ($criteria->getFilters() as $filter) {
            if ($filter instanceof EqualsFilter && 'api-uuid-0001' !== $filter->getValue()) {
                return new OrderCollection();
            }
        }

        return new OrderCollection([$order]);
    });

    expect(orderRepository($orders)->getByApiIdentifier('api-uuid-0001')->externalIdentifier)->toBe(Entities::ORDER_ID)
        ->and($orders->criteria[0]->getFilters())->toEqual([new EqualsFilter('myparcelOrderData.apiIdentifier', 'api-uuid-0001')])
        ->and(orderRepository($orders)->getByApiIdentifier('unknown'))->toBeNull();
});

it('stores the order data and the shipments', function () {
    $orderData  = FakeEntityRepository::with();
    $shipments  = FakeEntityRepository::with();
    $repository = orderRepository(FakeEntityRepository::with(Entities::order()), $orderData, $shipments);
    $order      = $repository->find(Entities::ORDER_ID);

    $order->exported = false;
    $repository->update($order);

    expect($orderData->upserts[0]['data'])->toMatchArray(['apiIdentifier' => 'api-uuid-0001', 'exported' => false])
        ->and(array_column(array_column($shipments->upserts, 'data'), 'id'))->toBe([101]);
});

it('merges stored shipments with the incoming ones by id and keeps new ones without an id', function () {
    $shipments  = FakeEntityRepository::with();
    $orders     = FakeEntityRepository::with(Entities::order([
        'shipments' => [['id' => 101, 'carrier' => 'POSTNL'], ['id' => 102, 'carrier' => 'POSTNL']],
    ]));
    $repository = orderRepository($orders, null, $shipments);
    $order      = $repository->find(Entities::ORDER_ID);

    $order->shipments = new ShipmentCollection([
        ['id' => 102, 'carrier' => 'POSTNL', 'barcode' => '3STEST0000002'],
        ['id' => null, 'carrier' => 'POSTNL'],
    ]);
    $updated = $repository->update($order);

    // toStorableArray() skips null values, so the shipment without an id has no id key.
    $stored = array_column($shipments->upserts, 'data');

    expect($stored)->toHaveCount(3)
        ->and(array_column($stored, 'id'))->toBe([101, 102])
        ->and($stored[2])->not->toHaveKey('id')
        ->and($stored[1]['barcode'])->toBe('3STEST0000002')
        ->and($updated->shipments)->toHaveCount(3);
});

/**
 * Stores an order whose stored copy of shipment 101 is $stored, and updates it with
 * $incoming as the copy that the request carries. Returns the stored barcode.
 */
function mergeOneShipment(array $stored, array $incoming): ?string
{
    $shipments  = FakeEntityRepository::with();
    $orders     = FakeEntityRepository::with(Entities::order([
        'shipments' => [['id' => 101, 'carrier' => 'POSTNL'] + $stored],
    ]));
    $repository = orderRepository($orders, null, $shipments);
    $order      = $repository->find(Entities::ORDER_ID);

    $order->shipments = new ShipmentCollection([['id' => 101, 'carrier' => 'POSTNL'] + $incoming]);
    $repository->update($order);

    return array_column($shipments->upserts, 'data')[0]['barcode'] ?? null;
}

it('keeps the stored copy of a shipment that another request saved later', function () {
    expect(mergeOneShipment(
        ['barcode' => 'STORED', 'updated' => '2026-11-09 10:05:00'],
        ['barcode' => 'INCOMING', 'updated' => '2026-11-09 10:00:00']
    ))->toBe('STORED');
});

it('keeps the stored copy of a shipment that the api changed later', function () {
    expect(mergeOneShipment(
        ['barcode' => 'STORED', 'modified' => '2026-11-09 10:05:00'],
        ['barcode' => 'INCOMING', 'modified' => '2026-11-09 10:00:00']
    ))->toBe('STORED');
});

it('deletes a shipment that the merchant deleted, also when a webhook saved a newer copy', function () {
    $rowId      = Uuid::fromStringToHex(Entities::ORDER_ID . '.101');
    $shipments  = FakeEntityRepository::with(Entities::shipment(Entities::ORDER_ID, 0, ['id' => 101], $rowId));
    $orders     = FakeEntityRepository::with(Entities::order([
        'shipments' => [['id' => 101, 'carrier' => 'POSTNL', 'modified' => '2026-11-09 10:05:00']],
    ]));
    $repository = orderRepository($orders, null, $shipments);
    $order      = $repository->find(Entities::ORDER_ID);

    // The delete action read the shipment before the webhook saved the newer copy.
    $order->shipments = new ShipmentCollection([[
        'id'       => 101,
        'carrier'  => 'POSTNL',
        'modified' => '2026-11-09 10:00:00',
        'deleted'  => '2026-11-09 10:06:00',
    ]]);
    $repository->update($order);

    expect($shipments->deletes)->toBe([['id' => $rowId]])
        ->and($shipments->upserts)->toBe([]);
});

it('takes the incoming copy of a shipment that is as new or newer', function (array $stored, array $incoming) {
    expect(mergeOneShipment(['barcode' => 'STORED'] + $stored, ['barcode' => 'INCOMING'] + $incoming))->toBe('INCOMING');
})->with([
    'fresh from the api, not saved yet' => [['updated' => '2026-11-09 10:05:00'], []],
    'saved later'                       => [['updated' => '2026-11-09 10:00:00'], ['updated' => '2026-11-09 10:05:00']],
    'saved at the same time'            => [['updated' => '2026-11-09 10:00:00'], ['updated' => '2026-11-09 10:00:00']],
    'changed later in the api'          => [['modified' => '2026-11-09 10:00:00'], ['modified' => '2026-11-09 10:05:00']],
    'no timestamps'                     => [[], []],
]);

/**
 * Updates an order whose shipping delivery has $trackingCodes with shipment 101,
 * barcode 3SA. Returns the writes to the order repository.
 *
 * @param  list<string> $trackingCodes
 * @param  bool         $trackTrace    whether the merchant shows track and trace
 *
 * @return list<array<string, mixed>>
 */
function updateWithBarcode(array $trackingCodes, bool $trackTrace = true): array
{
    pdkFactory(OrderSettings::class)
        ->withTrackTraceInAccount($trackTrace)
        ->store();

    $delivery   = Entities::delivery(Entities::address(), Entities::price(4.95, 1, 0.86), Entities::DELIVERY_ID, $trackingCodes);
    $orders     = FakeEntityRepository::with(Entities::order(['primaryDelivery' => $delivery]));
    $repository = orderRepository($orders);
    $order      = $repository->find(Entities::ORDER_ID);

    $order->shipments = new ShipmentCollection([['id' => 101, 'carrier' => 'POSTNL', 'barcode' => '3SA']]);
    $repository->update($order);

    return $orders->updates;
}

it('adds the barcodes to the tracking codes of the shipping delivery', function () {
    expect(updateWithBarcode(['OWN-1']))->toBe([[
        'id'         => Entities::ORDER_ID,
        'deliveries' => [['id' => Entities::DELIVERY_ID, 'trackingCodes' => ['OWN-1', '3SA']]],
    ]]);
});

it('does not write the tracking codes when they stay the same', function () {
    expect(updateWithBarcode(['3SA']))->toBe([]);
});

it('does not write the tracking codes when the merchant does not show track and trace', function () {
    // Both settings are off by default, so a merchant who never looked at them
    // does not show the barcode to the customer.
    expect(updateWithBarcode(['OWN-1'], false))->toBe([]);
});

it('does not write the tracking codes when the order has no shipping delivery', function () {
    pdkFactory(OrderSettings::class)
        ->withTrackTraceInAccount(true)
        ->store();

    $orders     = FakeEntityRepository::with(Entities::order(['primaryDelivery' => null]));
    $repository = orderRepository($orders);
    $order      = $repository->find(Entities::ORDER_ID);

    $order->shipments = new ShipmentCollection([['id' => 101, 'carrier' => 'POSTNL', 'barcode' => '3SA']]);
    $repository->update($order);

    expect($orders->updates)->toBe([]);
});

it('does not read the stored order when the external identifier is not a uuid', function () {
    $orders     = FakeEntityRepository::with(Entities::order());
    $orderData  = FakeEntityRepository::with();
    $repository = orderRepository($orders, $orderData);
    $order      = $repository->find(Entities::ORDER_ID);

    // A search on such an id throws in Shopware, so update() stores the order
    // without the stored shipments and without the tracking codes.
    $order->externalIdentifier = 'not-a-uuid';
    $repository->update($order);

    expect($orders->criteria)->toHaveCount(1)
        ->and($orders->updates)->toBe([])
        ->and($orderData->upserts)->toHaveCount(1);
});

it('returns the updated order from the cache afterwards', function () {
    $orders     = FakeEntityRepository::with(Entities::order());
    $repository = orderRepository($orders);
    $order      = $repository->find(Entities::ORDER_ID);

    $order->exported = false;
    $repository->update($order);

    // One read for find(), one for the stored shipments in update().
    expect($repository->find(Entities::ORDER_ID)->exported)->toBeFalse()
        ->and($orders->criteria)->toHaveCount(2);
});

it('keeps the api identifiers that the pdk sets on the order notes when it stores them', function () {
    $storedNote     = ['externalIdentifier' => 'n1', 'orderIdentifier' => Entities::ORDER_ID, 'author' => 'webshop', 'note' => 'Ingepakt'];
    $orders         = FakeEntityRepository::with(Entities::order(['notes' => [$storedNote]]));
    $orderData      = FakeEntityRepository::with();
    $noteRepository = new PdkOrderNoteRepository(
        new MemoryCacheStorage(),
        $orders,
        new OrderDataWriter($orderData, FakeEntityRepository::with(), new RecordingConnection())
    );
    $order          = orderRepository($orders)->find(Entities::ORDER_ID);

    // What PostOrderNotesAction does after it posted the notes to the API.
    $order->notes->addApiIdentifiers(new OrderNoteCollection([['uuid' => 'api-note-0'], ['uuid' => 'api-note-1']]));
    $noteRepository->updateMany($order->notes);

    $saved = $orderData->upserts[0]['notes'];

    expect($saved)->toHaveCount(1)
        ->and($saved[0])->toMatchArray(['externalIdentifier' => 'n1', 'apiIdentifier' => 'api-note-1']);
});
