<?php

declare(strict_types=1);

namespace App\Tests\Unit\Support\Infrastructure\EventSubscriber;

use App\Inventory\Domain\Events\PartInstalled;
use App\Inventory\Domain\Events\PartRemoved;
use App\Inventory\Domain\Events\PartRepaired;
use App\Inventory\Domain\Events\PartTransformed;
use App\Shared\Domain\Service\IdGeneratorInterface;
use App\Support\Domain\Entities\TicketAuditLog;
use App\Support\Domain\Repositories\TicketAuditLogRepositoryInterface;
use App\Support\Infrastructure\EventSubscriber\SupportPartLifecycleSubscriber;
use PHPUnit\Framework\TestCase;

final class SupportPartLifecycleSubscriberTest extends TestCase
{
    private const TICKET_ID = '01HZ0000000000000000000002';
    private const PART_ID = '01HZ0000000000000000000003';
    private const ACTOR_ID = '01HZ0000000000000000000004';
    private const AUDIT_ID = '01HZ0000000000000000000005';

    public function testInstalledEventRecordsAuditLog(): void
    {
        $saved = null;
        $repository = $this->createMock(TicketAuditLogRepositoryInterface::class);
        $repository->expects(self::once())
            ->method('save')
            ->willReturnCallback(static function (TicketAuditLog $log) use (&$saved): void {
                $saved = $log;
            });

        $subscriber = new SupportPartLifecycleSubscriber($repository, $this->idGenerator());
        $subscriber->onPartInstalled(new PartInstalled(
            partInstanceId: self::PART_ID,
            installationId: '01HZ0000000000000000000006',
            terminalAssignmentId: '01HZ0000000000000000000007',
            modulePath: 'dispenser',
            positionCode: null,
            ticketId: self::TICKET_ID,
            actorId: self::ACTOR_ID,
        ));

        self::assertInstanceOf(TicketAuditLog::class, $saved);
        self::assertSame(self::TICKET_ID, $saved->ticketId());
        self::assertSame('part_installed', $saved->fieldName());
        self::assertSame(self::PART_ID, $saved->newValue());
        self::assertSame(self::ACTOR_ID, $saved->changedBy());
    }

    public function testRemovedEventRecordsAuditLog(): void
    {
        $saved = null;
        $repository = $this->createMock(TicketAuditLogRepositoryInterface::class);
        $repository->expects(self::once())
            ->method('save')
            ->willReturnCallback(static function (TicketAuditLog $log) use (&$saved): void {
                $saved = $log;
            });

        $subscriber = new SupportPartLifecycleSubscriber($repository, $this->idGenerator());
        $subscriber->onPartRemoved(new PartRemoved(
            partInstanceId: self::PART_ID,
            installationId: '01HZ0000000000000000000007',
            terminalAssignmentId: null,
            ticketId: self::TICKET_ID,
            actorId: self::ACTOR_ID,
            reason: 'failure',
        ));

        self::assertInstanceOf(TicketAuditLog::class, $saved);
        self::assertSame('part_removed', $saved->fieldName());
        self::assertSame(self::PART_ID, $saved->newValue());
    }

    public function testRepairedEventRecordsAuditLog(): void
    {
        $saved = null;
        $repository = $this->createMock(TicketAuditLogRepositoryInterface::class);
        $repository->expects(self::once())
            ->method('save')
            ->willReturnCallback(static function (TicketAuditLog $log) use (&$saved): void {
                $saved = $log;
            });

        $subscriber = new SupportPartLifecycleSubscriber($repository, $this->idGenerator());
        $subscriber->onPartRepaired(new PartRepaired(
            repairId: '01HZ0000000000000000000008',
            serializedStockId: null,
            ticketId: self::TICKET_ID,
            partInstanceId: self::PART_ID,
            actorId: self::ACTOR_ID,
        ));

        self::assertInstanceOf(TicketAuditLog::class, $saved);
        self::assertSame('part_repaired', $saved->fieldName());
        self::assertSame(self::PART_ID, $saved->newValue());
    }

    public function testTransformedEventRecordsAuditLog(): void
    {
        $saved = null;
        $repository = $this->createMock(TicketAuditLogRepositoryInterface::class);
        $repository->expects(self::once())
            ->method('save')
            ->willReturnCallback(static function (TicketAuditLog $log) use (&$saved): void {
                $saved = $log;
            });

        $subscriber = new SupportPartLifecycleSubscriber($repository, $this->idGenerator());
        $subscriber->onPartTransformed(new PartTransformed(
            transformationId: '01HZ0000000000000000000009',
            sourcePartInstanceId: self::PART_ID,
            targetPartInstanceId: '01HZ0000000000000000000010',
            actorId: self::ACTOR_ID,
            ticketId: self::TICKET_ID,
        ));

        self::assertInstanceOf(TicketAuditLog::class, $saved);
        self::assertSame('part_transformed', $saved->fieldName());
        self::assertSame('01HZ0000000000000000000010', $saved->newValue());
    }

    public function testEventsWithoutTicketAreIgnored(): void
    {
        $repository = $this->createMock(TicketAuditLogRepositoryInterface::class);
        $repository->expects(self::never())->method('save');

        $subscriber = new SupportPartLifecycleSubscriber($repository, $this->idGenerator());
        $subscriber->onPartInstalled(new PartInstalled(
            partInstanceId: self::PART_ID,
            installationId: '01HZ0000000000000000000006',
            terminalAssignmentId: '01HZ0000000000000000000007',
            modulePath: 'dispenser',
            positionCode: null,
            ticketId: null,
            actorId: self::ACTOR_ID,
        ));
        $subscriber->onPartTransformed(new PartTransformed(
            transformationId: '01HZ0000000000000000000009',
            sourcePartInstanceId: self::PART_ID,
            targetPartInstanceId: '01HZ0000000000000000000010',
            actorId: self::ACTOR_ID,
            ticketId: null,
        ));
    }

    private function idGenerator(): IdGeneratorInterface
    {
        $generator = $this->createMock(IdGeneratorInterface::class);
        $generator->method('generate')->willReturn(self::AUDIT_ID);

        return $generator;
    }
}
