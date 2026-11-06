<?php

declare(strict_types=1);

namespace App\Inventory\Domain\Enums;

enum EntrySourceType: string
{
    case PURCHASE_ORDER = 'purchase_order';
    case OPENING = 'opening';
    case FOUND = 'found';
    case DONATION = 'donation';
    case RETURN = 'return';
    case UNKNOWN = 'unknown';

    public function label(): string
    {
        return match ($this) {
            self::PURCHASE_ORDER => 'Orden de compra',
            self::OPENING        => 'Saldo inicial',
            self::FOUND          => 'Hallazgo',
            self::DONATION       => 'Donación',
            self::RETURN         => 'Devolución',
            self::UNKNOWN        => 'Origen desconocido',
        };
    }

    public function requiresPurchaseOrder(): bool
    {
        return $this === self::PURCHASE_ORDER;
    }

    public function requiresOriginReference(): bool
    {
        return $this !== self::PURCHASE_ORDER;
    }
}
