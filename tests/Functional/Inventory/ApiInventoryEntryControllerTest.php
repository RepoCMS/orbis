<?php

declare(strict_types=1);

namespace App\Tests\Functional\Inventory;

use App\Identity\Domain\Entities\Permission;
use App\Identity\Domain\Entities\Role;
use App\Identity\Domain\Entities\User;
use App\Identity\Domain\Repositories\PermissionRepositoryInterface;
use App\Identity\Domain\Repositories\RoleRepositoryInterface;
use App\Identity\Domain\Repositories\UserRepositoryInterface;
use App\Identity\Domain\ValueObjects\HashedPasswordValueObject;
use App\Identity\Domain\ValueObjects\PermissionIdValueObject;
use App\Identity\Domain\ValueObjects\PermissionKeyValueObject;
use App\Identity\Domain\ValueObjects\RoleIdValueObject;
use App\Identity\Domain\ValueObjects\RoleNameValueObject;
use App\Identity\Domain\ValueObjects\RoleSlugValueObject;
use App\Identity\Domain\ValueObjects\UserIdValueObject;
use App\Identity\Domain\ValueObjects\UsernameValueObject;
use App\Identity\Infrastructure\Security\SymfonySecurityUser;
use App\Inventory\Domain\Entities\Location;
use App\Inventory\Domain\Entities\Product;
use App\Inventory\Domain\Entities\PurchaseOrder;
use App\Inventory\Domain\Entities\PurchaseOrderItem;
use App\Inventory\Domain\Enums\LocationType;
use App\Inventory\Domain\Enums\ProductTrackingType;
use App\Inventory\Domain\Repositories\LocationRepositoryInterface;
use App\Inventory\Domain\Repositories\ProductRepositoryInterface;
use App\Inventory\Domain\Repositories\PurchaseOrderItemRepositoryInterface;
use App\Inventory\Domain\Repositories\PurchaseOrderRepositoryInterface;
use App\Inventory\Domain\ValueObjects\LocationIdValueObject;
use App\Inventory\Domain\ValueObjects\LocationNameValueObject;
use App\Inventory\Domain\ValueObjects\ProductCodeAssignedBySupplierValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductNameValueObject;
use App\Inventory\Domain\ValueObjects\PurchaseOrderIdValueObject;
use App\Inventory\Domain\ValueObjects\PurchaseOrderItemIdValueObject;
use App\Tests\Functional\FunctionalTestCase;
use Doctrine\DBAL\Connection;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Ulid;

#[Group('functional')]
#[Group('functional-inventory')]
final class ApiInventoryEntryControllerTest extends FunctionalTestCase
{
    private const API = '/api/v1/inventory/entries';

    private KernelBrowser $client;

    private Connection $connection;

    private string $token;

    private string $suffix;

    private string $userId;

    private string $roleId;

    /** @var string[] */
    private array $createdPermissionIds = [];

    /** @var string[] */
    private array $productIds = [];

    /** @var string[] */
    private array $locationIds = [];

    /** @var string[] */
    private array $purchaseOrderIds = [];

    protected function setUp(): void
    {
        $this->client     = static::createClient();
        $container        = static::getContainer();
        $this->connection = $container->get(Connection::class);
        $this->suffix     = bin2hex(random_bytes(5));

        $permissionRepository = $container->get(PermissionRepositoryInterface::class);
        $roleRepository       = $container->get(RoleRepositoryInterface::class);
        $userRepository       = $container->get(UserRepositoryInterface::class);

        $permissionIds = [];

        foreach (['inventory.view', 'inventory.create', 'inventory.update'] as $key) {
            $permission = $permissionRepository->findByKey(new PermissionKeyValueObject($key));

            if ($permission === null) {
                $permission = Permission::define(
                    new PermissionIdValueObject($this->ulid()),
                    new PermissionKeyValueObject($key),
                    $key,
                );
                $permissionRepository->save($permission);
                $this->createdPermissionIds[] = (string) $permission->id();
            }

            $permissionIds[] = $permission->id();
        }

        $role = Role::create(
            new RoleIdValueObject($this->ulid()),
            new RoleNameValueObject('ITest Inventory ' . $this->suffix),
            new RoleSlugValueObject('itest-inventory-' . $this->suffix),
            $permissionIds,
        );
        $roleRepository->save($role);
        $this->roleId = (string) $role->id();

        $user = User::register(
            new UserIdValueObject($this->ulid()),
            new UsernameValueObject('itest' . $this->suffix),
            new HashedPasswordValueObject('$2y$10$hashedpassword'),
            $role->id(),
        );
        $user->activate();
        $userRepository->save($user);
        $this->userId = (string) $user->id();

        $jwtManager  = $container->get(JWTTokenManagerInterface::class);
        $this->token = $jwtManager->create(new SymfonySecurityUser($user));

        $this->client->setServerParameter('HTTP_AUTHORIZATION', 'Bearer ' . $this->token);
        $this->client->setServerParameter('HTTP_ACCEPT', 'application/json');

        $this->createProduct('NONSER-' . $this->suffix, ProductTrackingType::NON_SERIALIZED);
        $this->createProduct('SER-' . $this->suffix, ProductTrackingType::SERIALIZED);
        $this->createLocation('ITest Warehouse ' . $this->suffix);
    }

