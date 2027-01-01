<?php

declare(strict_types=1);

namespace DocumentBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Schéma de départ (MySQL), repris de la migration Version20261208145958 de main et découpé par package : chaque installation
 * ne crée que les tables de ses packages. Une base existante l'enregistre sans exécuter de requête.
 */
final class Version20261208145958 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Schéma de départ : DocumentBundle';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        if ($schema->hasTable('document')) {
            $this->write('Tables déjà présentes : rien à créer.');

            return;
        }

        $this->addSql('CREATE TABLE document (id INT AUTO_INCREMENT NOT NULL, titre VARCHAR(255) NOT NULL, description LONGTEXT DEFAULT NULL, filename VARCHAR(255) NOT NULL, mime_type VARCHAR(100) NOT NULL, file_size INT NOT NULL, type VARCHAR(50) NOT NULL, author VARCHAR(150) DEFAULT NULL, version VARCHAR(20) DEFAULT NULL, tags JSON DEFAULT NULL, is_favorite TINYINT NOT NULL, visibility VARCHAR(50) NOT NULL, created_at DATETIME(6) NOT NULL, updated_at DATETIME(6) NOT NULL, old_id INT DEFAULT NULL, partage_instance TINYINT DEFAULT 0 NOT NULL, category_id INT DEFAULT NULL, departement_id INT DEFAULT NULL, etablissement_id INT NOT NULL, INDEX IDX_D8698A7612469DE2 (category_id), INDEX IDX_D8698A76CCF9E01E (departement_id), INDEX IDX_D8698A76FF631228 (etablissement_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE document_category (id INT AUTO_INCREMENT NOT NULL, libelle VARCHAR(150) NOT NULL, icon VARCHAR(50) DEFAULT NULL, color VARCHAR(50) DEFAULT NULL, package_key VARCHAR(100) DEFAULT NULL, is_system TINYINT DEFAULT 0 NOT NULL, is_original TINYINT DEFAULT 0 NOT NULL, created_at DATETIME(6) NOT NULL, updated_at DATETIME(6) NOT NULL, old_id INT DEFAULT NULL, partage_instance TINYINT DEFAULT 0 NOT NULL, parent_id INT DEFAULT NULL, departement_id INT DEFAULT NULL, etablissement_id INT NOT NULL, INDEX IDX_898DE898727ACA70 (parent_id), INDEX IDX_898DE898CCF9E01E (departement_id), INDEX IDX_898DE898FF631228 (etablissement_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE document ADD CONSTRAINT FK_D8698A7612469DE2 FOREIGN KEY (category_id) REFERENCES document_category (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE document ADD CONSTRAINT FK_D8698A76CCF9E01E FOREIGN KEY (departement_id) REFERENCES structure_departement (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE document ADD CONSTRAINT FK_D8698A76FF631228 FOREIGN KEY (etablissement_id) REFERENCES etablissement (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE document_category ADD CONSTRAINT FK_898DE898727ACA70 FOREIGN KEY (parent_id) REFERENCES document_category (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE document_category ADD CONSTRAINT FK_898DE898CCF9E01E FOREIGN KEY (departement_id) REFERENCES structure_departement (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE document_category ADD CONSTRAINT FK_898DE898FF631228 FOREIGN KEY (etablissement_id) REFERENCES etablissement (id) ON DELETE RESTRICT');
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Le schéma de départ ne s’annule pas.');
    }
}
