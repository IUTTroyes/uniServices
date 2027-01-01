<?php

declare(strict_types=1);

namespace DocumentBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Documents : favoris propres à chaque compte, à la place du favori commun (abandonné).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE document_favori (id INT AUTO_INCREMENT NOT NULL, document_id INT NOT NULL, personnel_id INT DEFAULT NULL, etudiant_id INT DEFAULT NULL, UNIQUE INDEX uniq_document_favori_personnel (document_id, personnel_id), UNIQUE INDEX uniq_document_favori_etudiant (document_id, etudiant_id), INDEX IDX_51E713AAC33F7837 (document_id), INDEX IDX_51E713AA1C109075 (personnel_id), INDEX IDX_51E713AADDEAB1A3 (etudiant_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE document_favori ADD CONSTRAINT FK_51E713AAC33F7837 FOREIGN KEY (document_id) REFERENCES document (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE document_favori ADD CONSTRAINT FK_51E713AA1C109075 FOREIGN KEY (personnel_id) REFERENCES personnel (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE document_favori ADD CONSTRAINT FK_51E713AADDEAB1A3 FOREIGN KEY (etudiant_id) REFERENCES etudiant (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE document DROP is_favorite');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE document_favori');
        $this->addSql('ALTER TABLE document ADD is_favorite TINYINT(1) DEFAULT 0 NOT NULL');
    }
}