    protected function tearDown(): void
    {
        if (!isset($this->connection)) {
            parent::tearDown();

            return;
        }

        $productIds = $this->productIds;
        $locationIds = $this->locationIds;

        foreach ($productIds as $productId) {
            $this->connection->delete('stock_movements', ['product_id' => $productId]);
            $this->connection->delete('serialized_stock', ['product_id' => $productId]);
            $this->connection->delete('nonserialized_stock', ['product_id' => $productId]);
        }

        $entryIds = $this->connection->fetchFirstColumn(
            'SELECT id FROM inventory_entries WHERE created_by = ?',
            [$this->userId],
        );

        foreach ($entryIds as $entryId) {
            $this->connection->delete('inventory_entry_items', ['entry_id' => $entryId]);
        }

        $this->connection->delete('inventory_entries', ['created_by' => $this->userId]);

        $purchaseOrderIds = $this->connection->fetchFirstColumn(
            'SELECT id FROM purchase_orders WHERE created_by = ?',
            [$this->userId],
        );

        foreach ($purchaseOrderIds as $purchaseOrderId) {
            $this->connection->delete('purchase_order_items', ['purchase_order_id' => $purchaseOrderId]);
        }

        $this->connection->delete('purchase_orders', ['created_by' => $this->userId]);

        foreach ($productIds as $productId) {
            $this->connection->delete('products', ['id' => $productId]);
        }

        foreach ($locationIds as $locationId) {
            $this->connection->delete('stock_locations', ['id' => $locationId]);
        }

        $this->connection->delete('role_permissions', ['role_id' => $this->roleId]);
        $this->connection->delete('identity_users', ['id' => $this->userId]);
        $this->connection->delete('identity_roles', ['id' => $this->roleId]);

        foreach ($this->createdPermissionIds as $permissionId) {
            $this->connection->delete('identity_permissions', ['id' => $permissionId]);
        }

        parent::tearDown();
    }

    public function testCreateEntryWithoutSourceTypeReturns422(): void
    {
        $response = $this->createEntry([
            'reference' => 'ITEST-' . $this->suffix . '-NO-SOURCE',
        ]);

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
    }

    public function testCreateFoundEntryWithoutOriginReferenceReturns422(): void
    {
        $response = $this->createEntry([
            'reference'  => 'ITEST-' . $this->suffix . '-NO-ORIGIN',
            'sourceType' => 'found',
        ]);

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
    }

    public function testCreateFoundEntryReturns201AndCanBeShown(): void
    {
        $entryId = $this->createFoundEntry();

        $response = $this->api('GET', self::API . '/' . $entryId);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        $data = $this->decodeJsonResponse($response);

        self::assertSame($entryId, $data['data']['entry']['id']);
        self::assertSame('found', $data['data']['entry']['sourceType']);
        self::assertSame('draft', $data['data']['entry']['status']);
        self::assertSame([], $data['data']['items']);
    }

    public function testCreateDuplicateReferenceReturns409(): void
    {
        $reference = 'ITEST-' . $this->suffix . '-DUP';
        $this->createFoundEntry($reference);

        $response = $this->createEntry([
            'reference'       => $reference,
            'sourceType'      => 'found',
            'originReference' => 'Duplicada',
        ]);

        self::assertSame(Response::HTTP_CONFLICT, $response->getStatusCode());
    }

    public function testShowUnknownEntryReturns404(): void
    {
        $response = $this->api('GET', self::API . '/' . $this->ulid());

        self::assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
    }

