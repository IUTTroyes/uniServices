<?php

declare(strict_types=1);

namespace StageBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Périodes de stage en brouillon : dates facultatives, auteur enregistré. Les périodes existantes restent publiées. */
final class Version20270102090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Stage : périodes en brouillon';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE stage_periode ADD brouillon TINYINT DEFAULT 0 NOT NULL, ADD auteur_id INT DEFAULT NULL, CHANGE date_debut date_debut DATETIME(6) DEFAULT NULL, CHANGE date_fin date_fin DATETIME(6) DEFAULT NULL');
        $this->addSql('ALTER TABLE stage_periode ADD CONSTRAINT FK_193A6DBE60BB6FE6 FOREIGN KEY (auteur_id) REFERENCES personnel (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_193A6DBE60BB6FE6 ON stage_periode (auteur_id)');
    }

    public function down(Schema $schema): void
    {
        // Les dates redeviennent obligatoires : les brouillons sans date doivent être complétés ou supprimés avant.
        $this->abortIf((int) $this->connection->fetchOne('SELECT COUNT(*) FROM stage_periode WHERE date_debut IS NULL OR date_fin IS NULL') > 0, 'Des brouillons sans date existent.');
        $this->addSql('ALTER TABLE stage_periode DROP FOREIGN KEY FK_193A6DBE60BB6FE6');
        $this->addSql('DROP INDEX IDX_193A6DBE60BB6FE6 ON stage_periode');
        $this->addSql('ALTER TABLE stage_periode DROP brouillon, DROP auteur_id, CHANGE date_debut date_debut DATETIME(6) NOT NULL, CHANGE date_fin date_fin DATETIME(6) NOT NULL');
    }
}
