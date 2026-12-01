<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Level 4: editions created from incomplete Open Library data are flagged « à compléter ».
 */
final class Version20261201191548 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add edition.to_complete (Open Library import)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE edition ADD to_complete TINYINT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE edition DROP to_complete');
    }
}