    public function testCreatePurchaseOrderEntryWithUnknownPurchaseOrderReturns404(): void
    {
        $response = $this->createEntry([
            'reference'       => 'ITEST-' . $this->suffix . '-PO-MISSING',
            'sourceType'      => 'purchase_order',
            'purchaseOrderId' => $this->ulid(),
        ]);

        self::assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
    }

    public function testAddItemWithUnknownProductReturns404(): void
    {
        $entryId = $this->createFoundEntry();

        $response = $this->addItem($entryId, [
            'productId'  => $this->ulid(),
            'locationId' => $this->locationIds[0],
            'quantity'   => 1,
        ]);

        self::assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
    }

    public function testAddItemWithInvalidQuantityReturns422(): void
    {
        $entryId = $this->createFoundEntry();

        $response = $this->addItem($entryId, [
            'productId'  => $this->productIds[0],
            'locationId' => $this->locationIds[0],
            'quantity'   => 0,
        ]);

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
    }

    public function testAddSerializedItemsInBulkAndConfirmCreatesStockAndMovements(): void
    {
        $entryId = $this->createFoundEntry();
        $serials = [];

        for ($i = 1; $i <= 8; ++$i) {
            $serials[] = 'ITEST-SN-' . $this->suffix . '-' . $i;
        }

        $response = $this->addItem($entryId, [
            'productId'     => $this->productIds[1],
            'locationId'    => $this->locationIds[0],
            'serialNumbers' => $serials,
        ]);

        self::assertSame(Response::HTTP_CREATED, $response->getStatusCode());
        $data = $this->decodeJsonResponse($response);
        self::assertCount(8, $data['data']['itemIds']);

        $confirm = $this->api('POST', self::API . '/' . $entryId . '/confirm');
        self::assertSame(Response::HTTP_OK, $confirm->getStatusCode());

        $stockCount = (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM serialized_stock WHERE product_id = ?',
            [$this->productIds[1]],
        );

        $movementCount = (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM stock_movements WHERE product_id = ? AND source_entry_item_id IS NOT NULL',
            [$this->productIds[1]],
        );

        self::assertSame(8, $stockCount);
        self::assertSame(8, $movementCount);
    }

    public function testDuplicateSerialInRequestReturns422(): void
    {
        $entryId = $this->createFoundEntry();
        $serial  = 'ITEST-SN-DUP-' . $this->suffix;

        $response = $this->addItem($entryId, [
            'productId'     => $this->productIds[1],
            'locationId'    => $this->locationIds[0],
            'serialNumbers' => [$serial, $serial],
        ]);

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
    }

    public function testSerialAlreadyInStockReturns409(): void
    {
        $serial  = 'ITEST-SN-STOCK-' . $this->suffix;
        $entryId = $this->createFoundEntry();

        $this->addItem($entryId, [
            'productId'     => $this->productIds[1],
            'locationId'    => $this->locationIds[0],
            'serialNumbers' => [$serial],
        ]);
        $this->api('POST', self::API . '/' . $entryId . '/confirm');

        $secondEntryId = $this->createFoundEntry('ITEST-' . $this->suffix . '-SECOND');

        $response = $this->addItem($secondEntryId, [
            'productId'     => $this->productIds[1],
            'locationId'    => $this->locationIds[0],
            'serialNumbers' => [$serial],
        ]);

        self::assertSame(Response::HTTP_CONFLICT, $response->getStatusCode());
    }

    public function testConfirmEmptyEntryReturns422(): void
    {
        $entryId = $this->createFoundEntry();

        $response = $this->api('POST', self::API . '/' . $entryId . '/confirm');

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
    }

    public function testConfirmConfirmedEntryReturns422(): void
    {
        $entryId = $this->createFoundEntry();
        $this->addItem($entryId, [
            'productId'  => $this->productIds[0],
            'locationId' => $this->locationIds[0],
            'quantity'   => 2,
        ]);
        $this->api('POST', self::API . '/' . $entryId . '/confirm');

        $response = $this->addItem($entryId, [
            'productId'  => $this->productIds[0],
            'locationId' => $this->locationIds[0],
            'quantity'   => 1,
        ]);

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
    }

