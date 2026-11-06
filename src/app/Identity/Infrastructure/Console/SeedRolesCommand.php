<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Console;

use App\Identity\Application\Command\CreateRole\CreateRoleCommand;
use App\Identity\Application\Command\CreateRole\CreateRoleHandler;
use App\Identity\Application\Command\SyncRolePermissions\SyncRolePermissionsCommand;
use App\Identity\Application\Command\SyncRolePermissions\SyncRolePermissionsHandler;
use App\Identity\Domain\Entities\Permission;
use App\Identity\Domain\Repositories\PermissionRepositoryInterface;
use App\Identity\Domain\Repositories\RoleRepositoryInterface;
use App\Identity\Domain\ValueObjects\PermissionKeyValueObject;
use App\Identity\Domain\ValueObjects\RoleNameValueObject;
use App\Identity\Domain\ValueObjects\RoleSlugValueObject;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Siembra roles predefinidos del sistema y sincroniza sus permisos.
 *
 * Uso:
 *   symfony console app:roles:seed
 *
 * Idempotente: crea los roles faltantes y reemplaza los permisos de los
 * existentes con la matriz declarada aquí.
 */
#[AsCommand(
    name: 'app:roles:seed',
    description: 'Siembra roles predefinidos del sistema.',
)]
final class SeedRolesCommand extends Command
{
    /**
     * @var array<string, array{name: string, permissions: string[]}>
     */
    private const ROLES = [
        'super_admin' => [
            'name' => 'Super Administrador',
            'permissions' => ['*'],
        ],
        'admin' => [
            'name' => 'Administrador',
            'permissions' => ['*'],
        ],
        'coordinador' => [
            'name' => 'Coordinador',
            'permissions' => [
                'ticket.view_all',
                'ticket.view',
                'ticket.create',
                'ticket.update',
                'ticket.assign',
                'ticket.reassign',
                'ticket.reschedule',
                'ticket.close',
                'ticket.reopen',
                'ticket.approve',
                'ticket.cancel',
                'ticket.add_comment',
                'support.view',
                'support.report',
                'client.view_all',
                'client.create',
                'client.update',
                'client.activate',
                'client.deactivate',
                'client.report',
                'client.manage',
                'contact.view',
                'contact.create',
                'contact.update',
                'contact.delete',
                'site.view',
                'site.create',
                'site.update',
                'terminal.view',
                'terminal.create',
                'terminal.update',
                'terminal.manage',
                'employee.view_all',
                'service_zone.view_all',
                'service_zone.create',
                'service_zone.update',
                'service_zone.assign_technician',
                'inventory.view',
                'expense.view_all',
                'expense.approve',
                'expense.reject',
                'quick_template.view',
                'quick_template.create',
                'quick_template.edit',
                'quick_template.delete',
                'organization.view_dashboard',
            ],
        ],
        'supervisor_tecnico' => [
            'name' => 'Supervisor Técnico',
            'permissions' => [
                'ticket.view_all',
                'ticket.view',
                'ticket.update',
                'ticket.assign',
                'ticket.reassign',
                'ticket.reschedule',
                'ticket.close',
                'ticket.reopen',
                'ticket.approve',
                'ticket.cancel',
                'ticket.assistance',
                'ticket.add_comment',
                'support.view',
                'support.report',
                'client.view_all',
                'site.view',
                'terminal.view',
                'employee.view_all',
                'service_zone.view_all',
                'service_zone.assign_technician',
                'inventory.view',
                'expense.view_all',
                'quick_template.view',
                'quick_template.create',
                'quick_template.edit',
                'organization.view_dashboard',
            ],
        ],
        'tecnico' => [
            'name' => 'Técnico',
            'permissions' => [
                'ticket.view',
                'ticket.update',
                'ticket.assistance',
                'ticket.add_comment',
                'support.view',
                'client.view',
                'site.view',
                'terminal.view',
                'inventory.view',
                'inventory.move_stock',
                'expense.create',
                'expense.submit',
                'cash_advance.create',
                'cash_advance.settle',
                'quick_template.view',
                'quick_template.create',
                'quick_template.edit',
            ],
        ],
        'encargado_laboratorio' => [
            'name' => 'Encargado de Laboratorio',
            'permissions' => [
                'ticket.view_all',
                'ticket.view',
                'ticket.update',
                'ticket.assistance',
                'ticket.add_comment',
                'support.view',
                'support.report',
                'client.view_all',
                'employee.view',
                'terminal.view',
                'inventory.view',
                'inventory.create',
                'inventory.update',
                'inventory.delete',
                'inventory.move_stock',
                'inventory.import',
                'inventory.report',
                'inventory.manage',
                'quick_template.view',
                'organization.view_dashboard',
            ],
        ],
        'asistente_laboratorio' => [
            'name' => 'Asistente de Laboratorio',
            'permissions' => [
                'ticket.view',
                'ticket.update',
                'ticket.assistance',
                'ticket.add_comment',
                'support.view',
                'client.view',
                'site.view',
                'terminal.view',
                'inventory.view',
                'inventory.update',
                'inventory.move_stock',
                'quick_template.view',
            ],
        ],
        'encargado_bodega' => [
            'name' => 'Encargado de Bodega',
            'permissions' => [
                'ticket.view',
                'support.view',
                'client.view_all',
                'employee.view',
                'terminal.view',
                'inventory.view',
                'inventory.create',
                'inventory.update',
                'inventory.delete',
                'inventory.move_stock',
                'inventory.import',
                'inventory.report',
                'inventory.manage',
                'organization.view_dashboard',
            ],
        ],
        'asistente_bodega' => [
            'name' => 'Asistente de Bodega',
            'permissions' => [
                'ticket.view',
                'support.view',
                'client.view',
                'terminal.view',
                'inventory.view',
                'inventory.update',
                'inventory.move_stock',
                'inventory.import',
                'quick_template.view',
            ],
        ],
        'financiero' => [
            'name' => 'Financiero',
            'permissions' => [
                'ticket.view_all',
                'ticket.view',
                'support.view',
                'support.report',
                'client.view_all',
                'expense.view_all',
                'expense.approve',
                'expense.reject',
                'expense.report',
                'cash_advance.settle',
                'inventory.report',
                'organization.report',
                'organization.view_dashboard',
                'identity.report',
            ],
        ],
        'client_portal' => [
            'name' => 'Portal de Cliente',
            'permissions' => [
                'ticket.view_own',
                'ticket.create',
                'ticket.add_comment',
                'client.view',
                'site.view',
                'terminal.view',
            ],
        ],
    ];

