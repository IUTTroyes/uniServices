<?php

declare(strict_types=1);

namespace DocumentBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Documents : compte déposant, autorisé à modifier son document.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE document ADD depose_par_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE document ADD CONSTRAINT FK_D8698A76DCFF0FC4 FOREIGN KEY (depose_par_id) REFERENCES personnel (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_D8698A76DCFF0FC4 ON document (depose_par_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE document DROP FOREIGN KEY FK_D8698A76DCFF0FC4');
        $this->addSql('DROP INDEX IDX_D8698A76DCFF0FC4 ON document');
        $this->addSql('ALTER TABLE document DROP depose_par_id');
    }
}
