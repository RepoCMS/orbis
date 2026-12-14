<?php

declare(strict_types=1);

namespace App\Organization\Infrastructure\Console;

use App\Organization\Application\Command\ProcessSpecialPeriods\ProcessSpecialPeriodsCommand as ProcessSpecialPeriodsRequest;
use App\Organization\Application\Command\ProcessSpecialPeriods\ProcessSpecialPeriodsHandler;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Inicia y completa los periodos especiales vencidos y sincroniza el estado del empleado.
 *
 * Ejecutar diariamente vía cron:
 *   php bin/console organization:process-special-periods
 */
#[AsCommand(
    name: 'organization:process-special-periods',
    description: 'Inicia y completa los periodos especiales vencidos (vacaciones y standby).',
)]
final class ProcessSpecialPeriodsCommand extends Command
{
    public function __construct(
        private readonly ProcessSpecialPeriodsHandler $handler,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument(
            'date',
            InputArgument::OPTIONAL,
            'Fecha a procesar en formato Y-m-d. Por defecto, hoy.',
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title('Procesando periodos especiales');

        $today = $input->getArgument('date');

        $result = ($this->handler)(new ProcessSpecialPeriodsRequest(
            today: is_string($today) && $today !== '' ? $today : null,
        ));

        $io->success(sprintf(
            'Vacaciones: %d iniciadas, %d completadas. Standby: %d iniciados, %d completados.',
            $result->startedVacations,
            $result->completedVacations,
            $result->startedStandbys,
            $result->completedStandbys,
        ));

        return Command::SUCCESS;
    }
}
