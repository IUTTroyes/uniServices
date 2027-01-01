<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Questionnaires : retour aux répondants « Vous avez dit, nous avons fait ».
 */
final class Version20261231090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Crée la table questionnaire_restitution (« Vous avez dit, nous avons fait »).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE questionnaire_restitution (id INT AUTO_INCREMENT NOT NULL, questionnaire_id INT NOT NULL, points JSON NOT NULL, publie_le DATETIME(6) DEFAULT NULL, modifie_le DATETIME(6) NOT NULL, UNIQUE INDEX UNIQ_C68CFABDCE07E8FF (questionnaire_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE questionnaire_restitution ADD CONSTRAINT FK_C68CFABDCE07E8FF FOREIGN KEY (questionnaire_id) REFERENCES questionnaire (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE questionnaire_restitution');
    }
}
