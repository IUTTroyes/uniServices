<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Contraintes d'emploi du temps par semestre supprimées (entité EdtContraintesSemestre retirée). */
final class Version20261210100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Supprime la table edt_contraintes_semestre';
    }

    public function up(Schema $schema): void
    {
        $this->skipIf(!$schema->hasTable('edt_contraintes_semestre'), 'Table déjà absente.');
        $this->addSql('DROP TABLE edt_contraintes_semestre');
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Les contraintes supprimées ne sont pas restaurées.');
    }
}
