<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Questionnaires : publication des résultats aux départements par le référent qualité.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE questionnaire ADD publie_departements_le DATETIME(6) DEFAULT NULL");
        // Les résultats déjà diffusés restent ouverts aux départements.
        $this->addSql('UPDATE questionnaire SET publie_departements_le = resultats_publies_le');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE questionnaire DROP publie_departements_le');
    }
}
