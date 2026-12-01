<?php

declare(strict_types=1);

namespace MyParcel\Shopware\Pdk\Order;

use MyParcel\Shopware\Pdk\Http\PdkHttpBridge;
use MyParcelNL\Pdk\App\Action\Backend\Order\ExportOrderAction;
use MyParcelNL\Pdk\App\Api\Backend\PdkBackendActions;
use MyParcelNL\Pdk\App\Order\Contract\PdkOrderRepositoryInterface;
use MyParcelNL\Pdk\Facade\Actions;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Facade\Settings;
use MyParcelNL\Pdk\Settings\Model\OrderSettings;

/**
 * Exports an order when it enters the order state that the order settings set
 * for automatic export (processDirectly). The PDK must be booted.
 *
 * An order without a deliverable line, such as an order with only digital
 * products, is not exported.
 *
 * The PDK does not export an order that it exported automatically before. The
 * export can change the order state itself, which calls this class again in
 * the same request; that call does nothing while the first export runs.
 *
 * The export runs in every order mode, the same as the WooCommerce plugin. The
 * PDK picks the path per mode in ExportOrderAction::export().
 */
final class AutomaticOrderExport
{
    /** @var array<string, true> */
    private array $inProgress = [];

    /**
     * Exports the order when $state is the state set for automatic export. Use
     * it after an order changed state.
     *
     * @TODO INT-2218: skip the export when the effective order mode is V2. A
     *       skip is only correct after that ticket lowers V2 without an active
     *       sales channel to ORDER_MODE_SHIPMENTS. WooCommerce gets the same skip.
     *
     * @param  string $state the technical name of the new order state
     */
    public function onOrderState(string $orderId, string $state): void
    {
        if ($state !== (string) Settings::get(OrderSettings::PROCESS_DIRECTLY, OrderSettings::ID)
            || isset($this->inProgress[$orderId])
        ) {
            return;
        }

        $this->inProgress[$orderId] = true;

        try {
            /** @var PdkOrderRepositoryInterface $orders */
            $orders = Pdk::get(PdkOrderRepositoryInterface::class);

            // The PDK exports an order without checking that it has anything to
            // ship, so an order with only digital products stops here.
            if (! $orders->get($orderId)->isDeliverable()) {
                return;
            }

            // Build the request from the saved order only. A request from the
            // globals carries the body of the customer's checkout request, and
            // the export applies the order fields in that body.
            Actions::execute(PdkHttpBridge::internalRequest([
                'action'     => PdkBackendActions::EXPORT_ORDERS,
                'orderIds'   => [$orderId],
                'actionType' => ExportOrderAction::TYPE_AUTOMATIC,
            ]));
        } finally {
            // An export that failed must stay possible later in this request.
            unset($this->inProgress[$orderId]);
        }
    }
}
