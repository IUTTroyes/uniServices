<?php

declare(strict_types=1);

namespace StageBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270102100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Stages : motif de dispense sur le dossier étudiant.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE stage_etudiant ADD motif_dispense VARCHAR(255) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE stage_etudiant DROP motif_dispense');
    }
}
