<?php

declare(strict_types=1);

namespace Migrations;

use NeoPHP\Package\Orm\Contract\AbstractMigration;

class Migration_01a2cb530eb8bbc6 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(): void
    {
        $this->abortIf($this->getPlatformName() !== 'sqlite', 'This migration was generated for sqlite.');

        $this->addSql('CREATE TABLE "site_operation" ("id" INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, "domain" VARCHAR(255) NOT NULL, "type" VARCHAR(20) NOT NULL, "status" VARCHAR(20) NOT NULL, "repository" VARCHAR(255) DEFAULT NULL, "branch" VARCHAR(255) DEFAULT NULL, "migrations" BOOLEAN NOT NULL, "author" VARCHAR(180) NOT NULL, "created_at" DATETIME NOT NULL, "finished_at" DATETIME DEFAULT NULL)');
    }

    public function down(): void
    {
        $this->abortIf($this->getPlatformName() !== 'sqlite', 'This migration was generated for sqlite.');

        $this->addSql('DROP TABLE "site_operation"');
    }
}
