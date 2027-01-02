<?php

namespace StageBundle\Tests\Api;

use StageBundle\Entity\Stages\StageContact;
use StageBundle\Entity\Stages\StageEntreprise;
use StageBundle\Entity\Stages\StageEtudiant;
use StageBundle\Enum\EtatStageEnum;
use StageBundle\Tests\DossierComplet;

/** Droits et règles sur /api/stage_etudiants. */
class StageEtudiantApiTest extends StageApiTestCase
{
    public function testUnAnonymeNaAccesAAucunDossier(): void
    {
        $periode = $this->periode($this->departement());
        $dossier = $this->dossier($periode, $this->etudiant());
        $this->enregistrer();

        self::assertSame(401, $this->requete('GET', '/api/stage_etudiants/'.$dossier->getId())->getStatusCode());
        self::assertContains($this->requete('GET', '/api/stage_etudiants')->getStatusCode(), [401, 403]);
    }

    public function testChacunNeVoitQueSesDossiers(): void
    {
        $deptA = $this->departement('A');
        $deptB = $this->departement('B');
        $gestionnaireA = $this->personnel($deptA, ['ROLE_STAGE_MANAGER']);
        $tuteur = $this->personnel($deptB);
        $alice = $this->etudiant();
        $bob = $this->etudiant();
        $dossierA = $this->dossier($this->periode($deptA), $alice, EtatStageEnum::DEPOSE);
        $dossierB = $this->dossier($this->periode($deptB), $bob, EtatStageEnum::DEPOSE, $tuteur);
        $this->enregistrer();

        $ids = fn ($user) => array_column($this->json($this->requete('GET', '/api/stage_etudiants?pagination=false', $user)), 'id');

        self::assertSame([$dossierA->getId()], $ids($alice), 'un étudiant ne voit que son dossier');
        self::assertSame([$dossierB->getId()], $ids($tuteur), 'un tuteur ne voit que ses stagiaires');
        self::assertContains($dossierA->getId(), $ids($gestionnaireA));
        self::assertNotContains($dossierB->getId(), $ids($gestionnaireA), 'le gestionnaire ne voit pas un autre département');

        self::assertSame(403, $this->requete('GET', '/api/stage_etudiants/'.$dossierB->getId(), $alice)->getStatusCode());
        self::assertSame(403, $this->requete('GET', '/api/stage_etudiants/'.$dossierB->getId(), $gestionnaireA)->getStatusCode());
        self::assertSame(200, $this->requete('GET', '/api/stage_etudiants/'.$dossierB->getId(), $tuteur)->getStatusCode());
    }

    public function testLeGestionnaireValideEtLesDatesSontPoseesParLeServeur(): void
    {
        $dept = $this->departement();
        $gestionnaire = $this->personnel($dept, ['ROLE_STAGE_MANAGER']);
        $dossier = $this->dossier($this->periode($dept), $this->etudiant(), EtatStageEnum::DEPOSE);
        $this->enregistrer();

        $reponse = $this->requete('PATCH', '/api/stage_etudiants/'.$dossier->getId(), $gestionnaire, [
            'etatStage' => EtatStageEnum::VALIDE->value,
            'dateValidation' => '2000-01-01T00:00:00+00:00', // ignorée : posée par le serveur
        ]);

        self::assertSame(200, $reponse->getStatusCode(), (string) $reponse->getContent());
        $donnees = $this->json($reponse);
        self::assertSame(EtatStageEnum::VALIDE->value, $donnees['etatStage']);
        self::assertStringStartsWith(date('Y-m-d'), (string) $donnees['dateValidation']);
        self::assertContains(EtatStageEnum::CONVENTION_IMPRIMEE->value, $donnees['transitionsPossibles']);
    }

    public function testUneTransitionImpossibleEstRefusee(): void
    {
        $dept = $this->departement();
        $gestionnaire = $this->personnel($dept, ['ROLE_STAGE_MANAGER']);
        $dossier = $this->dossier($this->periode($dept), $this->etudiant(), EtatStageEnum::REFUS);
        $this->enregistrer();

        $reponse = $this->requete('PATCH', '/api/stage_etudiants/'.$dossier->getId(), $gestionnaire, ['etatStage' => EtatStageEnum::CONVENTION_RECUE->value]);
        self::assertSame(422, $reponse->getStatusCode());
    }

