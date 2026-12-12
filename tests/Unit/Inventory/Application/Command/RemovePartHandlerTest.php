<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Application\Command;

use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Inventory\Application\Command\RemovePart\RemovePartCommand;
use App\Inventory\Application\Command\RemovePart\RemovePartHandler;
use App\Inventory\Application\Exception\InvalidPartInputException;
use App\Inventory\Domain\Entities\PartInstallation;
use App\Inventory\Domain\Entities\PartInstance;
use App\Inventory\Domain\Enums\PartInstallationSource;
use App\Inventory\Domain\Enums\PartInstallationStatus;
use App\Inventory\Domain\Enums\PartInstanceStatus;
use App\Inventory\Domain\Repositories\PartInstallationRepositoryInterface;
use App\Inventory\Domain\Repositories\PartInstanceRepositoryInterface;
use App\Inventory\Domain\Repositories\PartLifecycleEventRepositoryInterface;
use App\Inventory\Domain\Repositories\SerializedStockRepositoryInterface;
use App\Inventory\Domain\ValueObjects\PartInstallationIdValueObject;
use App\Inventory\Domain\ValueObjects\PartInstanceIdValueObject;
use App\Inventory\Domain\ValueObjects\PartNumberRevisionIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Shared\Application\Service\TransactionManagerInterface;
use App\Shared\Domain\Event\DomainEventPublisherInterface;
use App\Shared\Domain\Service\IdGeneratorInterface;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class RemovePartHandlerTest extends TestCase
{
    private const PART_ID         = '01HZ0000000000000000000001';
    private const PRODUCT_ID      = '01HZ0000000000000000000002';
    private const REVISION_ID     = '01HZ0000000000000000000003';
    private const INSTALLATION_ID = '01HZ0000000000000000000004';
    private const TERMINAL_ID     = '01HZ0000000000000000000005';
    private const EVENT_ID        = '01HZ0000000000000000000006';
    private const ACTOR_ID        = '01HZ0000000000000000000007';

    public function testRemovesInstalledPartSuccessfully(): void
    {
        $part = $this->makeInstalledPart();
        $installation = $this->makeInstallation();

        $partRepo = $this->createMock(PartInstanceRepositoryInterface::class);
        $partRepo->method('findById')->willReturn($part);
        $partRepo->expects($this->once())->method('save')->with($part);

        $installationRepo = $this->createMock(PartInstallationRepositoryInterface::class);
        $installationRepo->method('findActiveByPartInstance')->willReturn($installation);
        $installationRepo->expects($this->once())->method('save')->with($installation);

        $eventRepo = $this->createMock(PartLifecycleEventRepositoryInterface::class);
        $eventRepo->expects($this->once())->method('save');

        $stockRepo = $this->createMock(SerializedStockRepositoryInterface::class);
        $stockRepo->expects($this->never())->method('findById');

        $idGenerator = $this->createMock(IdGeneratorInterface::class);
        $idGenerator->method('generate')->willReturn(self::EVENT_ID);

        $transactionManager = $this->createMock(TransactionManagerInterface::class);
        $transactionManager->expects($this->once())->method('begin');
        $transactionManager->expects($this->once())->method('commit');

        $publisher = $this->createMock(DomainEventPublisherInterface::class);
        $publisher->expects($this->once())->method('publish');

        $handler = new RemovePartHandler(
            $partRepo,
            $installationRepo,
            $eventRepo,
            $stockRepo,
            $idGenerator,
            $transactionManager,
            $publisher,
        );

        ($handler)($this->command());

        self::assertSame(PartInstanceStatus::REMOVED, $part->status());
        self::assertFalse($installation->isActive());
        self::assertSame(self::ACTOR_ID, (string) $installation->removedBy());
    }

    public function testThrowsWhenInstallationIsAlreadyClosed(): void
    {
        $part = $this->makeInstalledPart();
        $installation = $this->makeInstallation();
        $installation->close(
            new UserIdValueObject(self::ACTOR_ID),
            new DateTimeImmutable(),
            'Cerrada previamente',
        );

        $partRepo = $this->createMock(PartInstanceRepositoryInterface::class);
        $partRepo->method('findById')->willReturn($part);

        $installationRepo = $this->createMock(PartInstallationRepositoryInterface::class);
        $installationRepo->method('findActiveByPartInstance')->willReturn($installation);

        $transactionManager = $this->createMock(TransactionManagerInterface::class);
        $transactionManager->expects($this->never())->method('begin');

        $handler = new RemovePartHandler(
            $partRepo,
            $installationRepo,
            $this->createMock(PartLifecycleEventRepositoryInterface::class),
            $this->createMock(SerializedStockRepositoryInterface::class),
            $this->createMock(IdGeneratorInterface::class),
            $transactionManager,
            $this->createMock(DomainEventPublisherInterface::class),
        );

        $this->expectException(InvalidPartInputException::class);

        ($handler)($this->command());
    }

    private function makeInstalledPart(): PartInstance
    {
        $part = PartInstance::register(
            new PartInstanceIdValueObject(self::PART_ID),
            new ProductIdValueObject(self::PRODUCT_ID),
            'SN-001',
            new PartNumberRevisionIdValueObject(self::REVISION_ID),
        );
        $part->install(self::TERMINAL_ID);

        return $part;
    }

    private function makeInstallation(): PartInstallation
    {
        return PartInstallation::open(
            new PartInstallationIdValueObject(self::INSTALLATION_ID),
            new PartInstanceIdValueObject(self::PART_ID),
            self::TERMINAL_ID,
            null,
            'module-a',
            'pos-1',
            null,
            'PN-001',
            'SN-001',
            PartInstallationSource::MANUAL,
            PartInstallationStatus::CONFIRMED,
            new UserIdValueObject(self::ACTOR_ID),
            new DateTimeImmutable(),
        );
    }

    private function command(): RemovePartCommand
    {
        return new RemovePartCommand(
            partInstanceId: self::PART_ID,
            installationId: null,
            removedBy: self::ACTOR_ID,
            removedAt: null,
            removalReason: 'Falla reportada por el banco',
            ticketId: null,
            evidenceIds: [],
        );
    }
}
