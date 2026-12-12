<?php

declare(strict_types=1);

namespace App\Inventory\Infrastructure\Console;

use App\Inventory\Application\Command\BackfillPartInstances\BackfillPartInstancesCommand;
use App\Inventory\Application\Command\BackfillPartInstances\BackfillPartInstancesHandler;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'inventory:parts:backfill',
    description: 'Enlaza el stock serializado existente con PartInstance y crea revisiones legacy.',
)]
final class BackfillPartInstancesCliCommand extends Command
{
    public function __construct(
        private readonly BackfillPartInstancesHandler $handler,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Solo previsualizar sin persistir')
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Cantidad máxima de stock a procesar', '100')
            ->addOption('from', null, InputOption::VALUE_REQUIRED, 'ULID de stock desde el que continuar')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $result = ($this->handler)(new BackfillPartInstancesCommand(
            dryRun: (bool) $input->getOption('dry-run'),
            limit: (int) $input->getOption('limit'),
            fromSerializedStockId: $input->getOption('from') !== null ? (string) $input->getOption('from') : null,
        ));

        $output->writeln(sprintf(
            'Resultado: %d enlazados, %d errores, %d omitidos',
            $result->imported,
            $result->errors,
            $result->skipped,
        ));

        foreach ($result->errorDetail as $detail) {
            $output->writeln(sprintf('  - %s', $detail));
        }

        return $result->errors > 0 ? Command::FAILURE : Command::SUCCESS;
    }
}
