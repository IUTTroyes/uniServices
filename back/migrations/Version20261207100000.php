<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Statut actif/inactif des services (StructureService::$actif). Ignorée si la colonne existe déjà
 * (bases locales mises à jour par doctrine:schema:update avant la création de ce fichier).
 */
final class Version20261207100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute la colonne structure_service.actif (services activables/désactivables).';
    }

    public function up(Schema $schema): void
    {
        $this->skipIf($schema->getTable('structure_service')->hasColumn('actif'), 'La colonne structure_service.actif existe déjà.');
        $this->addSql('ALTER TABLE structure_service ADD actif TINYINT(1) DEFAULT 1 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE structure_service DROP actif');
    }
}
