<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Application\Query;

use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Inventory\Application\Query\GetPartsDueForReplacement\GetPartsDueForReplacementHandler;
use App\Inventory\Application\Query\GetPartsDueForReplacement\GetPartsDueForReplacementQuery;
use App\Inventory\Domain\Entities\PartInstallation;
use App\Inventory\Domain\Entities\PartInstance;
use App\Inventory\Domain\Enums\CommercialCondition;
use App\Inventory\Domain\Enums\PartCondition;
use App\Inventory\Domain\Enums\PartInstallationSource;
use App\Inventory\Domain\Enums\PartInstallationStatus;
use App\Inventory\Domain\Repositories\PartInstallationRepositoryInterface;
use App\Inventory\Domain\Repositories\PartInstanceRepositoryInterface;
use App\Inventory\Domain\ValueObjects\PartInstallationIdValueObject;
use App\Inventory\Domain\ValueObjects\PartInstanceIdValueObject;
use App\Inventory\Domain\ValueObjects\PartNumberRevisionIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class GetPartsDueForReplacementHandlerTest extends TestCase
{
    private const PART_ID     = '01HZ0000000000000000000300';
    private const PRODUCT_ID  = '01HZ0000000000000000000301';
    private const REVISION_ID = '01HZ0000000000000000000302';
    private const USER_ID     = '01HZ0000000000000000000303';

    public function testReturnsPartsDueByReconditionLimit(): void
    {
        $handler = $this->handler($this->part(5));
        $result = ($handler)(new GetPartsDueForReplacementQuery());

        self::assertCount(1, $result);
        self::assertSame('recondition_limit', $result[0]->dueReason);
        self::assertSame(30, $result[0]->fieldDays);
    }

    public function testFiltersByMinFieldDays(): void
    {
        $handler = $this->handler($this->part(5));

        self::assertCount(1, ($handler)(new GetPartsDueForReplacementQuery(minFieldDays: 10)));
        self::assertCount(0, ($handler)(new GetPartsDueForReplacementQuery(minFieldDays: 60)));
    }

    public function testCapsLimit(): void
    {
        $handler = $this->handler($this->part(5));
        $result = ($handler)(new GetPartsDueForReplacementQuery(limit: 0));

        self::assertCount(1, $result);
    }

    private function part(int $reconditionCount): PartInstance
    {
        return PartInstance::register(
            new PartInstanceIdValueObject(self::PART_ID),
            new ProductIdValueObject(self::PRODUCT_ID),
            'SER-003',
            new PartNumberRevisionIdValueObject(self::REVISION_ID),
            PartCondition::REPAIRED,
            CommercialCondition::USED,
            reconditionCount: $reconditionCount,
            maxReconditionSnapshot: 5,
        );
    }

    private function handler(PartInstance $part): GetPartsDueForReplacementHandler
    {
        $partRepository = $this->createMock(PartInstanceRepositoryInterface::class);
        $partRepository->method('findDueForReplacement')->willReturn([$part]);

        $installation = PartInstallation::open(
            new PartInstallationIdValueObject('01HZ0000000000000000000304'),
            new PartInstanceIdValueObject(self::PART_ID),
            '01HZ0000000000000000000305',
            null,
            'module.dispenser',
            null,
            null,
            null,
            null,
            PartInstallationSource::TICKET,
            PartInstallationStatus::CONFIRMED,
            new UserIdValueObject(self::USER_ID),
            new DateTimeImmutable('-30 days'),
        );

        $installationRepository = $this->createMock(PartInstallationRepositoryInterface::class);
        $installationRepository->method('findByPartInstance')->willReturn([$installation]);

        return new GetPartsDueForReplacementHandler($partRepository, $installationRepository);
    }
}
