<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Operation;
use App\Site\Enum\OperationType;
use NeoPHP\Package\Orm\Contract\AbstractRepository;

class OperationRepository extends AbstractRepository
{
    protected string $entityClass = Operation::class;

    /** Deployments made from the administration, by deployed commit. @return array<string, Operation> */
    public function byCommit(string $domain): array
    {
        $operations = [];

        // Oldest first: the latest one wins
        foreach (array_reverse($this->findBy(['domain' => $domain], ['id' => 'DESC'], 200)) as $operation) {
            if ($operation->getToCommit() !== null && $operation->getToCommit() !== $operation->getFromCommit()) {
                $operations[$operation->getToCommit()] = $operation;
            }
        }

        return $operations;
    }

    /** @return list<Operation> */
    public function commands(string $domain, int $limit = 15): array
    {
        return $this->findBy(['domain' => $domain, 'type' => OperationType::Command], ['id' => 'DESC'], $limit);
    }

    /** @return list<Operation> */
    public function latest(string $domain, int $limit = 10): array
    {
        return $this->findBy(['domain' => $domain], ['id' => 'DESC'], $limit);
    }
}
