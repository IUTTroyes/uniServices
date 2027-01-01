<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Questionnaires aux tuteurs d\'entreprise : couples tuteur/étudiant et lien groupé par tuteur.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE questionnaire_tuteur_sujet (id INT AUTO_INCREMENT NOT NULL, invitation_id INT DEFAULT NULL, questionnaire_id INT NOT NULL, semestre_id INT NOT NULL, tuteur_email VARCHAR(180) NOT NULL, tuteur_nom VARCHAR(100) NOT NULL, tuteur_prenom VARCHAR(100) NOT NULL, etudiant_nom VARCHAR(100) NOT NULL, etudiant_prenom VARCHAR(100) NOT NULL, entreprise VARCHAR(180) DEFAULT NULL, UNIQUE INDEX UNIQ_QTS_INVITATION (invitation_id), INDEX IDX_QTS_QUESTIONNAIRE (questionnaire_id), INDEX IDX_QTS_SEMESTRE (semestre_id), UNIQUE INDEX uniq_quest_tuteur_sujet (questionnaire_id, tuteur_email, etudiant_nom, etudiant_prenom), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE questionnaire_tuteur_acces (id INT AUTO_INCREMENT NOT NULL, jeton VARCHAR(64) NOT NULL, expire_le DATETIME NOT NULL, email VARCHAR(180) NOT NULL, UNIQUE INDEX UNIQ_QTA_JETON (jeton), UNIQUE INDEX UNIQ_QTA_EMAIL (email), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE questionnaire_tuteur_sujet ADD CONSTRAINT FK_QTS_INVITATION FOREIGN KEY (invitation_id) REFERENCES questionnaire_invitation (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE questionnaire_tuteur_sujet ADD CONSTRAINT FK_QTS_QUESTIONNAIRE FOREIGN KEY (questionnaire_id) REFERENCES questionnaire (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE questionnaire_tuteur_sujet ADD CONSTRAINT FK_QTS_SEMESTRE FOREIGN KEY (semestre_id) REFERENCES structure_semestre (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE questionnaire_tuteur_sujet');
        $this->addSql('DROP TABLE questionnaire_tuteur_acces');
    }
}
