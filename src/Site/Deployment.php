<?php

declare(strict_types=1);

namespace App\Site;

use DateTimeImmutable;

final readonly class Deployment
{
    /** @param list<array{hash: string, author: string, date: string, message: string}> $commits added by it */
    public function __construct(
        public string $commit,
        public string $message,
        private string $action,
        public DateTimeImmutable $date,
        public array $commits,
    ) {
    }

    public function label(): string
    {
        return match (strtok($this->action, ' :')) {
            'clone' => 'Installation',
            'pull', 'merge' => 'Mise à jour',
            'commit' => 'Commit sur le serveur',
            'reset' => 'Changement de version',
            'checkout' => 'Changement de branche',
            default => $this->action,
        };
    }
}
