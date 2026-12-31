<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\OperationRepository;
use App\Site\Enum\OperationStatus;
use App\Site\Enum\OperationType;
use DateTimeImmutable;
use NeoPHP\Package\Orm\Mapping as ORM;

/** Something done to a site by a background process: src/Site/SiteOperator.php. */
#[ORM\Entity(table: 'site_operation', repository: OperationRepository::class)]
class Operation
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private string $domain;

    #[ORM\Column(length: 20)]
    private OperationType $type;

    #[ORM\Column(length: 20)]
    private OperationStatus $status = OperationStatus::Pending;

    /** Only for a creation. */
    #[ORM\Column(nullable: true)]
    private ?string $repository;

    /** Only for a creation. */
    #[ORM\Column(nullable: true)]
    private ?string $branch;

    #[ORM\Column]
    private bool $migrations;

    /** Command or SQL query typed by the administrator. */
    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $command;

    /** Commits before and after a deployment. */
    #[ORM\Column(length: 40, nullable: true)]
    private ?string $fromCommit = null;

    #[ORM\Column(length: 40, nullable: true)]
    private ?string $toCommit = null;

    #[ORM\Column(length: 180)]
    private string $author;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $finishedAt = null;

    public function __construct(
        OperationType $type,
        string $domain,
        string $author,
        ?string $repository = null,
        ?string $branch = null,
        bool $migrations = false,
        ?string $command = null,
    ) {
        $this->type = $type;
        $this->domain = $domain;
        $this->author = $author;
        $this->repository = $repository;
        $this->branch = $branch;
        $this->migrations = $migrations;
        $this->command = $command;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDomain(): string
    {
        return $this->domain;
    }

    public function getType(): OperationType
    {
        return $this->type;
    }

    public function getStatus(): OperationStatus
    {
        return $this->status;
    }

    public function getRepository(): ?string
    {
        return $this->repository;
    }

    public function getBranch(): ?string
    {
        return $this->branch;
    }

    public function hasMigrations(): bool
    {
        return $this->migrations;
    }

    public function getCommand(): ?string
    {
        return $this->command;
    }

    public function getFromCommit(): ?string
    {
        return $this->fromCommit;
    }

    public function getToCommit(): ?string
    {
        return $this->toCommit;
    }

    public function deployed(?string $from, ?string $to): void
    {
        $this->fromCommit = $from;
        $this->toCommit = $to;
    }

    public function getAuthor(): string
    {
        return $this->author;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getFinishedAt(): ?DateTimeImmutable
    {
        return $this->finishedAt;
    }

    public function start(): void
    {
        $this->status = OperationStatus::Running;
    }

    public function finish(bool $success): void
    {
        $this->status = $success ? OperationStatus::Success : OperationStatus::Failed;
        $this->finishedAt = new DateTimeImmutable();
    }
}
