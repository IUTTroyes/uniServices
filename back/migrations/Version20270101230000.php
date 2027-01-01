<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101230000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Finances : historique des demandes, enveloppes budgétaires, réglage des notifications.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE finance_historique (id INT AUTO_INCREMENT NOT NULL, auteur_nom VARCHAR(255) NOT NULL, action VARCHAR(40) NOT NULL, libelle VARCHAR(255) NOT NULL, statut VARCHAR(30) NOT NULL, commentaire LONGTEXT DEFAULT NULL, date DATETIME(6) NOT NULL, bon_commande_id INT NOT NULL, auteur_id INT DEFAULT NULL, INDEX IDX_DF046E35B4B54061 (bon_commande_id), INDEX IDX_DF046E3560BB6FE6 (auteur_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE finance_notification_reglage (type VARCHAR(60) NOT NULL, actif TINYINT NOT NULL, PRIMARY KEY (type)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE finance_budget (id INT AUTO_INCREMENT NOT NULL, annee SMALLINT NOT NULL, montant NUMERIC(12, 2) NOT NULL, departement_id INT DEFAULT NULL, service_id INT DEFAULT NULL, UNIQUE INDEX uniq_finance_budget_departement (annee, departement_id), UNIQUE INDEX uniq_finance_budget_service (annee, service_id), INDEX IDX_599D73FBCCF9E01E (departement_id), INDEX IDX_599D73FBED5CA9E6 (service_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE finance_historique ADD CONSTRAINT FK_DF046E35B4B54061 FOREIGN KEY (bon_commande_id) REFERENCES finance_bon_commande (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE finance_historique ADD CONSTRAINT FK_DF046E3560BB6FE6 FOREIGN KEY (auteur_id) REFERENCES personnel (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE finance_budget ADD CONSTRAINT FK_599D73FBCCF9E01E FOREIGN KEY (departement_id) REFERENCES structure_departement (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE finance_budget ADD CONSTRAINT FK_599D73FBED5CA9E6 FOREIGN KEY (service_id) REFERENCES structure_service (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE finance_bon_commande ADD date_dernier_mouvement DATETIME(6) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE finance_historique');
        $this->addSql('DROP TABLE finance_budget');
        $this->addSql('DROP TABLE finance_notification_reglage');
        $this->addSql('ALTER TABLE finance_bon_commande DROP date_dernier_mouvement');
    }
}
