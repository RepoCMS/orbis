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
use App\Inventory\Domain\Entities\Supplier;
use App\Inventory\Domain\Enums\LocationType;
use App\Inventory\Domain\Enums\ProductTrackingType;
use App\Inventory\Domain\Repositories\LocationRepositoryInterface;
use App\Inventory\Domain\Repositories\ProductRepositoryInterface;
use App\Inventory\Domain\Repositories\SupplierRepositoryInterface;
use App\Inventory\Domain\ValueObjects\LocationIdValueObject;
use App\Inventory\Domain\ValueObjects\LocationNameValueObject;
use App\Inventory\Domain\ValueObjects\ProductCodeAssignedBySupplierValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductNameValueObject;
use App\Inventory\Domain\ValueObjects\SupplierIdValueObject;
use App\Tests\Functional\FunctionalTestCase;
use Doctrine\DBAL\Connection;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpFoundation\Response;

#[Group('functional')]
#[Group('functional-inventory')]
final class ApiInventoryProcurementControllerTest extends FunctionalTestCase
{
    private const API = '/api/v1/inventory';

    private KernelBrowser $client;

    private Connection $connection;

    private string $suffix;

    private string $userId;

    private string $roleId;

    private string $productId;

    /** @var string[] */
    private array $createdPermissionIds = [];

    /** @var string[] */
    private array $purchaseOrderIds = [];

    /** @var string[] */
    private array $entryIds = [];

    private ?string $supplierId = null;

    private ?string $locationId = null;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $container = static::getContainer();
        $this->connection = $container->get(Connection::class);
        $this->suffix = bin2hex(random_bytes(5));

        $permissionRepository = $container->get(PermissionRepositoryInterface::class);
        $roleRepository = $container->get(RoleRepositoryInterface::class);
        $userRepository = $container->get(UserRepositoryInterface::class);

        $permissionIds = [];

        foreach ([
            'inventory.view',
            'inventory.create',
            'inventory.manage',
            'inventory.purchase_order.create',
            'inventory.purchase_order.update',
            'inventory.cost.create',
            'inventory.cost.allocate',
            'inventory.cost.view',
        ] as $key) {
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
            new RoleNameValueObject('ITest Procurement ' . $this->suffix),
            new RoleSlugValueObject('itest-procurement-' . $this->suffix),
            $permissionIds,
        );
        $roleRepository->save($role);
        $this->roleId = (string) $role->id();

        $user = User::register(
            new UserIdValueObject($this->ulid()),
            new UsernameValueObject('pr' . $this->suffix),
            new HashedPasswordValueObject('$2y$10$hashedpassword'),
            $role->id(),
        );
        $user->activate();
        $userRepository->save($user);
        $this->userId = (string) $user->id();

        $jwtManager = $container->get(JWTTokenManagerInterface::class);
        $this->client->setServerParameter('HTTP_AUTHORIZATION', 'Bearer ' . $jwtManager->create(new SymfonySecurityUser($user)));
        $this->client->setServerParameter('HTTP_ACCEPT', 'application/json');

