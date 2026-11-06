<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Application\Command;

use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Inventory\Application\Command\DeleteEntryItem\DeleteEntryItemCommand;
use App\Inventory\Application\Command\DeleteEntryItem\DeleteEntryItemHandler;
use App\Inventory\Application\Exception\EntryItemNotFoundException;
use App\Inventory\Application\Exception\EntryNotFoundException;
use App\Inventory\Domain\Entities\Entry;
use App\Inventory\Domain\Entities\EntryItem;
use App\Inventory\Domain\Enums\EntrySourceType;
use App\Inventory\Domain\Exceptions\EntryAlreadyConfirmedException;
use App\Inventory\Domain\Repositories\EntryItemRepositoryInterface;
use App\Inventory\Domain\Repositories\EntryRepositoryInterface;
use App\Inventory\Domain\ValueObjects\EntryIdValueObject;
use App\Inventory\Domain\ValueObjects\EntryItemIdValueObject;
use App\Inventory\Domain\ValueObjects\LocationIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use PHPUnit\Framework\TestCase;

final class DeleteEntryItemHandlerTest extends TestCase
{
    private const ENTRY_ID = '01HZ0000000000000000000002';
    private const ITEM_ID = '01HZ0000000000000000000001';
    private const CREATED_BY = '01HZ0000000000000000000020';

    public function testDeletesEntryItem(): void
    {
        $entry = $this->makeEntry();
        $item = $this->makeItem(self::ENTRY_ID);

        $entryRepo = $this->createMock(EntryRepositoryInterface::class);
        $entryRepo->method('findById')->willReturn($entry);

        $repo = $this->createMock(EntryItemRepositoryInterface::class);
        $repo->method('findById')->willReturn($item);
        $repo->expects(self::once())->method('delete')->with($item);

        $handler = new DeleteEntryItemHandler($entryRepo, $repo);
        ($handler)(new DeleteEntryItemCommand(entryId: self::ENTRY_ID, entryItemId: self::ITEM_ID));
    }

    public function testThrowsWhenItemNotFound(): void
    {
        $entry = $this->makeEntry();

        $entryRepo = $this->createMock(EntryRepositoryInterface::class);
        $entryRepo->method('findById')->willReturn($entry);

        $repo = $this->createMock(EntryItemRepositoryInterface::class);
        $repo->method('findById')->willReturn(null);
        $repo->expects(self::never())->method('delete');

        $handler = new DeleteEntryItemHandler($entryRepo, $repo);

        $this->expectException(EntryItemNotFoundException::class);
        ($handler)(new DeleteEntryItemCommand(entryId: self::ENTRY_ID, entryItemId: '01HZ0000000000000000000099'));
    }

    public function testThrowsWhenItemBelongsToAnotherEntry(): void
    {
        $entry = $this->makeEntry();
        $item = $this->makeItem('01HZ0000000000000000000088');

        $entryRepo = $this->createMock(EntryRepositoryInterface::class);
        $entryRepo->method('findById')->willReturn($entry);

        $repo = $this->createMock(EntryItemRepositoryInterface::class);
        $repo->method('findById')->willReturn($item);
        $repo->expects(self::never())->method('delete');

        $handler = new DeleteEntryItemHandler($entryRepo, $repo);

        $this->expectException(EntryItemNotFoundException::class);
        ($handler)(new DeleteEntryItemCommand(entryId: self::ENTRY_ID, entryItemId: self::ITEM_ID));
    }

    public function testThrowsWhenEntryIsNotDraft(): void
    {
        $entry = $this->makeEntry();
        $entry->confirm(1);
        $item = $this->makeItem(self::ENTRY_ID);

        $entryRepo = $this->createMock(EntryRepositoryInterface::class);
        $entryRepo->method('findById')->willReturn($entry);

        $repo = $this->createMock(EntryItemRepositoryInterface::class);
        $repo->method('findById')->willReturn($item);
        $repo->expects(self::never())->method('delete');

        $handler = new DeleteEntryItemHandler($entryRepo, $repo);

        $this->expectException(EntryAlreadyConfirmedException::class);
        ($handler)(new DeleteEntryItemCommand(entryId: self::ENTRY_ID, entryItemId: self::ITEM_ID));
    }

    public function testThrowsWhenEntryNotFound(): void
    {
        $entryRepo = $this->createMock(EntryRepositoryInterface::class);
        $entryRepo->method('findById')->willReturn(null);

        $handler = new DeleteEntryItemHandler(
            $entryRepo,
            $this->createMock(EntryItemRepositoryInterface::class),
        );

        $this->expectException(EntryNotFoundException::class);
        ($handler)(new DeleteEntryItemCommand(entryId: self::ENTRY_ID, entryItemId: self::ITEM_ID));
    }

    private function makeEntry(): Entry
    {
        return Entry::create(
            id: new EntryIdValueObject(self::ENTRY_ID),
            reference: 'ENTRY-001',
            notes: null,
            createdBy: new UserIdValueObject(self::CREATED_BY),
            sourceType: EntrySourceType::FOUND,
            originReference: 'Prueba',
        );
    }

    private function makeItem(string $entryId): EntryItem
    {
        return EntryItem::createNonserialized(
            id: EntryItemIdValueObject::fromString(self::ITEM_ID),
            entryId: EntryIdValueObject::fromString($entryId),
            productId: ProductIdValueObject::fromString('01HZ0000000000000000000003'),
            locationId: LocationIdValueObject::fromString('01HZ0000000000000000000004'),
            quantity: 5,
        );
    }
}
