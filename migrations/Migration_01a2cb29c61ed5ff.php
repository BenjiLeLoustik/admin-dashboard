<?php

declare(strict_types=1);

namespace Migrations;

use NeoPHP\Package\Orm\Contract\AbstractMigration;

class Migration_01a2cb29c61ed5ff extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(): void
    {
        $this->abortIf($this->getPlatformName() !== 'sqlite', 'This migration was generated for sqlite.');

        $this->addSql('CREATE TABLE "user" ("id" INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, "email" VARCHAR(180) NOT NULL, "roles" JSON NOT NULL, "password" VARCHAR(255) NOT NULL)');
        $this->addSql('CREATE UNIQUE INDEX "UNIQ_B06F65EE32AF150F" ON "user" ("email")');
    }

    public function down(): void
    {
        $this->abortIf($this->getPlatformName() !== 'sqlite', 'This migration was generated for sqlite.');

        $this->addSql('DROP TABLE "user"');
    }
}
