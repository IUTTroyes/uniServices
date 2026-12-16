<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Retrait de Correcto : ce n'était qu'un outil externe déclaré dans le portail, jamais un module (ModuleCatalog).
 * Retire la valeur « correcto » (sans tenir compte de la casse) des listes de packages et d'applications, et la clé
 * « correcto » de l'activation des modules. Idempotente : sans valeur restante, aucune ligne n'est modifiée.
 */
final class Version20261216090000 extends AbstractMigration
{
    /** Colonnes JSON contenant une liste de packages ou d'applications. */
    private const LISTES = [
        'structure_departement_personnel' => 'packages',
        'personnel_etablissement' => 'packages',
        'personnel_service' => 'packages',
        'personnel' => 'instance_packages',
        'etudiant_scolarite' => 'packages',
        'etudiant' => 'applications',
    ];

    /** Colonnes JSON contenant l'activation des modules (objet clé de module → booléen). */
    private const ACTIVATIONS = [
        'etablissement' => 'bundles',
        'instance_configuration' => 'bundles',
    ];

    public function getDescription(): string
    {
        return 'Retire le package « correcto » (outil externe supprimé) des listes de packages et de l’activation des modules.';
    }

    public function up(Schema $schema): void
    {
        foreach (self::LISTES as $table => $colonne) {
            $this->addSql(sprintf(
                "UPDATE %1\$s t SET t.%2\$s = (
                    SELECT COALESCE(JSON_ARRAYAGG(jt.valeur), JSON_ARRAY())
                    FROM JSON_TABLE(t.%2\$s, '\$[*]' COLUMNS (valeur VARCHAR(100) PATH '\$')) jt
                    WHERE LOWER(jt.valeur) <> 'correcto'
                )
                WHERE JSON_TYPE(t.%2\$s) = 'ARRAY' AND LOWER(CAST(t.%2\$s AS CHAR)) LIKE '%%\"correcto\"%%'",
                $table,
                $colonne,
            ));
        }
        foreach (self::ACTIVATIONS as $table => $colonne) {
            $this->addSql(sprintf(
                "UPDATE %1\$s SET %2\$s = JSON_REMOVE(%2\$s, '\$.correcto') WHERE JSON_TYPE(%2\$s) = 'OBJECT' AND JSON_CONTAINS_PATH(%2\$s, 'one', '\$.correcto')",
                $table,
                $colonne,
            ));
        }
    }

    public function down(Schema $schema): void
    {
        // Les valeurs retirées ne sont pas restaurées : Correcto n'est plus déclaré dans l'application.
    }
}