    public function testLEtudiantDeposeMaisNePeutNiSeValiderNiSeNoter(): void
    {
        $dept = $this->departement();
        $alice = $this->etudiant();
        $dossier = DossierComplet::remplir($this->dossier($this->periode($dept), $alice));
        $this->enregistrer();
        $url = '/api/stage_etudiants/'.$dossier->getId();

        self::assertSame(403, $this->requete('PATCH', $url, $alice, ['etatStage' => EtatStageEnum::VALIDE->value])->getStatusCode());
        self::assertSame(403, $this->requete('PATCH', $url, $alice, ['evaluationNote' => 20])->getStatusCode());

        $depot = $this->requete('PATCH', $url, $alice, ['etatStage' => EtatStageEnum::DEPOSE->value, 'sujetStage' => 'Développement web']);
        self::assertSame(200, $depot->getStatusCode(), (string) $depot->getContent());
        self::assertNotNull($this->json($depot)['dateDepotFormulaire']);
    }

    public function testUnBrouillonResteIncompletJusquALEnvoi(): void
    {
        $dept = $this->departement();
        $alice = $this->etudiant();
        $gestionnaire = $this->personnel($dept, ['ROLE_STAGE_MANAGER']);
        $dossier = $this->dossier($this->periode($dept), $alice);
        $this->enregistrer();
        $url = '/api/stage_etudiants/'.$dossier->getId();

        $brouillon = $this->requete('PATCH', $url, $alice, ['sujetStage' => 'Développement web']);
        self::assertSame(200, $brouillon->getStatusCode(), (string) $brouillon->getContent());
        self::assertSame(EtatStageEnum::AUTORISE->value, $this->json($brouillon)['etatStage']);

        $vu = $this->json($this->requete('GET', $url, $gestionnaire));
        self::assertTrue($vu['saisieCommencee']);
        self::assertContains('entreprise.raisonSociale', array_column($vu['elementsManquants'], 'champ'));

        $depot = $this->requete('PATCH', $url, $alice, ['etatStage' => EtatStageEnum::DEPOSE->value]);
        self::assertSame(422, $depot->getStatusCode(), (string) $depot->getContent());
    }

    public function testLaSaisieEstFermeeTantQueLeResponsableNeLaPasOuverte(): void
    {
        $alice = $this->etudiant();
        $departement = $this->departement();
        $periode = $this->periode($departement);
        $this->inscrire($alice, $periode);
        $ferme = $this->dossier($this->periode($departement), $alice, EtatStageEnum::INCOMPLET);
        $this->enregistrer();

        foreach ([EtatStageEnum::AUTORISE, EtatStageEnum::DEPOSE] as $etat) {
            $creation = $this->requete('POST', '/api/stage_etudiants', $alice, [
                'stagePeriode' => '/api/stage_periodes/'.$periode->getId(),
                'etudiant' => '/api/etudiants/'.$alice->getId(),
                'etatStage' => $etat->value,
            ], [], 'application/ld+json');
            self::assertSame(403, $creation->getStatusCode(), (string) $creation->getContent());
        }
        $depot = $this->requete('PATCH', '/api/stage_etudiants/'.$ferme->getId(), $alice, ['etatStage' => EtatStageEnum::DEPOSE->value]);
        self::assertContains($depot->getStatusCode(), [403, 422], (string) $depot->getContent());
    }

    public function testUneDispenseSeDecideParLeResponsableEtFermeLeDossier(): void
    {
        $alice = $this->etudiant();
        $departement = $this->departement();
        $responsable = $this->personnel($departement, ['ROLE_STAGE_MANAGER']);
        $dossier = $this->dossier($this->periode($departement), $alice, EtatStageEnum::INCOMPLET);
        $ouvert = $this->dossier($this->periode($departement), $alice, EtatStageEnum::AUTORISE);
        $this->enregistrer();
        $url = '/api/stage_etudiants/'.$dossier->getId();
        $dispense = ['etatStage' => EtatStageEnum::DISPENSE->value, 'motifDispense' => 'Semestre à l’étranger'];

        self::assertSame(403, $this->requete('PATCH', $url, $alice, $dispense)->getStatusCode());

        $refus = $this->requete('PATCH', '/api/stage_etudiants/'.$ouvert->getId(), $responsable, $dispense);
        self::assertSame(422, $refus->getStatusCode(), (string) $refus->getContent());

        $reponse = $this->requete('PATCH', $url, $responsable, $dispense);
        self::assertSame(200, $reponse->getStatusCode(), (string) $reponse->getContent());
        self::assertSame('Semestre à l’étranger', $this->json($reponse)['motifDispense']);

        self::assertSame(403, $this->requete('PATCH', $url, $alice, ['etatStage' => EtatStageEnum::DEPOSE->value])->getStatusCode());

        $annulation = $this->requete('PATCH', $url, $responsable, ['etatStage' => EtatStageEnum::INCOMPLET->value]);
        self::assertSame(200, $annulation->getStatusCode(), (string) $annulation->getContent());
        self::assertNull($this->json($annulation)['motifDispense'] ?? null);
    }