    public function testPurchaseOrderEntryConfirmUpdatesStatusToPartial(): void
    {
        [$purchaseOrderId, $purchaseOrderItemId] = $this->createPurchaseOrder(10);
        $entryId = $this->createPurchaseOrderEntry($purchaseOrderId);

        $response = $this->addItem($entryId, [
            'productId'           => $this->productIds[0],
            'locationId'          => $this->locationIds[0],
            'quantity'            => 3,
            'purchaseOrderItemId' => $purchaseOrderItemId,
        ]);
        self::assertSame(Response::HTTP_CREATED, $response->getStatusCode());

        $confirm = $this->api('POST', self::API . '/' . $entryId . '/confirm');
        self::assertSame(Response::HTTP_OK, $confirm->getStatusCode());

        self::assertSame('partial', $this->connection->fetchOne(
            'SELECT status FROM purchase_orders WHERE id = ?',
            [$purchaseOrderId],
        ));
    }

    public function testPurchaseOrderEntryConfirmUpdatesStatusToCompleted(): void
    {
        [$purchaseOrderId, $purchaseOrderItemId] = $this->createPurchaseOrder(4);
        $entryId = $this->createPurchaseOrderEntry($purchaseOrderId);

        $this->addItem($entryId, [
            'productId'           => $this->productIds[0],
            'locationId'          => $this->locationIds[0],
            'quantity'            => 4,
            'purchaseOrderItemId' => $purchaseOrderItemId,
        ]);

        $confirm = $this->api('POST', self::API . '/' . $entryId . '/confirm');
        self::assertSame(Response::HTTP_OK, $confirm->getStatusCode());

        self::assertSame('completed', $this->connection->fetchOne(
            'SELECT status FROM purchase_orders WHERE id = ?',
            [$purchaseOrderId],
        ));
    }

    public function testAddItemFromAnotherPurchaseOrderReturns422(): void
    {
        [$purchaseOrderId] = $this->createPurchaseOrder(5);
        [, $otherItemId]   = $this->createPurchaseOrder(5);

        $entryId = $this->createPurchaseOrderEntry($purchaseOrderId);

        $response = $this->addItem($entryId, [
            'productId'           => $this->productIds[0],
            'locationId'          => $this->locationIds[0],
            'quantity'            => 1,
            'purchaseOrderItemId' => $otherItemId,
        ]);

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
    }

    public function testAddPurchaseOrderItemToNonPurchaseOrderEntryReturns422(): void
    {
        [, $purchaseOrderItemId] = $this->createPurchaseOrder(5);
        $entryId = $this->createFoundEntry();

        $response = $this->addItem($entryId, [
            'productId'           => $this->productIds[0],
            'locationId'          => $this->locationIds[0],
            'quantity'            => 1,
            'purchaseOrderItemId' => $purchaseOrderItemId,
        ]);

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
    }

    public function testAddQuantityExceedingPendingReturns422(): void
    {
        [$purchaseOrderId, $purchaseOrderItemId] = $this->createPurchaseOrder(3);
        $entryId = $this->createPurchaseOrderEntry($purchaseOrderId);

        $response = $this->addItem($entryId, [
            'productId'           => $this->productIds[0],
            'locationId'          => $this->locationIds[0],
            'quantity'            => 4,
            'purchaseOrderItemId' => $purchaseOrderItemId,
        ]);

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
    }

    public function testAddItemPersistsConditionAndNotes(): void
    {
        $entryId = $this->createFoundEntry();

        $response = $this->addItem($entryId, [
            'productId'  => $this->productIds[0],
            'locationId' => $this->locationIds[0],
            'quantity'   => 1,
            'condition'  => 'damaged',
            'notes'      => 'Empaque roto',
        ]);

        self::assertSame(Response::HTTP_CREATED, $response->getStatusCode(), (string) $response->getContent());

        $show = $this->decodeJsonResponse($this->api('GET', self::API . '/' . $entryId));
        self::assertSame('damaged', $show['data']['items'][0]['condition']);
        self::assertSame('Empaque roto', $show['data']['items'][0]['notes']);
    }

    public function testAddItemRejectsInvalidCondition(): void
    {
        $entryId = $this->createFoundEntry();

        $response = $this->addItem($entryId, [
            'productId'  => $this->productIds[0],
            'locationId' => $this->locationIds[0],
            'quantity'   => 1,
            'condition'  => 'broken',
        ]);

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
    }
    public function testTotalCostZeroIsPreserved(): void
    {
        $response = $this->createEntry([
            'reference'       => 'ITEST-' . $this->suffix . '-ZERO',
            'sourceType'      => 'found',
            'originReference' => 'Costo cero',
            'totalCost'       => '0',
        ]);
        self::assertSame(Response::HTTP_CREATED, $response->getStatusCode());
        $entryId = $this->decodeJsonResponse($response)['data']['id'];

        $add = $this->addItem($entryId, [
            'productId'  => $this->productIds[0],
            'locationId' => $this->locationIds[0],
            'quantity'   => 1,
            'unitCost'   => '0',
        ]);
        self::assertSame(Response::HTTP_CREATED, $add->getStatusCode());

        $show = $this->decodeJsonResponse($this->api('GET', self::API . '/' . $entryId));
        self::assertSame('0.00', $show['data']['entry']['totalCost']);
        self::assertSame('0.00', $show['data']['items'][0]['unitCost']);
    }

