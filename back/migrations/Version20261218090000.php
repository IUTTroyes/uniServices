<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** L'identifiant ORéOF d'un parcours change chaque année : il est porté par le PN (diplôme × année), plus par le diplôme. */
final class Version20261218090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Déplace cle_oreof de structure_diplome vers structure_pn (identifiant du parcours ORéOF pour l\'année du PN)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE structure_pn ADD cle_oreof INT DEFAULT NULL');
        $this->addSql('ALTER TABLE structure_diplome DROP cle_oreof');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE structure_pn DROP cle_oreof');
        $this->addSql('ALTER TABLE structure_diplome ADD cle_oreof INT DEFAULT NULL');
    }
}
