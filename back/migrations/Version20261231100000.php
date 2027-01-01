<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Questionnaires : modération des commentaires libres.
 */
final class Version20261231100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute la modération des commentaires de questionnaire (version masquée, analyse, signalements).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE questionnaire_signalement (id INT AUTO_INCREMENT NOT NULL, categorie VARCHAR(40) NOT NULL, motif LONGTEXT DEFAULT NULL, extraits JSON NOT NULL, statut VARCHAR(20) NOT NULL, decide_le DATETIME(6) DEFAULT NULL, answer_id INT NOT NULL, decide_par_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_7D918B34AA334807 (answer_id), INDEX IDX_7D918B342E54F2F1 (decide_par_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE questionnaire_signalement ADD CONSTRAINT FK_7D918B34AA334807 FOREIGN KEY (answer_id) REFERENCES questionnaire_answer (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE questionnaire_signalement ADD CONSTRAINT FK_7D918B342E54F2F1 FOREIGN KEY (decide_par_id) REFERENCES personnel (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE questionnaire_answer ADD valeur_masquee LONGTEXT DEFAULT NULL, ADD analyse_le DATETIME(6) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE questionnaire_signalement');
        $this->addSql('ALTER TABLE questionnaire_answer DROP valeur_masquee, DROP analyse_le');
    }
}
