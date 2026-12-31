<?php

declare(strict_types=1);

namespace App\Site;

use DateTimeImmutable;

class Git
{
    public function __construct(private ProcessRunner $runner)
    {
    }

    /** @return list<string> */
    public function command(string $path, string ...$arguments): array
    {
        return ['git', '-c', 'safe.directory=' . $path, '-C', $path, ...array_values($arguments)];
    }

    public function read(string $path, string ...$arguments): ?string
    {
        return $this->runner->read($this->command($path, ...$arguments), $path);
    }

    /**
     * Every change of the deployed version, newest first, from the journal of Git itself:
     * the updates made by deploy.sh or by hand are there too.
     *
     * @return list<Deployment>
     */
    public function deployments(string $path, int $limit = 30): array
    {
        $lines = explode("\n", (string) $this->read(
            $path, 'reflog', 'show', 'HEAD', '--date=iso-strict', '--format=%H%x1f%gd%x1f%gs%x1f%s', '-n', (string) ($limit + 1),
        ));
        $entries = array_values(array_filter(
            array_map(static fn (string $line): array => explode("\x1f", $line, 4), $lines),
            static fn (array $entry): bool => count($entry) === 4 && preg_match('/@\{(.+)\}$/', $entry[1]) === 1,
        ));
        $deployments = [];

        foreach (array_slice($entries, 0, $limit) as $index => [$commit, $selector, $action, $message]) {
            $previous = $entries[$index + 1][0] ?? null;
            preg_match('/@\{(.+)\}$/', $selector, $date);
            $deployments[] = new Deployment(
                $commit,
                $message,
                $action,
                new DateTimeImmutable($date[1]),
                $previous !== null && $previous !== $commit ? $this->commits($path, $previous, $commit) : [],
            );
        }

        return $deployments;
    }

    /** Commits added between two versions. @return list<array{hash: string, author: string, date: string, message: string}> */
    public function commits(string $path, string $from, string $to, int $limit = 50): array
    {
        $output = $this->read($path, 'log', '-n', (string) $limit, '--format=%h%x1f%an%x1f%cI%x1f%s', $from . '..' . $to, '--');

        if ($output === null || $output === '') {
            return [];
        }

        return array_map(static function (string $line): array {
            [$hash, $author, $date, $message] = array_pad(explode("\x1f", $line, 4), 4, '');

            return ['hash' => $hash, 'author' => $author, 'date' => $date, 'message' => $message];
        }, explode("\n", $output));
    }

    /** Checks the branch on GitHub, or finds the default one. */
    public function resolveBranch(string $repository, string $branch): string
    {
        $output = $this->runner->read(['git', 'ls-remote', '--symref', '--', $repository, 'HEAD', 'refs/heads/*'], '/');

        if ($output === null) {
            throw new SiteException('Dépôt illisible : vérifie l’adresse, et que le dépôt est public.');
        }

        if ($branch === '' && preg_match('~^ref: refs/heads/(\S+)\s+HEAD$~m', $output, $match) === 1) {
            return $match[1];
        }

        preg_match_all('~\srefs/heads/(\S+)$~m', $output, $matches);

        if (!in_array($branch, $matches[1], true)) {
            throw new SiteException($matches[1] === []
                ? 'Ce dépôt est vide.'
                : sprintf('Branche introuvable. Branches du dépôt : %s.', implode(', ', $matches[1])));
        }

        return $branch;
    }
}
