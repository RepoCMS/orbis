<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Application\Command;

use App\Client\Domain\Entities\TerminalAssignment;
use App\Client\Domain\Enums\TerminalAssignmentStatus;
use App\Client\Domain\Repositories\TerminalAssignmentRepositoryInterface;
use App\Client\Domain\ValueObjects\SiteIdValueObject;
use App\Client\Domain\ValueObjects\TerminalAssignmentIdValueObject;
use App\Client\Domain\ValueObjects\TerminalIdAssignedByClientValueObject;
use App\Client\Domain\ValueObjects\TerminalIdValueObject;
use App\Client\Domain\ValueObjects\TerminalNameValueObject;
use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Inventory\Application\Command\InstallPart\InstallPartCommand;
use App\Inventory\Application\Command\InstallPart\InstallPartHandler;
use App\Inventory\Application\Exception\PartInstallationConflictException;
use App\Inventory\Domain\Entities\PartInstallation;
use App\Inventory\Domain\Entities\PartInstance;
use App\Inventory\Domain\Enums\PartInstallationSource;
use App\Inventory\Domain\Enums\PartInstallationStatus;
use App\Inventory\Domain\Enums\PartInstanceStatus;
use App\Inventory\Domain\Repositories\PartInstallationRepositoryInterface;
use App\Inventory\Domain\Repositories\PartInstanceRepositoryInterface;
use App\Inventory\Domain\Repositories\PartLifecycleEventRepositoryInterface;
use App\Inventory\Domain\Repositories\PartNumberRevisionRepositoryInterface;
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

final class InstallPartHandlerTest extends TestCase
{
    private const PART_ID           = '01HZ0000000000000000000001';
    private const PRODUCT_ID        = '01HZ0000000000000000000002';
    private const REVISION_ID       = '01HZ0000000000000000000003';
    private const INSTALLATION_ID   = '01HZ0000000000000000000004';
    private const TERMINAL_ID       = '01HZ0000000000000000000005';
    private const SITE_ID           = '01HZ0000000000000000000006';
    private const ACTOR_ID          = '01HZ0000000000000000000007';

    public function testInstallsPartSuccessfully(): void
    {
        $part = $this->makePart();
        $installationRepo = $this->createMock(PartInstallationRepositoryInterface::class);
        $installationRepo->method('findActiveByPartInstance')->willReturn(null);
        $installationRepo->method('findActiveByPosition')->willReturn(null);
        $installationRepo->expects($this->once())->method('save');

        $partRepo = $this->createMock(PartInstanceRepositoryInterface::class);
        $partRepo->method('findById')->willReturn($part);
        $partRepo->expects($this->once())->method('save')->with($part);

        $eventRepo = $this->createMock(PartLifecycleEventRepositoryInterface::class);
        $eventRepo->expects($this->once())->method('save');

        $revisionRepo = $this->createMock(PartNumberRevisionRepositoryInterface::class);
        $revisionRepo->method('findById')->willReturn(null);

        $stockRepo = $this->createMock(SerializedStockRepositoryInterface::class);
        $stockRepo->expects($this->never())->method('findById');

        $terminalRepo = $this->createMock(TerminalAssignmentRepositoryInterface::class);
        $terminalRepo->method('findById')->willReturn($this->makeTerminalAssignment());

        $idGenerator = $this->createMock(IdGeneratorInterface::class);
        $idGenerator->method('generate')->willReturn(self::INSTALLATION_ID);

        $transactionManager = $this->createMock(TransactionManagerInterface::class);
        $transactionManager->expects($this->once())->method('begin');
        $transactionManager->expects($this->once())->method('commit');

        $publisher = $this->createMock(DomainEventPublisherInterface::class);
        $publisher->expects($this->once())->method('publish');

        $handler = new InstallPartHandler(
            $partRepo,
            $installationRepo,
            $eventRepo,
            $revisionRepo,
            $stockRepo,
            $terminalRepo,
            $idGenerator,
            $transactionManager,
            $publisher,
        );

        $installationId = ($handler)($this->command());

        self::assertSame(self::INSTALLATION_ID, (string) $installationId);
        self::assertSame(PartInstanceStatus::INSTALLED, $part->status());
        self::assertSame(self::TERMINAL_ID, $part->currentTerminalAssignmentId());
    }

