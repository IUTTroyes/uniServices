<?php

declare(strict_types=1);

namespace DocumentBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Documents : ciblage par semestre (étudiants) et par type de personnel.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE document ADD types_personnel JSON DEFAULT NULL');
        $this->addSql('CREATE TABLE document_semestre (document_id INT NOT NULL, structure_semestre_id INT NOT NULL, INDEX IDX_FEA97EE5C33F7837 (document_id), INDEX IDX_FEA97EE5C4218D78 (structure_semestre_id), PRIMARY KEY (document_id, structure_semestre_id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE document_semestre ADD CONSTRAINT FK_FEA97EE5C33F7837 FOREIGN KEY (document_id) REFERENCES document (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE document_semestre ADD CONSTRAINT FK_FEA97EE5C4218D78 FOREIGN KEY (structure_semestre_id) REFERENCES structure_semestre (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE document_semestre');
        $this->addSql('ALTER TABLE document DROP types_personnel');
    }
}
