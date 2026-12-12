<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Application\Query;

use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Inventory\Application\Query\GetPartLifecycle\GetPartLifecycleHandler;
use App\Inventory\Application\Query\GetPartLifecycle\GetPartLifecycleQuery;
use App\Inventory\Application\Query\Response\PartCommercialResponse;
use App\Inventory\Application\Query\Response\PartLifecycleResponse;
use App\Inventory\Domain\Entities\PartInstallation;
use App\Inventory\Domain\Entities\PartInstance;
use App\Inventory\Domain\Entities\Product;
use App\Inventory\Domain\Enums\CommercialCondition;
use App\Inventory\Domain\Enums\PartCondition;
use App\Inventory\Domain\Enums\PartInstallationSource;
use App\Inventory\Domain\Enums\PartInstallationStatus;
use App\Inventory\Domain\Enums\ProductTrackingType;
use App\Inventory\Domain\Repositories\PartInstallationRepositoryInterface;
use App\Inventory\Domain\Repositories\PartInstanceRepositoryInterface;
use App\Inventory\Domain\Repositories\PartLifecycleEventRepositoryInterface;
use App\Inventory\Domain\Repositories\PartNumberRevisionRepositoryInterface;
use App\Inventory\Domain\Repositories\PartReturnRepositoryInterface;
use App\Inventory\Domain\Repositories\ProductRepositoryInterface;
use App\Inventory\Domain\Repositories\RepairRepositoryInterface;
use App\Inventory\Domain\Repositories\TransformationRepositoryInterface;
use App\Inventory\Domain\ValueObjects\PartInstallationIdValueObject;
use App\Inventory\Domain\ValueObjects\PartInstanceIdValueObject;
use App\Inventory\Domain\ValueObjects\PartNumberRevisionIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductCodeAssignedBySupplierValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductNameValueObject;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class GetPartLifecycleHandlerTest extends TestCase
{
    private const PART_ID     = '01HZ0000000000000000000200';
    private const PRODUCT_ID  = '01HZ0000000000000000000201';
    private const REVISION_ID = '01HZ0000000000000000000202';
    private const USER_ID     = '01HZ0000000000000000000203';

    public function testReturnsStaffLifecycleWithFieldDays(): void
    {
        $part = $this->part();
        $installation = PartInstallation::open(
            new PartInstallationIdValueObject('01HZ0000000000000000000204'),
            new PartInstanceIdValueObject(self::PART_ID),
            '01HZ0000000000000000000205',
            null,
            'module.dispenser',
            null,
            null,
            null,
            null,
            PartInstallationSource::TICKET,
            PartInstallationStatus::CONFIRMED,
            new UserIdValueObject(self::USER_ID),
            new DateTimeImmutable('-10 days'),
        );

        $handler = $this->handler($part, $installation);
        $response = ($handler)(new GetPartLifecycleQuery(self::PART_ID));

        self::assertInstanceOf(PartLifecycleResponse::class, $response);
        self::assertSame(self::PART_ID, $response->part->id);
        self::assertSame(10, $response->fieldDays);
        self::assertCount(1, $response->installations);
    }

    public function testCommercialViewOnlyExposesCommercialFields(): void
    {
        $handler = $this->handler($this->part());
        $response = ($handler)(new GetPartLifecycleQuery(self::PART_ID, commercialOnly: true));

        self::assertInstanceOf(PartCommercialResponse::class, $response);
        self::assertSame(self::PART_ID, $response->partInstanceId);
        self::assertSame('SKU-001', $response->sku);
        self::assertSame('Dispensador', $response->description);
        self::assertSame('new', $response->conditionCommercial);
    }

    private function part(): PartInstance
    {
        return PartInstance::register(
            new PartInstanceIdValueObject(self::PART_ID),
            new ProductIdValueObject(self::PRODUCT_ID),
            'SER-002',
            new PartNumberRevisionIdValueObject(self::REVISION_ID),
            PartCondition::NEW,
            CommercialCondition::NEW,
        );
    }

    private function handler(PartInstance $part, ?PartInstallation $installation = null): GetPartLifecycleHandler
    {
        $partRepository = $this->createMock(PartInstanceRepositoryInterface::class);
        $partRepository->method('findById')->willReturn($part);

        $revisionRepository = $this->createMock(PartNumberRevisionRepositoryInterface::class);
        $revisionRepository->method('findByProduct')->willReturn([]);

        $installationRepository = $this->createMock(PartInstallationRepositoryInterface::class);
        $installationRepository->method('findByPartInstance')->willReturn($installation !== null ? [$installation] : []);

        $returnRepository = $this->createMock(PartReturnRepositoryInterface::class);
        $returnRepository->method('findByPartInstance')->willReturn([]);

        $eventRepository = $this->createMock(PartLifecycleEventRepositoryInterface::class);
        $eventRepository->method('findByPartInstance')->willReturn([]);

        $repairRepository = $this->createMock(RepairRepositoryInterface::class);
        $repairRepository->method('findByPartInstance')->willReturn([]);

        $transformationRepository = $this->createMock(TransformationRepositoryInterface::class);
        $transformationRepository->method('findByPartInstance')->willReturn([]);

        $product = Product::add(
            new ProductIdValueObject(self::PRODUCT_ID),
            new ProductCodeAssignedBySupplierValueObject('SKU-001'),
            new ProductNameValueObject('Dispensador'),
            'Dispensador',
            ProductTrackingType::SERIALIZED,
        );

        $productRepository = $this->createMock(ProductRepositoryInterface::class);
        $productRepository->method('findById')->willReturn($product);

        return new GetPartLifecycleHandler(
            $partRepository,
            $revisionRepository,
            $installationRepository,
            $returnRepository,
            $eventRepository,
            $repairRepository,
            $transformationRepository,
            $productRepository,
        );
    }
}
