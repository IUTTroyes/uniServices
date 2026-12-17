<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261210143108 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // Version20261210150000 ajoute aussi cette colonne : chacune ne la crée que si elle manque.
        if (!$schema->getTable('personnel')->hasColumn('categorie')) {
            $this->addSql('ALTER TABLE personnel ADD categorie VARCHAR(15) DEFAULT NULL');
        }
    }

    public function down(Schema $schema): void
    {
        if ($schema->getTable('personnel')->hasColumn('categorie')) {
            $this->addSql('ALTER TABLE personnel DROP categorie');
        }
    }
}
