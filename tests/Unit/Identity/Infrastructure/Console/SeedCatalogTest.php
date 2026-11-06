<?php

declare(strict_types=1);

namespace App\Tests\Unit\Identity\Infrastructure\Console;

use App\Identity\Infrastructure\Console\SeedPermissionsCommand;
use App\Identity\Infrastructure\Console\SeedRolesCommand;
use PHPUnit\Framework\TestCase;

final class SeedCatalogTest extends TestCase
{
    public function testTicketViewOwnPermissionIsSeeded(): void
    {
        $permissions = (new \ReflectionClass(SeedPermissionsCommand::class))->getConstant('PERMISSIONS');

        self::assertIsArray($permissions);
        self::assertArrayHasKey('ticket.view_own', $permissions);
    }

    public function testClientPortalUsesOwnTicketPermission(): void
    {
        $roles = $this->roles();

        self::assertContains('ticket.view_own', $roles['client_portal']['permissions']);
        self::assertNotContains('ticket.view', $roles['client_portal']['permissions']);
    }

    public function testViewAllRolesKeepTicketDetailPermission(): void
    {
        $roles = $this->roles();

        foreach (['coordinador', 'supervisor_tecnico', 'encargado_laboratorio', 'financiero'] as $slug) {
            self::assertContains('ticket.view_all', $roles[$slug]['permissions'], $slug);
            self::assertContains('ticket.view', $roles[$slug]['permissions'], $slug);
        }
    }

    /**
     * @return array<string, array{name: string, permissions: string[]}>
     */
    private function roles(): array
    {
        $roles = (new \ReflectionClass(SeedRolesCommand::class))->getConstant('ROLES');

        self::assertIsArray($roles);

        return $roles;
    }
}
