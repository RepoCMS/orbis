<?php

declare(strict_types=1);

namespace App\Support\Application\Service;

final readonly class TicketViewScope
{
    public function __construct(
        public bool $viewAll = false,
        public ?string $employeeId = null,
        public ?string $clientId = null,
    ) {
    }

    public function isRestricted(): bool
    {
        return !$this->viewAll;
    }

    public function hasAccess(?string $employeeId, ?string $clientId): bool
    {
        if ($this->viewAll) {
            return true;
        }

        if ($this->employeeId !== null) {
            return $employeeId === $this->employeeId;
        }

        if ($this->clientId !== null) {
            return $clientId === $this->clientId;
        }

        return false;
    }

    public function hasAnyScope(): bool
    {
        return $this->viewAll || $this->employeeId !== null || $this->clientId !== null;
    }
}
