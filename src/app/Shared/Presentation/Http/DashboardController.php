<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http;

use App\Shared\Application\Query\Dashboard\DashboardMetricsHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class DashboardController extends AbstractController
{
    private const RANGES = ['today', 'yesterday', 'this_week', 'last_week', 'this_month', 'last_month', 'custom'];

    #[IsGranted('IS_AUTHENTICATED')]
    #[Route('/dashboard', name: 'app_dashboard', methods: ['GET'])]
    public function __invoke(Request $request, DashboardMetricsHandler $handler): Response
    {
        $range    = (string) $request->query->get('range', 'today');
        $dateFrom = $this->optionalDate($request->query->get('date_from'));
        $dateTo   = $this->optionalDate($request->query->get('date_to'));

        if (!in_array($range, self::RANGES, true)) {
            $range = 'today';
        }

        if ($range === 'custom' && ($dateFrom === null || $dateTo === null)) {
            $range = 'today';
        }

        return $this->render('dashboard/index.html.twig', [
            'metrics'   => $handler($range, $dateFrom, $dateTo),
            'range'     => $range,
            'date_from' => $dateFrom ?? '',
            'date_to'   => $dateTo ?? '',
        ]);
    }

    private function optionalDate(mixed $value): ?string
    {
        if (!is_string($value) || $value === '') {
            return null;
        }

        $parsed = \DateTimeImmutable::createFromFormat('Y-m-d', $value);

        return $parsed === false ? null : $parsed->format('Y-m-d');
    }
}
