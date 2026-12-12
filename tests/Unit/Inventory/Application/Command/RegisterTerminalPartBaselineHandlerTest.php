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
use App\Inventory\Application\Command\RegisterTerminalPartBaseline\RegisterTerminalPartBaselineCommand;
use App\Inventory\Application\Command\RegisterTerminalPartBaseline\RegisterTerminalPartBaselineHandler;
use App\Inventory\Application\Command\RegisterTerminalPartBaseline\TerminalBaselineItem;
use App\Inventory\Domain\Entities\PartInstallation;
use App\Inventory\Domain\Enums\PartInstallationSource;
use App\Inventory\Domain\Enums\PartInstallationStatus;
use App\Inventory\Domain\Repositories\PartInstallationRepositoryInterface;
use App\Inventory\Domain\Repositories\PartInstanceRepositoryInterface;
use App\Inventory\Domain\Repositories\PartLifecycleEventRepositoryInterface;
use App\Inventory\Domain\Repositories\PartNumberRevisionRepositoryInterface;
use App\Inventory\Domain\Repositories\SerializedStockRepositoryInterface;
use App\Shared\Application\Service\TransactionManagerInterface;
use App\Shared\Domain\Service\IdGeneratorInterface;
use PHPUnit\Framework\TestCase;

final class RegisterTerminalPartBaselineHandlerTest extends TestCase
{
    private const TERMINAL_ID = '01HZ0000000000000000000500';
    private const SITE_ID     = '01HZ0000000000000000000501';
    private const ACTOR_ID    = '01HZ0000000000000000000502';
    private const INSTALL_ID  = '01HZ0000000000000000000503';

    public function testRegistersSnapshotOnlyInstallation(): void
    {
        $terminal = TerminalAssignment::add(
            id: new TerminalAssignmentIdValueObject(self::TERMINAL_ID),
            terminalId: new TerminalIdValueObject('01HZ0000000000000000000504'),
            name: new TerminalNameValueObject('ATM-01'),
            idAssingedByClient: new TerminalIdAssignedByClientValueObject('ATM01'),
            siteId: new SiteIdValueObject(self::SITE_ID),
            status: TerminalAssignmentStatus::OPERATIVE,
        );

        $terminalRepository = $this->createMock(TerminalAssignmentRepositoryInterface::class);
        $terminalRepository->method('findById')->willReturn($terminal);

        $partRepository = $this->createMock(PartInstanceRepositoryInterface::class);
        $partRepository->expects(self::never())->method('findById');

        $installationRepository = $this->createMock(PartInstallationRepositoryInterface::class);
        $installationRepository->method('findActiveByPosition')->willReturn(null);
        $installationRepository->expects(self::once())
            ->method('save')
            ->with(self::callback(static function (PartInstallation $installation): bool {
                return $installation->partInstanceId() === null
                    && $installation->source() === PartInstallationSource::BASELINE
                    && $installation->status() === PartInstallationStatus::ESTIMATED
                    && $installation->partSerialSnapshot() === 'SN-1';
            }));

        $eventRepository = $this->createMock(PartLifecycleEventRepositoryInterface::class);
        $eventRepository->expects(self::never())->method('save');

        $revisionRepository = $this->createMock(PartNumberRevisionRepositoryInterface::class);
        $revisionRepository->expects(self::never())->method('findById');

        $stockRepository = $this->createMock(SerializedStockRepositoryInterface::class);
        $stockRepository->expects(self::never())->method('findById');

        $idGenerator = $this->createMock(IdGeneratorInterface::class);
        $idGenerator->method('generate')->willReturn(self::INSTALL_ID);

        $transactionManager = $this->createMock(TransactionManagerInterface::class);
        $transactionManager->expects(self::once())->method('begin');
        $transactionManager->expects(self::once())->method('commit');
        $transactionManager->expects(self::never())->method('rollback');

        $handler = new RegisterTerminalPartBaselineHandler(
            $partRepository,
            $installationRepository,
            $eventRepository,
            $revisionRepository,
            $stockRepository,
            $terminalRepository,
            $idGenerator,
            $transactionManager,
        );

        $ids = $handler(new RegisterTerminalPartBaselineCommand(
            terminalAssignmentId: self::TERMINAL_ID,
            actorId: self::ACTOR_ID,
            items: [new TerminalBaselineItem(
                partInstanceId: null,
                partNumberSnapshot: 'PN-1',
                partSerialSnapshot: 'SN-1',
                modulePath: 'dispenser',
                positionCode: 'A',
                source: null,
                status: null,
            )],
        ));

        self::assertCount(1, $ids);
        self::assertSame(self::INSTALL_ID, (string) $ids[0]);
    }
}
