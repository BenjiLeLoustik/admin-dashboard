<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Operation;
use App\Repository\OperationRepository;
use App\Site\SiteOperator;
use NeoPHP\Process\Console\Attribute\AsCommand;
use NeoPHP\Process\Console\Contract\AbstractConsole;
use NeoPHP\Process\Console\Contract\InputInterface;
use NeoPHP\Process\Console\Contract\OutputInterface;
use NeoPHP\Process\Console\IO\InputArgument;

#[AsCommand(name: 'app:operation', description: 'Runs an operation on a site (started by the administration)', hidden: true)]
class RunOperationCommand extends AbstractConsole
{
    public function __construct(private OperationRepository $operations, private SiteOperator $operator)
    {
    }

    protected function configure(InputInterface $input, OutputInterface $output): void
    {
        $input->addArgument('id', InputArgument::REQUIRED, 'Operation');
    }

    protected function do(InputInterface $input, OutputInterface $output): int
    {
        $operation = $this->operations->find((int) $input->getArgument('id'));

        return $operation instanceof Operation && $this->operator->execute($operation) ? self::SUCCESS : self::FAILURE;
    }
}
