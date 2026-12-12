<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inventory\Application\Query;

use App\Inventory\Application\Query\GetTerminalBom\GetTerminalBomHandler;
use App\Inventory\Application\Query\GetTerminalBom\GetTerminalBomQuery;
use App\Inventory\Domain\Entities\ModelBomLine;
use App\Inventory\Domain\Enums\BomScopeType;
use App\Inventory\Domain\Enums\BomSource;
use App\Inventory\Domain\Repositories\ModelBomLineRepositoryInterface;
use App\Inventory\Domain\Repositories\PartInstallationRepositoryInterface;
use App\Inventory\Domain\Repositories\ProductRepositoryInterface;
use App\Inventory\Domain\ValueObjects\ModelBomLineIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class GetTerminalBomHandlerTest extends TestCase
{
    private const TERMINAL_ID = '01HZ0000000000000000000700';

    public function testHigherScopeWinsForSamePosition(): void
    {
        $generic = $this->line('01HZ0000000000000000000701', BomScopeType::GENERIC, '01HZ0000000000000000000710');
        $model = $this->line('01HZ0000000000000000000702', BomScopeType::MODULE_TYPE, '01HZ0000000000000000000711');

        $bomRepository = $this->createMock(ModelBomLineRepositoryInterface::class);
        $bomRepository->method('findEffective')->willReturn([$generic, $model]);

        $installationRepository = $this->createMock(PartInstallationRepositoryInterface::class);
        $installationRepository->method('findByTerminalAssignment')->willReturn([]);

        $productRepository = $this->createMock(ProductRepositoryInterface::class);
        $productRepository->method('findById')->willReturn(null);

        $response = (new GetTerminalBomHandler(
            $bomRepository,
            $installationRepository,
            $productRepository,
        ))(new GetTerminalBomQuery(terminalAssignmentId: self::TERMINAL_ID));

        self::assertCount(1, $response->positions);
        self::assertSame('01HZ0000000000000000000711', $response->positions[0]->partProductId);
        self::assertSame('missing', $response->positions[0]->status);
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
            moduleType: $scope === BomScopeType::MODULE_TYPE ? 'dispenser' : null,
        );
    }
}
