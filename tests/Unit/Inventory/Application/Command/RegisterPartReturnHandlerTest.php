<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Application\Command;

use App\Inventory\Application\Command\RegisterPartReturn\RegisterPartReturnCommand;
use App\Inventory\Application\Command\RegisterPartReturn\RegisterPartReturnHandler;
use App\Inventory\Application\Exception\InvalidPartInputException;
use App\Inventory\Domain\Entities\PartInstance;
use App\Inventory\Domain\Enums\PartInstanceStatus;
use App\Inventory\Domain\Exceptions\InventoryDomainException;
use App\Inventory\Domain\Repositories\PartInstanceRepositoryInterface;
use App\Inventory\Domain\Repositories\PartLifecycleEventRepositoryInterface;
use App\Inventory\Domain\Repositories\PartReturnRepositoryInterface;
use App\Inventory\Domain\Repositories\SerializedStockRepositoryInterface;
use App\Inventory\Domain\ValueObjects\PartInstanceIdValueObject;
use App\Inventory\Domain\ValueObjects\PartNumberRevisionIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Shared\Application\Service\TransactionManagerInterface;
use App\Shared\Domain\Event\DomainEventPublisherInterface;
use App\Shared\Domain\Service\IdGeneratorInterface;
use PHPUnit\Framework\TestCase;

final class RegisterPartReturnHandlerTest extends TestCase
{
    private const PART_ID     = '01HZ0000000000000000000001';
    private const PRODUCT_ID  = '01HZ0000000000000000000002';
    private const REVISION_ID = '01HZ0000000000000000000003';
    private const RETURN_ID   = '01HZ0000000000000000000004';
    private const EVENT_ID    = '01HZ0000000000000000000005';
    private const LOCATION_ID = '01HZ0000000000000000000006';
    private const ACTOR_ID    = '01HZ0000000000000000000007';

    public function testRegistersReturnToStock(): void
    {
        $part = $this->makePart();

        $partRepo = $this->createMock(PartInstanceRepositoryInterface::class);
        $partRepo->method('findById')->willReturn($part);
        $partRepo->expects($this->once())->method('save')->with($part);

        $returnRepo = $this->createMock(PartReturnRepositoryInterface::class);
        $returnRepo->expects($this->once())->method('save');

        $eventRepo = $this->createMock(PartLifecycleEventRepositoryInterface::class);
        $eventRepo->expects($this->once())->method('save');

        $stockRepo = $this->createMock(SerializedStockRepositoryInterface::class);
        $stockRepo->expects($this->never())->method('findById');

        $idGenerator = $this->createMock(IdGeneratorInterface::class);
        $idGenerator->method('generate')->willReturnOnConsecutiveCalls(self::RETURN_ID, self::EVENT_ID);

        $transactionManager = $this->createMock(TransactionManagerInterface::class);
        $transactionManager->expects($this->once())->method('begin');
        $transactionManager->expects($this->once())->method('commit');

        $publisher = $this->createMock(DomainEventPublisherInterface::class);
        $publisher->expects($this->once())->method('publish');

        $handler = new RegisterPartReturnHandler(
            $partRepo,
            $returnRepo,
            $eventRepo,
            $stockRepo,
            $idGenerator,
            $transactionManager,
            $publisher,
        );

        $returnId = ($handler)($this->command('stock'));

        self::assertSame(self::RETURN_ID, (string) $returnId);
        self::assertSame(PartInstanceStatus::IN_STOCK, $part->status());
        self::assertSame(self::LOCATION_ID, (string) $part->currentLocationId());
    }

    public function testRejectsInvalidDestinationBeforeOpeningTransaction(): void
    {
        $partRepo = $this->createMock(PartInstanceRepositoryInterface::class);
        $partRepo->method('findById')->willReturn($this->makePart());

        $transactionManager = $this->createMock(TransactionManagerInterface::class);
        $transactionManager->expects($this->never())->method('begin');

        $handler = new RegisterPartReturnHandler(
            $partRepo,
            $this->createMock(PartReturnRepositoryInterface::class),
            $this->createMock(PartLifecycleEventRepositoryInterface::class),
            $this->createMock(SerializedStockRepositoryInterface::class),
            $this->createMock(IdGeneratorInterface::class),
            $transactionManager,
            $this->createMock(DomainEventPublisherInterface::class),
        );

        $this->expectException(InvalidPartInputException::class);

        ($handler)($this->command('invalid'));
    }

    public function testRejectsReturnForInstalledPartAndRollsBack(): void
    {
        $part = $this->makePart();
        $part->install('01HZ0000000000000000000099');

        $partRepo = $this->createMock(PartInstanceRepositoryInterface::class);
        $partRepo->method('findById')->willReturn($part);

        $idGenerator = $this->createMock(IdGeneratorInterface::class);
        $idGenerator->method('generate')->willReturnOnConsecutiveCalls(self::RETURN_ID, self::EVENT_ID);

        $transactionManager = $this->createMock(TransactionManagerInterface::class);
        $transactionManager->expects($this->once())->method('begin');
        $transactionManager->expects($this->once())->method('rollback');
        $transactionManager->expects($this->never())->method('commit');

        $handler = new RegisterPartReturnHandler(
            $partRepo,
            $this->createMock(PartReturnRepositoryInterface::class),
            $this->createMock(PartLifecycleEventRepositoryInterface::class),
            $this->createMock(SerializedStockRepositoryInterface::class),
            $idGenerator,
            $transactionManager,
            $this->createMock(DomainEventPublisherInterface::class),
        );

        $this->expectException(InventoryDomainException::class);

        ($handler)($this->command('stock'));
    }

    private function makePart(): PartInstance
    {
        return PartInstance::register(
            new PartInstanceIdValueObject(self::PART_ID),
            new ProductIdValueObject(self::PRODUCT_ID),
            'SN-001',
            new PartNumberRevisionIdValueObject(self::REVISION_ID),
        );
    }

    private function command(string $destination): RegisterPartReturnCommand
    {
        return new RegisterPartReturnCommand(
            partInstanceId: self::PART_ID,
            ticketId: null,
            terminalAssignmentId: null,
            reason: 'failure',
            diagnosis: null,
            receivedBy: self::ACTOR_ID,
            receivedAt: null,
            destination: $destination,
            destinationLocationId: self::LOCATION_ID,
            evidenceIds: [],
        );
    }
}
