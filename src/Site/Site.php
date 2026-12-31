<?php

declare(strict_types=1);

namespace App\Site;

use DateTimeImmutable;

final readonly class Site
{
    public function __construct(
        public string $domain,
        public string $path,
        /** The main domain and this administration cannot be deleted. */
        public bool $protected,
        /** Has bin/neo: migrations, assets and cache are available. */
        public bool $neophp,
        public ?string $repository = null,
        public ?string $branch = null,
        public ?string $commit = null,
        public ?string $message = null,
        public ?DateTimeImmutable $committedAt = null,
    ) {
    }

    public function url(): string
    {
        return 'https://' . $this->domain;
    }

    /** False when the directory is not a Git checkout on a branch: it can only be displayed. */
    public function updatable(): bool
    {
        return $this->repository !== null && $this->branch !== null && $this->commit !== null;
    }
}