    public function testListRejectsInvalidSourceType(): void
    {
        $response = $this->api('GET', self::API . '?sourceType=invalid');

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
    }

    public function testCancelDraftEntry(): void
    {
        $entryId = $this->createFoundEntry();

        $response = $this->api('POST', self::API . '/' . $entryId . '/cancel');

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame('cancelled', $this->connection->fetchOne(
            'SELECT status FROM inventory_entries WHERE id = ?',
            [$entryId],
        ));
    }

    private function createFoundEntry(?string $reference = null): string
    {
        $response = $this->createEntry([
            'reference'       => $reference ?? 'ITEST-' . $this->suffix . '-FOUND-' . bin2hex(random_bytes(3)),
            'sourceType'      => 'found',
            'originReference' => 'Hallazgo de prueba',
        ]);

        self::assertSame(Response::HTTP_CREATED, $response->getStatusCode(), (string) $response->getContent());

        return $this->decodeJsonResponse($response)['data']['id'];
    }

    private function createPurchaseOrderEntry(string $purchaseOrderId): string
    {
        $response = $this->createEntry([
            'reference'       => 'ITEST-' . $this->suffix . '-PO-' . bin2hex(random_bytes(3)),
            'sourceType'      => 'purchase_order',
            'purchaseOrderId' => $purchaseOrderId,
        ]);

        self::assertSame(Response::HTTP_CREATED, $response->getStatusCode(), (string) $response->getContent());

        return $this->decodeJsonResponse($response)['data']['id'];
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function createEntry(array $payload): Response
    {
        return $this->api('POST', self::API, $payload);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function addItem(string $entryId, array $payload): Response
    {
        return $this->api('POST', self::API . '/' . $entryId . '/items', $payload);
    }

    /**
     * @param array<string, mixed>|null $payload
     */
    private function api(string $method, string $uri, ?array $payload = null): Response
    {
        return $this->jsonRequest($this->client, $method, $uri, $payload);
    }

    private function createProduct(string $code, ProductTrackingType $trackingType): string
    {
        $product = Product::add(
            new ProductIdValueObject($this->ulid()),
            new ProductCodeAssignedBySupplierValueObject($code),
            new ProductNameValueObject('ITest Product ' . $code),
            'Producto de prueba funcional',
            $trackingType,
        );

        static::getContainer()->get(ProductRepositoryInterface::class)->save($product);
        $this->productIds[] = (string) $product->id();

        return (string) $product->id();
    }

    private function createLocation(string $name): string
    {
        $location = Location::create(
            new LocationIdValueObject($this->ulid()),
            new LocationNameValueObject($name),
            'Ciudad',
            'Dirección de prueba',
            LocationType::WAREHOUSE,
        );

        static::getContainer()->get(LocationRepositoryInterface::class)->save($location);
        $this->locationIds[] = (string) $location->id();

        return (string) $location->id();
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function createPurchaseOrder(int $quantity): array
    {
        $purchaseOrder = PurchaseOrder::create(
            new PurchaseOrderIdValueObject($this->ulid()),
            'ITEST-PO-' . $this->suffix . '-' . bin2hex(random_bytes(3)),
            null,
            new UserIdValueObject($this->userId),
        );

        static::getContainer()->get(PurchaseOrderRepositoryInterface::class)->save($purchaseOrder);

        $item = PurchaseOrderItem::create(
            new PurchaseOrderItemIdValueObject($this->ulid()),
            $purchaseOrder->id(),
            new ProductIdValueObject($this->productIds[0]),
            $quantity,
        );

        static::getContainer()->get(PurchaseOrderItemRepositoryInterface::class)->save($item);
        $this->purchaseOrderIds[] = (string) $purchaseOrder->id();

        return [(string) $purchaseOrder->id(), (string) $item->id()];
    }

    private function ulid(): string
    {
        return (string) new Ulid();
    }
}
