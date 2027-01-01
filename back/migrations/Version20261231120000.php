<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Accessibilité : préférences d’affichage de chaque personne.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE preference_affichage (id INT AUTO_INCREMENT NOT NULL, theme VARCHAR(10) DEFAULT NULL, taille_texte VARCHAR(12) NOT NULL, liens_soulignes TINYINT NOT NULL, espacement_texte TINYINT NOT NULL, reduire_animations TINYINT NOT NULL, personnel_id INT DEFAULT NULL, etudiant_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_D8047BC51C109075 (personnel_id), UNIQUE INDEX UNIQ_D8047BC5DDEAB1A3 (etudiant_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE preference_affichage ADD CONSTRAINT FK_D8047BC51C109075 FOREIGN KEY (personnel_id) REFERENCES personnel (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE preference_affichage ADD CONSTRAINT FK_D8047BC5DDEAB1A3 FOREIGN KEY (etudiant_id) REFERENCES etudiant (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE preference_affichage');
    }
}
