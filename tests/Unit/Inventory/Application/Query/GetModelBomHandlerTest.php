<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Application\Query;

use App\Inventory\Application\Query\GetModelBom\GetModelBomHandler;
use App\Inventory\Application\Query\GetModelBom\GetModelBomQuery;
use App\Inventory\Domain\Entities\ModelBomLine;
use App\Inventory\Domain\Enums\BomScopeType;
use App\Inventory\Domain\Enums\BomSource;
use App\Inventory\Domain\Repositories\ModelBomLineRepositoryInterface;
use App\Inventory\Domain\Repositories\ProductRepositoryInterface;
use App\Inventory\Domain\ValueObjects\ModelBomLineIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class GetModelBomHandlerTest extends TestCase
{
    private const MODEL_ID = '01HZ0000000000000000000600';

    public function testHigherScopeWinsForSamePosition(): void
    {
        $generic = $this->line(
            id: '01HZ0000000000000000000601',
            scope: BomScopeType::GENERIC,
            productId: '01HZ0000000000000000000610',
        );
        $model = $this->line(
            id: '01HZ0000000000000000000602',
            scope: BomScopeType::MODEL,
            productId: '01HZ0000000000000000000611',
        );

        $bomRepository = $this->createMock(ModelBomLineRepositoryInterface::class);
        $bomRepository->method('findEffective')->willReturn([$generic, $model]);

        $productRepository = $this->createMock(ProductRepositoryInterface::class);
        $productRepository->method('findById')->willReturn(null);

        $response = (new GetModelBomHandler($bomRepository, $productRepository))(
            new GetModelBomQuery(atmModelId: self::MODEL_ID),
        );

        self::assertCount(1, $response->lines);
        self::assertSame('01HZ0000000000000000000602', $response->lines[0]->id);
        self::assertSame('model', $response->lines[0]->scopeType);
    }

    private function line(string $id, BomScopeType $scope, string $productId): ModelBomLine
    {
        return ModelBomLine::register(
            id: new ModelBomLineIdValueObject($id),
            scopeType: $scope,
            partProductId: new ProductIdValueObject($productId),
            quantity: 1,
            effectiveFrom: new DateTimeImmutable('2026-01-01'),
            source: BomSource::MANUAL,
            sourceVersion: 'v1',
            modulePath: 'dispenser',
            positionCode: 'A',
            atmModelId: $scope === BomScopeType::MODEL ? self::MODEL_ID : null,
        );
    }
}
