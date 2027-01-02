<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261218100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute scol_enseignement.mccc (modalités de contrôle publiées par ORéOF, structure libre)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE scol_enseignement ADD mccc JSON DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE scol_enseignement DROP mccc');
    }
}
