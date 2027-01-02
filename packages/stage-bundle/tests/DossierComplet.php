<?php

namespace StageBundle\Tests;

use StageBundle\Entity\Stages\StageContact;
use StageBundle\Entity\Stages\StageEntreprise;
use StageBundle\Entity\Stages\StageEtudiant;

/** Remplit tout ce qu'un étudiant doit renseigner avant d'envoyer sa demande. */
final class DossierComplet
{
    public static function remplir(StageEtudiant $stage): StageEtudiant
    {
        $contact = static fn (): StageContact => (new StageContact())->setCivilite('Mme')->setPrenom('Camille')->setNom('Martin')
            ->setFonction('DRH')->setEmail('rh@exemple.test')->setTelephone('0325000000');
        $stage->getEtudiant()?->setTel1('0600000000')->setMailPerso('perso@exemple.test');

        return $stage
            ->setEntreprise((new StageEntreprise())->setRaisonSociale('Exemple SA')->setSiret('98765432100012')
                ->setAdresse(['adresse' => '1 rue de l\'Exemple', 'codePostal' => '10000', 'ville' => 'Troyes'])->setResponsable($contact()))
            ->setTuteur($contact())
            ->setDateDebutStage($stage->getDateDebutStage() ?? new \DateTime('2027-04-05'))
            ->setDateFinStage($stage->getDateFinStage() ?? new \DateTime('2027-05-28'))
            ->setSujetStage($stage->getSujetStage() ?: 'Sujet')
            ->setActivites('Activités');
    }
}