    public function testLesReglesLegalesBloquentUnDepotSansGratification(): void
    {
        $alice = $this->etudiant();
        $dossier = DossierComplet::remplir($this->dossier($this->periode($this->departement()), $alice))
            ->setDateFinStage(new \DateTime('2027-06-25')); // 60 jours ouvrés : gratification obligatoire
        $this->enregistrer();

        $reponse = $this->requete('PATCH', '/api/stage_etudiants/'.$dossier->getId(), $alice, ['etatStage' => EtatStageEnum::DEPOSE->value]);

        self::assertSame(422, $reponse->getStatusCode());
        self::assertSame(['gratificationMontant'], array_column($this->json($reponse)['violations'] ?? [], 'propertyPath'));
    }

    public function testUneModificationApresValidationRenvoieEnValidation(): void
    {
        foreach ([EtatStageEnum::VALIDE, EtatStageEnum::CONVENTION_IMPRIMEE, EtatStageEnum::CONVENTION_ENVOYEE] as $etat) {
            $alice = $this->etudiant();
            $dossier = DossierComplet::remplir($this->dossier($this->periode($this->departement()), $alice, $etat));
            $this->enregistrer();

            $reponse = $this->requete('PATCH', '/api/stage_etudiants/'.$dossier->getId(), $alice, ['sujetStage' => 'Nouveau sujet']);

            self::assertSame(200, $reponse->getStatusCode(), (string) $reponse->getContent());
            self::assertSame(EtatStageEnum::DEPOSE->value, $this->json($reponse)['etatStage'], $etat->value);
            self::assertNull($this->json($reponse)['dateValidation'] ?? null);
        }
    }

    public function testUnEtudiantNeModifiePasUneEntreprisePartagee(): void
    {
        $signataire = (new StageContact())->setNom('Vrai')->setPrenom('Signataire')->setEmail('rh@vraie.test');
        $partagee = (new StageEntreprise())->setRaisonSociale('Vraie SA')->setSiret('12345678900011')->setResponsable($signataire);
        $this->em->persist($partagee);
        $autre = $this->dossier($this->periode($this->departement('B')), $this->etudiant(), EtatStageEnum::CONVENTION_RECUE)->setEntreprise($partagee);
        $alice = $this->etudiant();
        $bob = $this->etudiant();
        $sansEntreprise = $this->dossier($this->periode($this->departement('A')), $alice);
        $dejaLie = $this->dossier($this->periode($this->departement('C')), $bob)->setEntreprise($partagee);
        $this->enregistrer();
        $saisie = ['raisonSociale' => 'Usurpée', 'responsable' => ['email' => 'pirate@exemple.test']];

        // Rapprochement par SIRET, puis écriture dans l'entreprise déjà liée au dossier.
        foreach ([[$sansEntreprise, $alice, $saisie + ['siret' => '12345678900011']], [$dejaLie, $bob, $saisie]] as [$dossier, $etudiant, $entreprise]) {
            $etudiant = $this->em->getRepository($etudiant::class)->find($etudiant->getId());
            $reponse = $this->requete('PATCH', '/api/stage_etudiants/'.$dossier->getId(), $etudiant, ['entreprise' => $entreprise]);
            self::assertSame(200, $reponse->getStatusCode(), (string) $reponse->getContent());

            $this->em->clear();
            $intacte = $this->em->find(StageEtudiant::class, $autre->getId())->getEntreprise();
            self::assertSame('Vraie SA', $intacte->getRaisonSociale());
            self::assertSame('rh@vraie.test', $intacte->getResponsable()->getEmail());
        }
    }

    public function testUnTuteurNeSaisitQueLeSuiviEtLEvaluation(): void
    {
        $dept = $this->departement();
        $tuteur = $this->personnel($dept);
        $dossier = $this->dossier($this->periode($dept), $this->etudiant(), EtatStageEnum::CONVENTION_RECUE, $tuteur);
        $this->enregistrer();
        $url = '/api/stage_etudiants/'.$dossier->getId();

        self::assertSame(200, $this->requete('PATCH', $url, $tuteur, ['evaluationNote' => 15.5, 'evaluationCommentaire' => 'Bien'])->getStatusCode());
        self::assertSame(403, $this->requete('PATCH', $url, $tuteur, ['sujetStage' => 'autre'])->getStatusCode());
    }
}
