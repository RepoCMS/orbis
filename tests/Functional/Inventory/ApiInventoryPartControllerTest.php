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
use App\Inventory\Domain\Entities\PartNumberRevision;
use App\Inventory\Domain\Entities\Product;
use App\Inventory\Domain\Enums\PartNumberSource;
use App\Inventory\Domain\Enums\ProductTrackingType;
use App\Inventory\Domain\Repositories\PartNumberRevisionRepositoryInterface;
use App\Inventory\Domain\Repositories\ProductRepositoryInterface;
use App\Inventory\Domain\ValueObjects\PartNumberRevisionIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductCodeAssignedBySupplierValueObject;
use App\Inventory\Domain\ValueObjects\ProductIdValueObject;
use App\Inventory\Domain\ValueObjects\ProductNameValueObject;
use App\Tests\Functional\FunctionalTestCase;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpFoundation\Response;

#[Group('functional')]
#[Group('functional-inventory')]
final class ApiInventoryPartControllerTest extends FunctionalTestCase
{
    private const API = '/api/v1/inventory';

    private KernelBrowser $client;

    private Connection $connection;

    private string $suffix;

    private string $userId;

    private string $roleId;

    private string $productId;

    private string $revisionId;

    /** @var string[] */
    private array $createdPermissionIds = [];

    /** @var string[] */
    private array $partInstanceIds = [];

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

        foreach (['inventory.view', 'inventory.create'] as $key) {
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
            new RoleNameValueObject('ITest Parts ' . $this->suffix),
            new RoleSlugValueObject('itest-parts-' . $this->suffix),
            $permissionIds,
        );
        $roleRepository->save($role);
        $this->roleId = (string) $role->id();

        $user = User::register(
            new UserIdValueObject($this->ulid()),
            new UsernameValueObject('p' . $this->suffix),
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
        $this->revisionId = $this->createRevision($this->productId);
    }

    protected function tearDown(): void
    {
        if (!isset($this->connection)) {
            parent::tearDown();

            return;
        }

        foreach ($this->partInstanceIds as $partInstanceId) {
            $this->connection->delete('inventory_part_lifecycle_events', ['part_instance_id' => $partInstanceId]);
        }

        if (isset($this->productId)) {
            $this->connection->delete('inventory_part_instances', ['product_id' => $this->productId]);
            $this->connection->delete('inventory_part_number_revisions', ['product_id' => $this->productId]);
            $this->connection->delete('products', ['id' => $this->productId]);
        }

        $this->connection->delete('role_permissions', ['role_id' => $this->roleId]);
        $this->connection->delete('identity_users', ['id' => $this->userId]);
        $this->connection->delete('identity_roles', ['id' => $this->roleId]);

        foreach ($this->createdPermissionIds as $permissionId) {
            $this->connection->delete('identity_permissions', ['id' => $permissionId]);
        }

        parent::tearDown();
    }

    public function testShowUnknownPartReturns404(): void
    {
        $this->client->request(
            'GET',
            self::API . '/parts/' . $this->ulid(),
            [],
            [],
            ['HTTP_ACCEPT' => 'application/json'],
        );

        self::assertSame(Response::HTTP_NOT_FOUND, $this->client->getResponse()->getStatusCode());
    }

    public function testRegisterPartWithoutRequiredFieldsReturns422(): void
    {
        $response = $this->jsonRequest($this->client, 'POST', self::API . '/parts', []);

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
    }

    public function testRegisterPartForUnknownProductReturns404(): void
    {
        $response = $this->jsonRequest($this->client, 'POST', self::API . '/parts', [
            'productId' => $this->ulid(),
            'serial' => 'SN-' . $this->suffix,
            'revisionId' => $this->ulid(),
            'conditionInternal' => 'new',
            'conditionCommercial' => 'new',
        ]);

        self::assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
    }

    public function testRegisterDuplicateSerialReturns409(): void
    {
        $payload = [
            'productId' => $this->productId,
            'serial' => 'DUP-' . $this->suffix,
            'revisionId' => $this->revisionId,
            'conditionInternal' => 'new',
            'conditionCommercial' => 'new',
        ];

        $first = $this->jsonRequest($this->client, 'POST', self::API . '/parts', $payload);
        self::assertSame(Response::HTTP_CREATED, $first->getStatusCode(), (string) $first->getContent());
        $firstData = $this->decodeJsonResponse($first);
        $this->partInstanceIds[] = (string) $firstData['data']['id'];

        $second = $this->jsonRequest($this->client, 'POST', self::API . '/parts', $payload);
        self::assertSame(Response::HTTP_CONFLICT, $second->getStatusCode());
    }

    public function testDueForReplacementReturnsEmptyList(): void
    {
        $response = $this->client->request(
            'GET',
            self::API . '/parts/due-for-replacement',
            [],
            [],
            ['HTTP_ACCEPT' => 'application/json'],
        );

        self::assertSame(Response::HTTP_OK, $this->client->getResponse()->getStatusCode());
        $data = $this->decodeJsonResponse($this->client->getResponse());
        self::assertIsArray($data['data']);
    }

    public function testTerminalPartHistoryReturnsEmptyForUnknownAssignment(): void
    {
        $assignmentId = $this->ulid();

        $this->client->request(
            'GET',
            self::API . '/terminals/' . $assignmentId . '/parts',
            [],
            [],
            ['HTTP_ACCEPT' => 'application/json'],
        );

        self::assertSame(Response::HTTP_OK, $this->client->getResponse()->getStatusCode());
        $data = $this->decodeJsonResponse($this->client->getResponse());
        self::assertSame([], $data['data']);
    }

    public function testRepairPolicyListReturnsArray(): void
    {
        $response = $this->client->request(
            'GET',
            self::API . '/repair-policies',
            [],
            [],
            ['HTTP_ACCEPT' => 'application/json'],
        );

        self::assertSame(Response::HTTP_OK, $this->client->getResponse()->getStatusCode());
        $data = $this->decodeJsonResponse($this->client->getResponse());
        self::assertIsArray($data['data']);
    }

    public function testPartsEndpointRequiresAuthentication(): void
    {
        $this->client->request(
            'GET',
            self::API . '/parts/' . $this->ulid(),
            [],
            [],
            [
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_AUTHORIZATION' => '',
            ],
        );

        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->client->getResponse()->getStatusCode());
    }

    private function createProduct(): string
    {
        $product = Product::add(
            new ProductIdValueObject($this->ulid()),
            new ProductCodeAssignedBySupplierValueObject('PART-' . $this->suffix),
            new ProductNameValueObject('ITest Part ' . $this->suffix),
            'Producto de prueba funcional',
            ProductTrackingType::SERIALIZED,
        );

        static::getContainer()->get(ProductRepositoryInterface::class)->save($product);

        return (string) $product->id();
    }

    private function createRevision(string $productId): string
    {
        $revision = PartNumberRevision::register(
            new PartNumberRevisionIdValueObject($this->ulid()),
            new ProductIdValueObject($productId),
            'PN-' . $this->suffix,
            'A',
            PartNumberSource::LEGACY,
            null,
            new DateTimeImmutable(),
        );

        static::getContainer()->get(PartNumberRevisionRepositoryInterface::class)->save($revision);

        return (string) $revision->id();
    }

    private function ulid(): string
    {
        return (string) new \Symfony\Component\Uid\Ulid();
    }
}
