<?php

declare(strict_types=1);

namespace App\Tests\Unit\Support\Application\Report\Technician;

use App\Support\Application\Report\Technician\TechnicianReportGenerator;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;

final class TechnicianReportGeneratorTest extends TestCase
{
    public function testUsesCanonicalSupportTablesAndTechnicianProfile(): void
    {
        $sql = null;
        $dbal = $this->createMock(Connection::class);
        $dbal->expects(self::once())->method('fetchAllAssociative')
            ->with(
                self::callback(static function (string $query) use (&$sql): bool {
                    $sql = $query;

                    return true;
                }),
                self::isType('array'),
            )
            ->willReturn([]);

        $generator = new TechnicianReportGenerator($dbal);
        $generator->generate();

        self::assertIsString($sql);
        self::assertStringNotContainsString('org_employees', $sql);
        self::assertStringNotContainsString('support_ticket_assignments', $sql);
        self::assertStringNotContainsString('support_tickets', $sql);
        self::assertStringContainsString('FROM employees e', $sql);
        self::assertStringContainsString('JOIN ticket_assignments ta', $sql);
        self::assertStringContainsString('JOIN tickets t', $sql);
        self::assertStringContainsString("profile IN ('technician')", $sql);
        self::assertStringContainsString('COLLATE utf8mb4_unicode_ci', $sql);
    }
}
