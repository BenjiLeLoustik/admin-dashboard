<?php

declare(strict_types=1);

namespace Migrations;

use NeoPHP\Package\Orm\Contract\AbstractMigration;

class Migration_01a2cb5ff4688e53 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(): void
    {
        $this->abortIf($this->getPlatformName() !== 'sqlite', 'This migration was generated for sqlite.');

        $this->addSql('CREATE TABLE "__temp__site_operation" ("id" INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, "domain" VARCHAR(255) NOT NULL, "type" VARCHAR(20) NOT NULL, "status" VARCHAR(20) NOT NULL, "repository" VARCHAR(255) DEFAULT NULL, "branch" VARCHAR(255) DEFAULT NULL, "migrations" BOOLEAN NOT NULL, "command" CLOB DEFAULT NULL, "from_commit" VARCHAR(40) DEFAULT NULL, "to_commit" VARCHAR(40) DEFAULT NULL, "author" VARCHAR(180) NOT NULL, "created_at" DATETIME NOT NULL, "finished_at" DATETIME DEFAULT NULL)');
        $this->addSql('INSERT INTO "__temp__site_operation" ("id", "domain", "type", "status", "repository", "branch", "migrations", "author", "created_at", "finished_at") SELECT "id", "domain", "type", "status", "repository", "branch", "migrations", "author", "created_at", "finished_at" FROM "site_operation"');
        $this->addSql('DROP TABLE "site_operation"');
        $this->addSql('ALTER TABLE "__temp__site_operation" RENAME TO "site_operation"');
    }

    public function down(): void
    {
        $this->abortIf($this->getPlatformName() !== 'sqlite', 'This migration was generated for sqlite.');

        $this->addSql('CREATE TABLE "__temp__site_operation" ("id" INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, "domain" VARCHAR(255) NOT NULL, "type" VARCHAR(20) NOT NULL, "status" VARCHAR(20) NOT NULL, "repository" VARCHAR(255) DEFAULT NULL, "branch" VARCHAR(255) DEFAULT NULL, "migrations" BOOLEAN NOT NULL, "author" VARCHAR(180) NOT NULL, "created_at" DATETIME NOT NULL, "finished_at" DATETIME DEFAULT NULL)');
        $this->addSql('INSERT INTO "__temp__site_operation" ("id", "domain", "type", "status", "repository", "branch", "migrations", "author", "created_at", "finished_at") SELECT "id", "domain", "type", "status", "repository", "branch", "migrations", "author", "created_at", "finished_at" FROM "site_operation"');
        $this->addSql('DROP TABLE "site_operation"');
        $this->addSql('ALTER TABLE "__temp__site_operation" RENAME TO "site_operation"');
    }
}
