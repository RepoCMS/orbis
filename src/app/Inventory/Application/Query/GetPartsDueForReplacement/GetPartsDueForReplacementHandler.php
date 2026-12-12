<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\GetPartsDueForReplacement;

use App\Inventory\Application\Exception\InvalidPartInputException;
use App\Inventory\Application\Query\Response\PartInstanceResponse;
use App\Inventory\Application\Query\Response\PartReplacementResponse;
use App\Inventory\Domain\Entities\PartInstallation;
use App\Inventory\Domain\Repositories\PartInstallationRepositoryInterface;
use App\Inventory\Domain\Repositories\PartInstanceRepositoryInterface;
use DateTimeImmutable;
use Exception;

final readonly class GetPartsDueForReplacementHandler
{
    public function __construct(
        private PartInstanceRepositoryInterface $partInstanceRepository,
        private PartInstallationRepositoryInterface $installationRepository,
    ) {
    }

    /** @return list<PartReplacementResponse> */
    public function __invoke(GetPartsDueForReplacementQuery $query): array
    {
        $limit = max(1, min($query->limit, 500));
        $asOf = $this->asOf($query->asOf);
        $fetchLimit = $query->minFieldDays !== null ? 500 : $limit;

        $items = [];

        foreach ($this->partInstanceRepository->findDueForReplacement($fetchLimit) as $part) {
            $fieldDays = self::fieldDays(
                $this->installationRepository->findByPartInstance($part->id()),
                $asOf,
            );

            if ($query->minFieldDays !== null && $fieldDays < $query->minFieldDays) {
                continue;
            }

            $reason = $part->reconditionCount() >= $part->maxReconditionSnapshot()
                ? 'recondition_limit'
                : 'failure_limit';

            $items[] = new PartReplacementResponse(
                part: PartInstanceResponse::fromEntity($part),
                dueReason: $reason,
                fieldDays: $fieldDays,
            );

            if (count($items) >= $limit) {
                break;
            }
        }

        return $items;
    }

    private function asOf(?string $value): DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return new DateTimeImmutable();
        }

        try {
            return new DateTimeImmutable($value);
        } catch (Exception) {
            throw InvalidPartInputException::invalidDate('asOf', $value);
        }
    }

    /** @param list<PartInstallation> $installations */
    private static function fieldDays(array $installations, DateTimeImmutable $asOf): int
    {
        $days = 0;

        foreach ($installations as $installation) {
            $end = $installation->removedAt() ?? $asOf;
            if ($end <= $installation->installedAt()) {
                continue;
            }

            $days += (int) $installation->installedAt()->diff($end)->days;
        }

        return $days;
    }
}
