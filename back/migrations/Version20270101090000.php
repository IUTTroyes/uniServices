<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Questionnaires : confirmation par le département des matières à évaluer.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE questionnaire_confirmation (id INT AUTO_INCREMENT NOT NULL, echeance DATE NOT NULL, proposition JSON NOT NULL, selection JSON NOT NULL, commentaire LONGTEXT DEFAULT NULL, demandee_le DATETIME(6) NOT NULL, relancee_le DATETIME(6) DEFAULT NULL, confirmee_le DATETIME(6) DEFAULT NULL, forcee_le DATETIME(6) DEFAULT NULL, questionnaire_id INT NOT NULL, semestre_id INT NOT NULL, confirmee_par_id INT DEFAULT NULL, forcee_par_id INT DEFAULT NULL, UNIQUE INDEX uniq_questionnaire_confirmation (questionnaire_id, semestre_id), INDEX IDX_73DA162ECE07E8FF (questionnaire_id), INDEX IDX_73DA162E5577AFDB (semestre_id), INDEX IDX_73DA162E985CCD7C (confirmee_par_id), INDEX IDX_73DA162ECB1E305A (forcee_par_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE questionnaire_confirmation ADD CONSTRAINT FK_73DA162ECE07E8FF FOREIGN KEY (questionnaire_id) REFERENCES questionnaire (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE questionnaire_confirmation ADD CONSTRAINT FK_73DA162E5577AFDB FOREIGN KEY (semestre_id) REFERENCES structure_semestre (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE questionnaire_confirmation ADD CONSTRAINT FK_73DA162E985CCD7C FOREIGN KEY (confirmee_par_id) REFERENCES personnel (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE questionnaire_confirmation ADD CONSTRAINT FK_73DA162ECB1E305A FOREIGN KEY (forcee_par_id) REFERENCES personnel (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE questionnaire_confirmation');
    }
}
