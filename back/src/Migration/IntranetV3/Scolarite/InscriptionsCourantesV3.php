<?php

declare(strict_types=1);

namespace App\Migration\IntranetV3\Scolarite;

/**
 * Semestres d'inscription de l'année active, selon la règle V3
 * (App\Classes\GetSemestreEtudiant) : la table de liaison
 * etudiant_semestre_annee pour l'année, à défaut la clé etudiant.semestre_id.
 * La table `scolarite` ne les contient que partiellement.
 *
 * Seuls les semestres actifs sont retenus. La table etudiant_semestre, sans
 * année et dépréciée en V3, n'est pas lue.
 */
final class InscriptionsCourantesV3
{
    public const SQL = <<<'SQL'
SELECT x.etudiant_id, x.semestre_id, x.annee_universitaire_id, 'etudiant_semestre_annee' AS origine
FROM etudiant_semestre_annee x
INNER JOIN annee_universitaire au ON au.id = x.annee_universitaire_id AND au.annee = 2026 AND au.active = 1
INNER JOIN semestre s ON s.id = x.semestre_id AND s.actif = 1
UNION ALL
SELECT e.id AS etudiant_id, e.semestre_id, au.id AS annee_universitaire_id, 'etudiant.semestre_id' AS origine
FROM etudiant e
INNER JOIN semestre s ON s.id = e.semestre_id AND s.actif = 1
INNER JOIN annee_universitaire au ON au.annee = 2026 AND au.active = 1
WHERE e.annee_sortie = 0
  AND NOT EXISTS (
      SELECT 1
      FROM etudiant_semestre_annee x
      INNER JOIN semestre sx ON sx.id = x.semestre_id AND sx.actif = 1
      WHERE x.etudiant_id = e.id AND x.annee_universitaire_id = au.id
  )
SQL;

    /**
     * Lignes de `scolarite`, complétées des inscriptions courantes qui n'y
     * figurent pas. Ces dernières n'ont ni id, ni résultats, ni diffusion.
     */
    public static function lignesScolariteSql(): string
    {
        return sprintf(<<<'SQL'
SELECT sc.id, sc.etudiant_id, sc.semestre_id, sc.annee_universitaire_id, sc.ordre,
       sc.moyenne, sc.nb_absences, sc.commentaire, sc.diffuse, NULL AS origine
FROM scolarite sc
UNION ALL
SELECT NULL, i.etudiant_id, i.semestre_id, i.annee_universitaire_id,
       COALESCE((SELECT MAX(p.ordre) FROM scolarite p WHERE p.etudiant_id = i.etudiant_id), 0) + 1,
       NULL, 0, NULL, NULL, i.origine
FROM (%s) i
WHERE NOT EXISTS (
    SELECT 1 FROM scolarite d
    WHERE d.etudiant_id = i.etudiant_id
      AND d.semestre_id = i.semestre_id
      AND d.annee_universitaire_id = i.annee_universitaire_id
)
SQL, self::SQL);
    }
}