    public function testThrowsWhenPartAlreadyHasActiveInstallation(): void
    {
        $part = $this->makePart();
        $installationRepo = $this->createMock(PartInstallationRepositoryInterface::class);
        $installationRepo->method('findActiveByPartInstance')->willReturn($this->makeInstallation());

        $partRepo = $this->createMock(PartInstanceRepositoryInterface::class);
        $partRepo->method('findById')->willReturn($part);

        $terminalRepo = $this->createMock(TerminalAssignmentRepositoryInterface::class);
        $terminalRepo->method('findById')->willReturn($this->makeTerminalAssignment());

        $transactionManager = $this->createMock(TransactionManagerInterface::class);
        $transactionManager->expects($this->never())->method('begin');

        $handler = new InstallPartHandler(
            $partRepo,
            $installationRepo,
            $this->createMock(PartLifecycleEventRepositoryInterface::class),
            $this->createMock(PartNumberRevisionRepositoryInterface::class),
            $this->createMock(SerializedStockRepositoryInterface::class),
            $terminalRepo,
            $this->createMock(IdGeneratorInterface::class),
            $transactionManager,
            $this->createMock(DomainEventPublisherInterface::class),
        );

        $this->expectException(PartInstallationConflictException::class);

        ($handler)($this->command());
    }

    public function testThrowsWhenPositionIsOccupied(): void
    {
        $part = $this->makePart();
        $installationRepo = $this->createMock(PartInstallationRepositoryInterface::class);
        $installationRepo->method('findActiveByPartInstance')->willReturn(null);
        $installationRepo->method('findActiveByPosition')->willReturn($this->makeInstallation(partInstanceId: '01HZ0000000000000000000099'));

        $partRepo = $this->createMock(PartInstanceRepositoryInterface::class);
        $partRepo->method('findById')->willReturn($part);

        $terminalRepo = $this->createMock(TerminalAssignmentRepositoryInterface::class);
        $terminalRepo->method('findById')->willReturn($this->makeTerminalAssignment());

        $transactionManager = $this->createMock(TransactionManagerInterface::class);
        $transactionManager->expects($this->never())->method('begin');

        $handler = new InstallPartHandler(
            $partRepo,
            $installationRepo,
            $this->createMock(PartLifecycleEventRepositoryInterface::class),
            $this->createMock(PartNumberRevisionRepositoryInterface::class),
            $this->createMock(SerializedStockRepositoryInterface::class),
            $terminalRepo,
            $this->createMock(IdGeneratorInterface::class),
            $transactionManager,
            $this->createMock(DomainEventPublisherInterface::class),
        );

        $this->expectException(PartInstallationConflictException::class);

        ($handler)($this->command());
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

    private function makeInstallation(string $partInstanceId = self::PART_ID): PartInstallation
    {
        return PartInstallation::open(
            new PartInstallationIdValueObject(self::INSTALLATION_ID),
            new PartInstanceIdValueObject($partInstanceId),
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

    private function makeTerminalAssignment(): TerminalAssignment
    {
        return TerminalAssignment::add(
            new TerminalAssignmentIdValueObject(self::TERMINAL_ID),
            new TerminalIdValueObject('01HZ0000000000000000000010'),
            new TerminalNameValueObject('ATM Principal'),
            new TerminalIdAssignedByClientValueObject('ATM001'),
            new SiteIdValueObject(self::SITE_ID),
            TerminalAssignmentStatus::OPERATIVE,
        );
    }

    private function command(): InstallPartCommand
    {
        return new InstallPartCommand(
            partInstanceId: self::PART_ID,
            terminalAssignmentId: self::TERMINAL_ID,
            moduleNodeId: null,
            modulePath: 'module-a',
            positionCode: 'pos-1',
            source: 'manual',
            ticketId: null,
            installedBy: self::ACTOR_ID,
            installedAt: null,
            partNumberSnapshot: 'PN-001',
            partSerialSnapshot: 'SN-001',
            evidenceIds: [],
        );
    }
}
