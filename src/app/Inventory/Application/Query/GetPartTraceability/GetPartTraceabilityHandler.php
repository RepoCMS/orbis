<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\GetPartTraceability;

use App\Inventory\Application\Query\GetPartLifecycle\GetPartLifecycleHandler;
use App\Inventory\Application\Query\GetPartLifecycle\GetPartLifecycleQuery;
use App\Inventory\Application\Query\Response\PartLifecycleResponse;
use LogicException;

final readonly class GetPartTraceabilityHandler
{
    public function __construct(
        private GetPartLifecycleHandler $lifecycleHandler,
    ) {
    }

    public function __invoke(GetPartTraceabilityQuery $query): PartLifecycleResponse
    {
        $response = ($this->lifecycleHandler)(new GetPartLifecycleQuery($query->partInstanceId));

        if (!$response instanceof PartLifecycleResponse) {
            throw new LogicException('Traceability requires the staff lifecycle projection.');
        }

        return $response;
    }
}
