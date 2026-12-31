<?php

declare(strict_types=1);

namespace App\Site;

use App\Entity\Operation;
use App\Repository\OperationRepository;
use App\Site\Enum\OperationStatus;
use App\Site\Enum\OperationType;
use NeoPHP\Component\Container\Attribute\Autowire;
use NeoPHP\Package\Orm\Contract\EntityManagerInterface;

class OperationManager
{
    /** Seconds given to the background process to start. */
    private const START_DELAY = 30;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private OperationRepository $operations,
        private OperationStore $store,
        private ProcessRunner $runner,
        #[Autowire(config: 'sites.php_binary')] private string $php,
    ) {
    }

    public function launch(Operation $operation): void
    {
        if ($this->active($operation->getDomain()) !== null) {
            throw new SiteException('Une opération est déjà en cours sur ce site.');
        }

        $this->entityManager->persist($operation);
        $this->entityManager->flush();
        $id = (int) $operation->getId();

        if (!$this->runner->detach([$this->php, 'bin/neo', 'app:operation', (string) $id], $this->store->logPath($id))) {
            $operation->finish(false);
            $this->entityManager->flush();

            throw new SiteException('Impossible de lancer l’opération : PHP en ligne de commande est introuvable (SITES_PHP).');
        }
    }

    public function active(string $domain): ?Operation
    {
        $latest = $this->operations->latest($domain, 1)[0] ?? null;

        if ($latest !== null) {
            $this->settle($latest);
        }

        return $latest?->getStatus()->isActive() ? $latest : null;
    }

    /** Stops a command typed by the administrator; the other operations must not be left half done. */
    public function stop(Operation $operation): void
    {
        $this->settle($operation);

        if ($operation->getType() !== OperationType::Command || $operation->getStatus() !== OperationStatus::Running) {
            throw new SiteException('Cette opération ne peut pas être arrêtée.');
        }

        $id = (int) $operation->getId();

        if (!$this->runner->stop($this->store->pid($id))) {
            throw new SiteException('La commande n’a pas pu être arrêtée.');
        }

        $this->store->removePid($id);
    }

    /** Keeps the trace of something already done, without a background process. */
    public function record(Operation $operation, bool $success, string $log): void
    {
        $operation->finish($success);
        $this->entityManager->persist($operation);
        $this->entityManager->flush();
        file_put_contents($this->store->logPath((int) $operation->getId()), $log . "\n");
    }

    /** Marks as failed an operation whose process was killed (restart of the VPS...). */
    public function settle(Operation $operation): void
    {
        if (!$operation->getStatus()->isActive()) {
            return;
        }

        $lock = $this->store->lock($operation->getDomain());

        if ($lock === null) {
            return;
        }

        // The lock is ours: no process can change the status any more, so the stored one is final
        $this->entityManager->refresh($operation);
        $starting = $operation->getStatus() === OperationStatus::Pending
            && time() - $operation->getCreatedAt()->getTimestamp() < self::START_DELAY;

        if ($operation->getStatus()->isActive() && !$starting) {
            $operation->finish(false);
            $this->entityManager->flush();
            file_put_contents($this->store->logPath((int) $operation->getId()), "\nOpération interrompue.\n", FILE_APPEND);
        }

        fclose($lock);
    }
}
