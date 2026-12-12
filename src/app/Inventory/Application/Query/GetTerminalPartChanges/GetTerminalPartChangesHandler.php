<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\GetTerminalPartChanges;

use App\Inventory\Application\Exception\InvalidPartInputException;
use App\Inventory\Application\Query\Response\TerminalPartChangeResponse;
use App\Inventory\Domain\Repositories\PartLifecycleEventRepositoryInterface;
use DateTimeImmutable;

final readonly class GetTerminalPartChangesHandler
{
    public function __construct(private PartLifecycleEventRepositoryInterface $eventRepository)
    {
    }

    /** @return list<TerminalPartChangeResponse> */
    public function __invoke(GetTerminalPartChangesQuery $query): array
    {
        $events = $this->eventRepository->findByTerminalAssignment(
            terminalAssignmentId: $query->terminalAssignmentId,
            from: $this->date($query->from, 'from'),
            to: $this->date($query->to, 'to'),
            partInstanceId: $query->partInstanceId,
            modulePath: $query->modulePath,
        );

        return array_map(
            static fn ($event) => TerminalPartChangeResponse::fromEntity($event),
            $events,
        );
    }

    private function date(?string $value, string $field): ?DateTimeImmutable
    {
        if ($value === null) {
            return null;
        }

        try {
            return new DateTimeImmutable($value);
        } catch (\Exception) {
            throw InvalidPartInputException::invalidDate($field, $value);
        }
    }
}