        $this->productId = $this->createProduct();
    }

    protected function tearDown(): void
    {
        if (!isset($this->connection)) {
            parent::tearDown();

            return;
        }

        foreach ($this->entryIds as $entryId) {
            $this->connection->delete('inventory_cost_layer_adjustments', ['cost_layer_id' => $entryId]);
            $this->connection->delete('inventory_cost_layers', ['entry_id' => $entryId]);
            $this->connection->delete('inventory_landed_costs', ['entry_id' => $entryId]);
            $this->connection->delete('inventory_entry_procurement', ['entry_id' => $entryId]);
            $this->connection->delete('inventory_entry_items', ['entry_id' => $entryId]);
            $this->connection->delete('inventory_entries', ['id' => $entryId]);
        }

        if ($this->locationId !== null) {
            $this->connection->delete('stock_locations', ['id' => $this->locationId]);
        }

        foreach ($this->purchaseOrderIds as $purchaseOrderId) {
            $this->connection->delete('purchase_order_items', ['purchase_order_id' => $purchaseOrderId]);
            $this->connection->delete('purchase_orders', ['id' => $purchaseOrderId]);
        }

        if ($this->supplierId !== null) {
            $this->connection->delete('inventory_suppliers', ['id' => $this->supplierId]);
        }

        if (isset($this->productId)) {
            $this->connection->delete('products', ['id' => $this->productId]);
        }

        $this->connection->delete('processed_commands', ['processed_by' => $this->userId]);
        $this->connection->delete('role_permissions', ['role_id' => $this->roleId]);
        $this->connection->delete('identity_users', ['id' => $this->userId]);
        $this->connection->delete('identity_roles', ['id' => $this->roleId]);

        foreach ($this->createdPermissionIds as $permissionId) {
            $this->connection->delete('identity_permissions', ['id' => $permissionId]);
        }

        parent::tearDown();
    }

    public function testSupplierCrud(): void
    {
        $code = 'SUP-' . $this->suffix;

        $create = $this->jsonRequest($this->client, 'POST', self::API . '/suppliers', [
            'code' => $code,
            'name' => 'Proveedor Funcional',
            'country' => 'EC',
            'currency' => 'USD',
        ]);

        self::assertSame(Response::HTTP_CREATED, $create->getStatusCode(), (string) $create->getContent());
        $created = $this->decodeJsonResponse($create);
        $this->supplierId = (string) $created['data']['id'];
        self::assertSame(strtoupper($code), $created['data']['code']);

        $show = $this->client->request(
            'GET',
            self::API . '/suppliers/' . $this->supplierId,
            [],
            [],
            ['HTTP_ACCEPT' => 'application/json'],
        );
        self::assertSame(Response::HTTP_OK, $this->client->getResponse()->getStatusCode());

        $update = $this->jsonRequest($this->client, 'PUT', self::API . '/suppliers/' . $this->supplierId, [
            'name' => 'Proveedor Actualizado',
            'country' => 'EC',
            'currency' => 'USD',
        ]);

        self::assertSame(Response::HTTP_OK, $update->getStatusCode(), (string) $update->getContent());
        self::assertSame('Proveedor Actualizado', $this->decodeJsonResponse($update)['data']['name']);

        $duplicate = $this->jsonRequest($this->client, 'POST', self::API . '/suppliers', [
            'code' => $code,
            'name' => 'Proveedor Duplicado',
        ]);

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $duplicate->getStatusCode());
    }

    public function testPurchaseOrderIsCreatedAsDraftAndCanBeSent(): void
    {
        $supplierId = $this->createSupplier();

        $create = $this->jsonRequest($this->client, 'POST', self::API . '/purchase-orders', [
            'reference' => 'PO-' . $this->suffix,
            'supplierId' => $supplierId,
            'currency' => 'USD',
            'items' => [
                [
                    'productId' => $this->productId,
                    'quantityOrdered' => 2,
                    'description' => 'Repuesto funcional',
                    'unitPrice' => '15.5',
                    'discount' => '1',
                    'taxRate' => '15',
                ],
            ],
        ]);

        self::assertSame(Response::HTTP_CREATED, $create->getStatusCode(), (string) $create->getContent());
        $created = $this->decodeJsonResponse($create);
        $purchaseOrderId = (string) $created['data']['id'];
        $this->purchaseOrderIds[] = $purchaseOrderId;

        self::assertSame('draft', $created['data']['status']);
        self::assertSame($supplierId, $created['data']['supplierId']);

        $show = $this->client->request(
            'GET',
            self::API . '/purchase-orders/' . $purchaseOrderId,
            [],
            [],
            ['HTTP_ACCEPT' => 'application/json'],
        );
        self::assertSame(Response::HTTP_OK, $this->client->getResponse()->getStatusCode());
        $item = $this->decodeJsonResponse($this->client->getResponse())['data']['items'][0];
        self::assertSame('15.50', $item['unitPrice']);
        self::assertSame('1.00', $item['discount']);
        self::assertSame('15.00', $item['taxRate']);
        self::assertSame('Repuesto funcional', $item['description']);
        self::assertSame('pending', $item['status']);

        $send = $this->jsonRequest($this->client, 'POST', self::API . '/purchase-orders/' . $purchaseOrderId . '/send');

        self::assertSame(Response::HTTP_OK, $send->getStatusCode(), (string) $send->getContent());
        $sent = $this->decodeJsonResponse($send);
        self::assertSame('open', $sent['data']['po']['status']);
        self::assertNotNull($sent['data']['po']['sentAt']);
    }

    public function testDraftPurchaseOrderCannotReceiveStock(): void
    {
        $supplierId = $this->createSupplier();

        $create = $this->jsonRequest($this->client, 'POST', self::API . '/purchase-orders', [
            'reference' => 'PO-' . $this->suffix,
            'supplierId' => $supplierId,
            'currency' => 'USD',
            'items' => [
                ['productId' => $this->productId, 'quantityOrdered' => 2],
            ],
        ]);

        self::assertSame(Response::HTTP_CREATED, $create->getStatusCode(), (string) $create->getContent());
        $purchaseOrderId = (string) $this->decodeJsonResponse($create)['data']['id'];
        $this->purchaseOrderIds[] = $purchaseOrderId;

        $entry = $this->jsonRequest($this->client, 'POST', self::API . '/entries', [
            'reference' => 'ENT-' . $this->suffix,
            'sourceType' => 'purchase_order',
            'purchaseOrderId' => $purchaseOrderId,
        ]);

        self::assertSame(Response::HTTP_CONFLICT, $entry->getStatusCode());
    }

    public function testEntryProcurementUpsertForPurchaseEntry(): void
    {
        $supplierId = $this->createSupplier();

        $createPo = $this->jsonRequest($this->client, 'POST', self::API . '/purchase-orders', [
            'reference' => 'PO-' . $this->suffix,
            'supplierId' => $supplierId,
            'currency' => 'USD',
            'items' => [
                ['productId' => $this->productId, 'quantityOrdered' => 2, 'unitPrice' => '15.50'],
            ],
        ]);

        self::assertSame(Response::HTTP_CREATED, $createPo->getStatusCode(), (string) $createPo->getContent());
        $purchaseOrderId = (string) $this->decodeJsonResponse($createPo)['data']['id'];
        $this->purchaseOrderIds[] = $purchaseOrderId;

        $showPo = $this->client->request(
            'GET',
            self::API . '/purchase-orders/' . $purchaseOrderId,
            [],
            [],
            ['HTTP_ACCEPT' => 'application/json'],
        );
        self::assertSame(Response::HTTP_OK, $this->client->getResponse()->getStatusCode());
        $purchaseOrderItemId = (string) $this->decodeJsonResponse($this->client->getResponse())['data']['items'][0]['id'];

        $send = $this->jsonRequest($this->client, 'POST', self::API . '/purchase-orders/' . $purchaseOrderId . '/send');
        self::assertSame(Response::HTTP_OK, $send->getStatusCode(), (string) $send->getContent());

        $createEntry = $this->jsonRequest($this->client, 'POST', self::API . '/entries', [
            'reference' => 'ENT-' . $this->suffix,
            'sourceType' => 'purchase_order',
            'purchaseOrderId' => $purchaseOrderId,
        ]);
        self::assertSame(Response::HTTP_CREATED, $createEntry->getStatusCode(), (string) $createEntry->getContent());
        $entryId = (string) $this->decodeJsonResponse($createEntry)['data']['id'];
        $this->entryIds[] = $entryId;

        $addItem = $this->jsonRequest($this->client, 'POST', self::API . '/entries/' . $entryId . '/items', [
            'productId' => $this->productId,
            'locationId' => $this->createLocation(),
            'quantity' => 2,
            'purchaseOrderItemId' => $purchaseOrderItemId,
            'unitCost' => '15.50',
        ]);
        self::assertSame(Response::HTTP_CREATED, $addItem->getStatusCode(), (string) $addItem->getContent());

        $procurement = $this->jsonRequest($this->client, 'PUT', self::API . '/entries/' . $entryId . '/procurement', [
            'supplierInvoice' => 'INV-' . $this->suffix,
            'packingList' => 'PL-' . $this->suffix,
            'currency' => 'USD',
            'exchangeRate' => '1',
            'receivedAt' => '2026-11-20',
            'evidenceIds' => ['ev-1', 'ev-2'],
        ]);

        self::assertSame(Response::HTTP_OK, $procurement->getStatusCode(), (string) $procurement->getContent());
        $data = $this->decodeJsonResponse($procurement)['data'];
        self::assertSame($entryId, $data['entryId']);
        self::assertSame('INV-' . $this->suffix, $data['supplierInvoice']);
        self::assertSame('USD', $data['currency']);
        self::assertSame('1.000000', $data['exchangeRate']);
        self::assertSame('2026-11-20', $data['receivedAt']);
        self::assertSame(['ev-1', 'ev-2'], $data['evidenceIds']);

        $update = $this->jsonRequest($this->client, 'PUT', self::API . '/entries/' . $entryId . '/procurement', [
            'supplierInvoice' => 'INV-UPDATED-' . $this->suffix,
            'currency' => 'USD',
            'exchangeRate' => '1',
            'receivedAt' => '2026-11-20',
        ]);

        self::assertSame(Response::HTTP_OK, $update->getStatusCode(), (string) $update->getContent());
        self::assertSame(
            'INV-UPDATED-' . $this->suffix,
            $this->decodeJsonResponse($update)['data']['supplierInvoice'],
        );

        $landed = $this->jsonRequest($this->client, 'POST', self::API . '/entries/' . $entryId . '/landed-costs', [
            'type' => 'freight',
            'amount' => '100.00',
            'currency' => 'USD',
            'exchangeRate' => '1',
            'allocationMethod' => 'by_value',
            'recoverableTax' => false,
        ]);

        self::assertSame(Response::HTTP_CREATED, $landed->getStatusCode(), (string) $landed->getContent());
        $landedData = $this->decodeJsonResponse($landed)['data'];
        self::assertSame($entryId, $landedData['entryId']);
        self::assertSame('100.00', $landedData['baseAmount']);
        self::assertSame('draft', $landedData['status']);

        $breakdown = $this->client->request(
            'GET',
            self::API . '/entries/' . $entryId . '/landed-costs',
            [],
            [],
            ['HTTP_ACCEPT' => 'application/json'],
        );
        self::assertSame(Response::HTTP_OK, $this->client->getResponse()->getStatusCode());
        $breakdownData = $this->decodeJsonResponse($this->client->getResponse())['data'];
        self::assertCount(1, $breakdownData['landedCosts']);
        self::assertCount(0, $breakdownData['layers']);
    }
    private function createLocation(): string
    {
        $location = Location::create(
            new LocationIdValueObject($this->ulid()),
            new LocationNameValueObject('Bodega ' . $this->suffix),
            'Quito',
            'Av. Principal',
            LocationType::WAREHOUSE,
        );

        static::getContainer()->get(LocationRepositoryInterface::class)->save($location);
        $this->locationId = (string) $location->id();

        return $this->locationId;
    }
    private function createSupplier(): string
    {
        $supplier = Supplier::create(
            id: new SupplierIdValueObject($this->ulid()),
            code: 'SUP-' . $this->suffix,
            name: 'Proveedor Funcional',
            country: 'EC',
            currency: 'USD',
        );

        static::getContainer()->get(SupplierRepositoryInterface::class)->save($supplier);
        $this->supplierId = (string) $supplier->id();

        return $this->supplierId;
    }

    private function createProduct(): string
    {
        $product = Product::add(
            new ProductIdValueObject($this->ulid()),
            new ProductCodeAssignedBySupplierValueObject('PROC-' . $this->suffix),
            new ProductNameValueObject('ITest Procurement ' . $this->suffix),
            'Producto de prueba funcional',
            ProductTrackingType::NON_SERIALIZED,
        );

        static::getContainer()->get(ProductRepositoryInterface::class)->save($product);

        return (string) $product->id();
    }

    private function ulid(): string
    {
        return (string) new \Symfony\Component\Uid\Ulid();
    }
}
