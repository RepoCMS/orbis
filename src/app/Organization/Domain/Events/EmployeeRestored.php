<?php

declare(strict_types=1);

namespace App\Organization\Domain\Events;

use App\Shared\Domain\Event\DomainEvent;

/**
 * Se publica cuando un empleado eliminado lógicamente es restaurado a la papelera.
 *
 * Restaurar NO recupera el User ni el acceso; solo limpia deletedAt y deja
 * al empleado en estado INACTIVE.
 */
final class EmployeeRestored extends DomainEvent
{
    public function __construct(
        public readonly string $employeeId,
    ) {
        parent::__construct();
    }
}
