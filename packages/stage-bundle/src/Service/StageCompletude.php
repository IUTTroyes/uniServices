<?php

namespace StageBundle\Service;

use StageBundle\Entity\Stages\StageContact;
use StageBundle\Entity\Stages\StageEntreprise;
use StageBundle\Entity\Stages\StageEtudiant;

/**
 * Éléments qu'un étudiant doit renseigner avant d'envoyer sa demande de convention.
 * Un brouillon peut être incomplet ; le dépôt par l'étudiant ne le peut pas. Les règles légales (durées,
 * gratification) sont contrôlées à part, par StageReglesLegales.
 *
 * `etape` désigne l'étape du formulaire étudiant (1 : coordonnées, 2 : entreprise, 3 : stage et mission).
 */
final class StageCompletude
{
    /** @return list<array{etape: int, champ: string, libelle: string}> */
    public static function manques(StageEtudiant $stage): array
    {
        $manques = [];
        $controler = static function (int $etape, string $champ, string $libelle, bool $renseigne) use (&$manques): void {
            if (!$renseigne) {
                $manques[] = ['etape' => $etape, 'champ' => $champ, 'libelle' => $libelle];
            }
        };

        $etudiant = $stage->getEtudiant();
        $controler(1, 'etudiant.tel1', 'Téléphone personnel', self::rempli($etudiant?->getTel1()) || self::rempli($etudiant?->getTel2()));
        $controler(1, 'etudiant.mailPerso', 'E-mail personnel', self::rempli($etudiant?->getMailPerso()));

        $entreprise = $stage->getEntreprise();
        $controler(2, 'entreprise.raisonSociale', 'Raison sociale', self::rempli($entreprise?->getRaisonSociale()));
        $controler(2, 'entreprise.siret', 'Numéro SIRET (14 chiffres)', \strlen((string) StageEntreprise::normaliserSiret($entreprise?->getSiret())) === 14);
        $controler(2, 'entreprise.adresse', 'Adresse de l\'entreprise', self::rempli($entreprise?->getAdresse()?->toArray()['adresse'] ?? null));
        self::contact($controler, 'entreprise.responsable', 'du représentant légal', $entreprise?->getResponsable());
        self::contact($controler, 'tuteur', 'du maître de stage', $stage->getTuteur());

        $controler(3, 'dateDebutStage', 'Date de début', $stage->getDateDebutStage() !== null);
        $controler(3, 'dateFinStage', 'Date de fin', $stage->getDateFinStage() !== null);
        $controler(3, 'dureeHebdomadaire', 'Volume horaire hebdomadaire', $stage->getDureeHebdomadaire() > 0);
        $controler(3, 'sujetStage', 'Sujet du stage', self::rempli($stage->getSujetStage()));
        $controler(3, 'activites', 'Activités confiées', self::rempli($stage->getActivites()));

        return $manques;
    }

    /** L'étudiant a-t-il commencé à saisir ? (les valeurs préremplies ne comptent pas) */
    public static function saisieCommencee(StageEtudiant $stage): bool
    {
        return $stage->getEntreprise() !== null || self::rempli($stage->getSujetStage()) || self::rempli($stage->getActivites());
    }

    private static function contact(\Closure $controler, string $chemin, string $qui, ?StageContact $contact): void
    {
        foreach ([
            'civilite' => ['Civilité', $contact?->getCivilite()],
            'prenom' => ['Prénom', $contact?->getPrenom()],
            'nom' => ['Nom', $contact?->getNom()],
            'fonction' => ['Fonction', $contact?->getFonction()],
            'email' => ['E-mail', $contact?->getEmail()],
            'telephone' => ['Téléphone', $contact?->getTelephone()],
        ] as $champ => [$libelle, $valeur]) {
            $controler(2, $chemin.'.'.$champ, $libelle.' '.$qui, self::rempli($valeur));
        }
    }

    private static function rempli(?string $valeur): bool
    {
        return trim((string) $valeur) !== '';
    }
}