    public function __construct(
        private readonly CreateRoleHandler $createRoleHandler,
        private readonly SyncRolePermissionsHandler $syncRolePermissionsHandler,
        private readonly RoleRepositoryInterface $roleRepository,
        private readonly PermissionRepositoryInterface $permissionRepository,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title('Siembra de roles — Orbis');

        $created = 0;
        $synced = 0;

        foreach (self::ROLES as $slug => $config) {
            $permissionIds = $this->resolvePermissionIds($config['permissions'], $io);
            $role = $this->roleRepository->findBySlug(new RoleSlugValueObject($slug));

            if ($role === null) {
                $role = $this->roleRepository->findByName(new RoleNameValueObject($config['name']));
                if ($role !== null) {
                    $io->writeln(sprintf(
                        '  <comment>↷ Slug distinto</comment> %s usa el nombre "%s"; se sincronizan permisos.',
                        $slug,
                        $config['name'],
                    ));
                }
            }

            if ($role !== null) {
                ($this->syncRolePermissionsHandler)(new SyncRolePermissionsCommand(
                    roleId: (string) $role->id(),
                    permissionIds: $permissionIds,
                ));

                $io->writeln(sprintf('  <info>↻ Sincronizado</info> %s (%s)', $slug, $config['name']));
                $synced++;
                continue;
            }

            ($this->createRoleHandler)(new CreateRoleCommand(
                name: $config['name'],
                slug: $slug,
                permissionIds: $permissionIds,
            ));

            $io->writeln(sprintf('  <info>✓ Creado</info>       %s (%s)', $slug, $config['name']));
            $created++;
        }

        $io->newLine();
        $io->success(sprintf('%d roles creados, %d sincronizados.', $created, $synced));

        return Command::SUCCESS;
    }

    /**
     * @param string[] $keys
     * @return string[]
     */
    private function resolvePermissionIds(array $keys, SymfonyStyle $io): array
    {
        if ($keys === ['*']) {
            return array_map(
                static fn (Permission $permission): string => (string) $permission->id(),
                $this->permissionRepository->findAll(),
            );
        }

        $ids = [];
        foreach ($keys as $key) {
            $permission = $this->permissionRepository->findByKey(new PermissionKeyValueObject($key));
            if ($permission === null) {
                $io->writeln(sprintf('  <comment>↷ Permiso no encontrado</comment> %s', $key));
                continue;
            }

            $ids[] = (string) $permission->id();
        }

        return array_values(array_unique($ids));
    }
}
