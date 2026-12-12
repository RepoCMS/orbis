<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Application\Command;

use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Inventory\Application\Command\RegisterLandedCost\RegisterLandedCostCommand;
use App\Inventory\Application\Command\RegisterLandedCost\RegisterLandedCostHandler;
use App\Inventory\Domain\Entities\Entry;
use App\Inventory\Domain\Enums\EntrySourceType;
use App\Inventory\Domain\Repositories\EntryRepositoryInterface;
use App\Inventory\Domain\Repositories\LandedCostRepositoryInterface;
use App\Inventory\Domain\ValueObjects\EntryIdValueObject;
use App\Shared\Domain\Service\IdGeneratorInterface;
use PHPUnit\Framework\TestCase;

final class RegisterLandedCostHandlerTest extends TestCase
{
    private const ENTRY_ID = '01HZ0000000000000000000600';
    private const LANDED_COST_ID = '01HZ0000000000000000000601';

    private function makeEntry(): Entry
    {
        return Entry::create(
            id: new EntryIdValueObject(self::ENTRY_ID),
            reference: 'ENTRY-001',
            notes: null,
            createdBy: new UserIdValueObject('01HZ0000000000000000000602'),
            sourceType: EntrySourceType::FOUND,
            originReference: 'Test',
        );
    }

    public function testRegistersDraftLandedCost(): void
    {
        $entryRepo = $this->createMock(EntryRepositoryInterface::class);
        $entryRepo->method('findById')->willReturn($this->makeEntry());

        $landedCostRepo = $this->createMock(LandedCostRepositoryInterface::class);
        $landedCostRepo->expects($this->once())->method('save');

        $idGenerator = $this->createMock(IdGeneratorInterface::class);
        $idGenerator->method('generate')->willReturn(self::LANDED_COST_ID);

        $handler = new RegisterLandedCostHandler($entryRepo, $landedCostRepo, $idGenerator);

        $landedCost = ($handler)(new RegisterLandedCostCommand(
            entryId: self::ENTRY_ID,
            type: 'freight',
            amount: '100.00',
            currency: 'EUR',
            exchangeRate: '1.10',
            allocationMethod: 'by_value',
            documentReference: 'DUA-001',
            recoverableTax: false,
            notes: 'Flete',
        ));

        self::assertSame(self::LANDED_COST_ID, (string) $landedCost->id());
        self::assertSame('110.00', $landedCost->baseAmount());
        self::assertTrue($landedCost->isDraft());
    }

    public function testRejectsInvalidType(): void
    {
        $entryRepo = $this->createMock(EntryRepositoryInterface::class);
        $entryRepo->method('findById')->willReturn($this->makeEntry());

        $handler = new RegisterLandedCostHandler(
            $entryRepo,
            $this->createMock(LandedCostRepositoryInterface::class),
            $this->createMock(IdGeneratorInterface::class),
        );

        $this->expectException(\InvalidArgumentException::class);

        ($handler)(new RegisterLandedCostCommand(
            entryId: self::ENTRY_ID,
            type: 'unknown',
            amount: '100.00',
            currency: 'USD',
            exchangeRate: '1',
            allocationMethod: 'by_value',
        ));
    }
}
