<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * E-mail et téléphone du directeur de l'établissement et du président de l'université (variables des conventions).
 */
final class Version20261230100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute les coordonnées du directeur de l’établissement et du président de l’université.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE etablissement ADD directeur_email VARCHAR(180) DEFAULT NULL, ADD directeur_telephone VARCHAR(20) DEFAULT NULL, ADD universite_president_email VARCHAR(180) DEFAULT NULL, ADD universite_president_telephone VARCHAR(20) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE etablissement DROP directeur_email, DROP directeur_telephone, DROP universite_president_email, DROP universite_president_telephone');
    }
}
