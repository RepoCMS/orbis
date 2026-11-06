<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\ListEntries;

use App\Inventory\Application\Query\Response\EntryResponse;
use App\Inventory\Domain\Repositories\EntryRepositoryInterface;

final readonly class ListEntriesHandler
{
    public function __construct(
        private EntryRepositoryInterface $entryRepository,
    ) {
    }

    /** @return EntryResponse[] */
    public function __invoke(?string $status = null, ?string $sourceType = null, ?string $reference = null): array
    {
        $entries = $this->entryRepository->findAll();

        if ($status !== null && $status !== '') {
            $entries = array_values(array_filter(
                $entries,
                static fn ($entry) => $entry->status()->value === $status,
            ));
        }

        if ($sourceType !== null && $sourceType !== '') {
            $entries = array_values(array_filter(
                $entries,
                static fn ($entry) => $entry->sourceType()->value === $sourceType,
            ));
        }

        if ($reference !== null && trim($reference) !== '') {
            $needle = mb_strtolower(trim($reference));

            $entries = array_values(array_filter(
                $entries,
                static fn ($entry) => str_contains(mb_strtolower($entry->reference()), $needle),
            ));
        }

        return array_map(
            fn ($entry) => EntryResponse::fromEntity($entry),
            $entries,
        );
    }
}
