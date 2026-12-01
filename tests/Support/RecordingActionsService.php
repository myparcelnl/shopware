<?php

declare(strict_types=1);

namespace MyParcel\Shopware\Tests\Support;

use Closure;
use MyParcelNL\Pdk\App\Action\Backend\Order\ExportOrderAction;
use MyParcelNL\Pdk\App\Api\Contract\PdkActionsServiceInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Records the actions it was asked to run and runs none of them. $onExecute
 * runs inside each call, so a test can act while an action is in progress.
 *
 * A Request is recorded by its query, in the same shape as a string action, and
 * kept as it is in $requests.
 */
final class RecordingActionsService implements PdkActionsServiceInterface
{
    /** @var list<array{action: mixed, parameters: array<string, mixed>, automatic: bool}> */
    public array $calls = [];

    /** @var list<Request> */
    public array $requests = [];

    public ?Closure $onExecute = null;

    public function execute($action, array $parameters = []): Response
    {
        if ($action instanceof Request) {
            $this->requests[] = $action;

            $query = $action->query->all();
            unset($query['action'], $query['actionType']);

            return $this->record(
                $action->query->get('action'),
                $query,
                ExportOrderAction::TYPE_AUTOMATIC === $action->query->get('actionType')
            );
        }

        return $this->record($action, $parameters, false);
    }

    public function executeAutomatic($action, array $parameters = []): Response
    {
        return $this->record($action, $parameters, true);
    }

    public function setContext(string $context): PdkActionsServiceInterface
    {
        return $this;
    }

    /**
     * @param  array<string, mixed> $parameters
     */
    private function record(mixed $action, array $parameters, bool $automatic): Response
    {
        $this->calls[] = ['action' => $action, 'parameters' => $parameters, 'automatic' => $automatic];

        if (null !== $this->onExecute) {
            ($this->onExecute)();
        }

        return new Response();
    }
}
