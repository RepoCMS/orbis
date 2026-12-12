<?php

declare(strict_types=1);

namespace App\Organization\Domain\Service;

use App\Organization\Domain\ValueObjects\EmployeeIdValueObject;

/**
 * Verifica referencias cross-BC antes de una purga física de empleado.
 *
 * Cualquier referencia, histórica u operativa, bloquea la purga.
 */
interface EmployeeReferenceCheckerInterface
{
    /**
     * @return array<string, array<array{type: string, description: string}>>
     *         Referencias agrupadas por BC/tabla. Vacío si no hay ninguna.
     */
    public function findReferences(EmployeeIdValueObject $employeeId): array;
}
