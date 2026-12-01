<?php

declare(strict_types=1);

namespace MyParcel\Shopware\Tests\Support;

use MyParcelNL\Pdk\App\Api\Contract\PdkActionsServiceInterface;
use MyParcelNL\Pdk\App\Order\Model\PdkOrder;
use MyParcelNL\Pdk\Settings\Model\OrderSettings;
use function MyParcelNL\Pdk\Tests\factory as pdkFactory;

/**
 * The PDK of the automatic export tests: it runs no action, it records them.
 */
final class AutomaticExport
{
    /**
     * Boots the PDK with automatic export on $state and returns the actions it
     * runs. Pass null for a shop with no state set for automatic export.
     *
     * The PDK holds the order Entities::ORDER_ID with one line per value in
     * $deliverable: true for a product to ship, false for a digital product.
     *
     * @param  list<bool> $deliverable
     */
    public static function boot(?string $state = 'in_progress', array $deliverable = [true]): RecordingActionsService
    {
        $actions = new RecordingActionsService();

        TestPdk::boot([PdkActionsServiceInterface::class => $actions]);

        if (null !== $state) {
            pdkFactory(OrderSettings::class)
                ->withProcessDirectly($state)
                ->store();
        }

        pdkFactory(PdkOrder::class)
            ->withExternalIdentifier(Entities::ORDER_ID)
            ->withLines(array_map(
                static fn (bool $isDeliverable): array => ['quantity' => 1, 'product' => ['isDeliverable' => $isDeliverable]],
                $deliverable
            ))
            ->store();

        return $actions;
    }
}
