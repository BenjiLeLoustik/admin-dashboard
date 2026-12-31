<?php

declare(strict_types=1);

namespace App\Site;

use App\Entity\Operation;
use App\Site\Enum\OperationType;
use NeoPHP\Component\Container\Attribute\Autowire;
use NeoPHP\Package\Orm\Contract\EntityManagerInterface;
use Throwable;

/** Does the work of an operation, in the background process (app:operation). */
class SiteOperator
{
    private const TRASH = '.trash';

    /** Seconds spent waiting for the lock, held for an instant when a page checks the operation. */
    private const LOCK_ATTEMPTS = 10;

    private string $log = '';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private OperationStore $store,
        private ProcessRunner $runner,
        private SiteFinder $sites,
        private Git $git,
        private CommandParser $commands,
        private EnvironmentFile $environment,
        #[Autowire(config: 'sites.php_binary')] private string $php,
    ) {
    }

    public function execute(Operation $operation): bool
    {
        $this->log = $this->store->logPath((int) $operation->getId());
        $lock = $this->store->lock($operation->getDomain());

        for ($attempt = 1; $lock === null && $attempt < self::LOCK_ATTEMPTS; $attempt++) {
            sleep(1);
            $lock = $this->store->lock($operation->getDomain());
        }

        if ($lock === null) {
            $this->write('Une autre opération est en cours sur ce site.');
            $operation->finish(false);
            $this->entityManager->flush();

            return false;
        }

        $this->entityManager->refresh($operation);

        if (!$operation->getStatus()->isActive()) {
            return false;
        }

        $this->store->savePid((int) $operation->getId());
        $operation->start();
        $this->entityManager->flush();

        try {
            match ($operation->getType()) {
                OperationType::Create => $this->create($operation),
                OperationType::Update => $this->update($operation, $this->site($operation)),
                OperationType::Migrate => $this->migrate($this->site($operation)->path),
                OperationType::Configure => $this->build($this->site($operation)->path),
                OperationType::Delete => $this->delete($this->site($operation)),
                OperationType::Command => $this->command((string) $operation->getCommand(), $this->site($operation)->path),
                OperationType::Sql => throw new SiteException('Une requête SQL ne passe pas par ici.'),
            };
            $success = true;
            $this->write('Terminé.');
        } catch (Throwable $exception) {
            $success = false;
            $this->write('Échec : ' . $exception->getMessage());
        }

        $operation->finish($success);
        $this->entityManager->flush();
        $this->store->removePid((int) $operation->getId());
        // Released last: a page that gets the lock reads the final status
        fclose($lock);

        return $success;
    }

    private function create(Operation $operation): void
    {
        $domain = $this->sites->newDomain($operation->getDomain());
        $target = $this->sites->path($domain);
        $temporary = dirname($target) . '/.new-' . $domain;

        // Installed beside: the domain answers only once the code and its dependencies are there
        $this->remove($temporary);

        try {
            $this->run([
                'git', 'clone', '--branch', (string) $operation->getBranch(), '--single-branch', '--',
                (string) $operation->getRepository(), $temporary,
            ], dirname($target));
            $this->composer($temporary);

            if (is_file($temporary . '/bin/neo')) {
                $this->environment->initialize($temporary, $domain);
                $this->write('.env.local créé pour la production.');
                $missing = $this->environment->missing($temporary);

                if ($missing !== []) {
                    $this->environment->suggest($temporary, $missing);
                }
            }

            if (!rename($temporary, $target)) {
                throw new SiteException('Impossible de mettre le site en place dans ' . $target);
            }
        } catch (Throwable $exception) {
            $this->remove($temporary);

            throw $exception;
        }

        $operation->deployed(null, $this->git->read($target, 'rev-parse', 'HEAD'));

        if (($missing ?? []) !== []) {
            // Not a failure: the site is compiled when its configuration is saved
            $this->write('À renseigner dans la configuration du site : ' . implode(', ', $missing) . '. Le site sera compilé ensuite.');

            return;
        }

        $this->build($target);
    }

    private function update(Operation $operation, Site $site): void
    {
        if (!$site->updatable()) {
            throw new SiteException('Ce dossier n’est pas un dépôt Git placé sur une branche.');
        }

        if ($this->git->read($site->path, 'status', '--porcelain', '--untracked-files=no') !== '') {
            throw new SiteException('Des fichiers suivis par Git ont été modifiés sur le serveur. Rien n’a été mis à jour.');
        }

        $this->run($this->git->command($site->path, 'pull', '--ff-only', 'origin', (string) $site->branch), $site->path);
        // Saved before the next steps: the code has changed even if one of them fails
        $operation->deployed($site->commit, $this->git->read($site->path, 'rev-parse', 'HEAD'));
        $this->entityManager->flush();
        $this->composer($site->path);

        if ($operation->hasMigrations()) {
            $this->migrate($site->path);
        }

        $this->build($site->path);
    }

    private function command(string $command, string $path): void
    {
        $this->run($this->commands->parse($command, $path), $path);
    }

    /** Moved, not erased: a mistake can be repaired by moving the directory back. */
    private function delete(Site $site): void
    {
        if ($site->protected) {
            throw new SiteException('Ce site est protégé.');
        }

        $trash = dirname($site->path) . '/' . self::TRASH;

        if (!is_dir($trash) && !mkdir($trash, 0o700)) {
            throw new SiteException('Impossible de créer ' . $trash);
        }

        $target = $trash . '/' . $site->domain . '-' . date('Ymd-His');

        if (!rename($site->path, $target)) {
            throw new SiteException('Impossible de déplacer ' . $site->path);
        }

        $this->write('Site déplacé dans ' . $target . '. Sa base de données n’a pas été touchée.');
    }

    private function composer(string $path): void
    {
        if (is_file($path . '/composer.json')) {
            $this->run(['composer', 'install', '--no-dev', '--optimize-autoloader', '--no-interaction', '--no-progress'], $path);
        }
    }

    private function migrate(string $path): void
    {
        $this->neo($path, 'db:create', '--if-not-exists', '-n');
        $this->neo($path, 'migration:migrate', '-n');
    }

    private function build(string $path): void
    {
        if (!is_file($path . '/bin/neo')) {
            return;
        }

        if (is_file($path . '/config/packages/tailwind.yaml')) {
            if (!is_file($path . '/var/tailwind/tailwindcss')) {
                $this->neo($path, 'tailwind:install', '-n');
                // The installer rewrites these tracked files, which would block the next update
                $this->run($this->git->command($path, 'checkout', '--', 'config/packages/tailwind.yaml', 'assets'), $path);
            }

            $this->neo($path, 'tailwind:run', '--minify');
        }

        $this->neo($path, 'asset:reload', '--minify');
        $this->neo($path, 'cache:clear');
    }

    private function neo(string $path, string ...$arguments): void
    {
        if (!is_file($path . '/bin/neo')) {
            throw new SiteException('Ce site n’est pas un projet NeoPHP.');
        }

        $missing = $this->environment->missing($path);

        if ($missing !== []) {
            throw new SiteException('il manque des variables dans la configuration du site : ' . implode(', ', $missing) . '.');
        }

        $this->run([$this->php, 'bin/neo', ...array_values($arguments)], $path);
    }

    /** @param list<string> $command */
    private function run(array $command, string $directory): void
    {
        if (!$this->runner->run($command, $directory, $this->log)) {
            throw new SiteException('la commande ci-dessus a renvoyé une erreur.');
        }
    }

    private function remove(string $temporary): void
    {
        if (is_dir($temporary)) {
            $this->run(['rm', '-rf', '--', $temporary], dirname($temporary));
        }
    }

    private function site(Operation $operation): Site
    {
        return $this->sites->find($operation->getDomain()) ?? throw new SiteException('Site introuvable.');
    }

    private function write(string $line): void
    {
        file_put_contents($this->log, "\n" . $line . "\n", FILE_APPEND);
    }
}
