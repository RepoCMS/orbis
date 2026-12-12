<?php

declare(strict_types=1);

namespace App\Inventory\Application\Query\ListProducts;

use App\Inventory\Application\Query\Response\ProductCatalogItemResponse;
use App\Shared\Application\Query\PaginatedResult;
use Doctrine\DBAL\Connection;

final readonly class ListProductsPageHandler
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    /** @return PaginatedResult<ProductCatalogItemResponse> */
    public function __invoke(ListProductsPageQuery $query): PaginatedResult
    {
        $page    = max(1, $query->page);
        $perPage = max(1, min(100, $query->perPage));
        $offset  = ($page - 1) * $perPage;

        [$fromWhere, $params] = $this->buildFromAndWhere($query);

        $total = (int) $this->connection->fetchOne(
            'SELECT COUNT(*) ' . $fromWhere,
            $params,
        );

        $rows = $this->connection->fetchAllAssociative(
            'SELECT
                p.id,
                p.code,
                p.name,
                p.description,
                p.tracking_type,
                p.last_purchase_price,
                COALESCE(ss.qty, 0) AS serialized_stock,
                COALESCE(ns.qty, 0) AS nonserialized_stock,
                COALESCE(ss.qty, 0) + COALESCE(ns.qty, 0) AS total_stock
             ' . $fromWhere . '
             ORDER BY p.name ASC
             LIMIT ' . $perPage . ' OFFSET ' . $offset,
            $params,
        );

        return new PaginatedResult(
            items: array_map(
                static fn (array $row) => ProductCatalogItemResponse::fromRow($row),
                $rows,
            ),
            total: $total,
            page: $page,
            perPage: $perPage,
        );
    }

    /** @return array{string, array<string, mixed>} */
    private function buildFromAndWhere(ListProductsPageQuery $query): array
    {
        $fromWhere = '
            FROM products p
            LEFT JOIN (
                SELECT product_id, COUNT(*) AS qty
                FROM serialized_stock
                WHERE deleted_at IS NULL
                GROUP BY product_id
            ) ss ON ss.product_id = p.id
            LEFT JOIN (
                SELECT product_id, SUM(quantity) AS qty
                FROM nonserialized_stock
                WHERE deleted_at IS NULL AND quantity > 0
                GROUP BY product_id
            ) ns ON ns.product_id = p.id
            WHERE p.deleted_at IS NULL';

        $params = [];

        if ($query->search !== null && $query->search !== '') {
            $fromWhere .= ' AND (p.code LIKE :search OR p.name LIKE :search OR p.description LIKE :search)';
            $params['search'] = '%' . $query->search . '%';
        }

        if ($query->trackingType !== null && $query->trackingType !== '') {
            $fromWhere .= ' AND p.tracking_type = :trackingType';
            $params['trackingType'] = $query->trackingType;
        }

        if ($query->stock === 'without') {
            $fromWhere .= ' AND COALESCE(ss.qty, 0) + COALESCE(ns.qty, 0) = 0';
        } elseif ($query->stock === 'with') {
            $fromWhere .= ' AND COALESCE(ss.qty, 0) + COALESCE(ns.qty, 0) > 0';
        }

        return [$fromWhere, $params];
    }
}
