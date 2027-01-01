<?php

namespace App\Tests\Assistant;

use App\Assistant\Exception\OutilRefuseException;
use App\Assistant\RegistreOutils;
use App\Entity\Etablissement;
use App\Entity\Scolarite\ScolEnseignement;
use App\Entity\Scolarite\ScolEnseignementUe;
use App\Entity\Structure\StructureSemestre;
use App\Entity\Structure\StructureUe;
use App\Entity\Users\Personnel;
use App\Enum\TypeEnseignementEnum;
use IntranetBundle\Entity\Previsionnel\Previsionnel;
use StageBundle\Entity\Stages\StagePeriode;
use StageBundle\Entity\Stages\StageSoutenance;
use StageBundle\Enum\EtatStageEnum;
use StageBundle\Tests\Api\StageApiTestCase;
use Symfony\Component\VarExporter\LazyObjectInterface;

/** Droits et contenu des outils, sur la base de test (transaction annulée après chaque test). */
final class OutilsAssistantApiTest extends StageApiTestCase
{
    private function executer(string $outil, Personnel $personnel, array $arguments = []): array
    {
        return $this->service(RegistreOutils::class)->executer($outil, $personnel, $arguments);
    }

    private function assertRefus(string $outil, Personnel $personnel, array $arguments, string $cas): void
    {
        try {
            $this->executer($outil, $personnel, $arguments);
            self::fail('Accès accordé à tort : '.$cas);
        } catch (OutilRefuseException $e) {
            self::assertSame('Ressource introuvable ou non autorisée.', $e->getMessage(), $cas);
        }
    }

    /** Semestre avec un enseignement affecté (8 h saisies sur 10) et un autre sans intervenant. */
    private function maquette(StagePeriode $periode, Personnel $intervenant): StructureSemestre
    {
        $semestre = $periode->getSemestreProgramme();
        $ue = (new StructureUe())->setLibelle('UE 1')->setNumero(1)->setNbEcts(30)->setSemestre($semestre)->setActif(true)->setBonification(false)->setCodeElement('UE1');
        $semestre->getUes()->add($ue);
        $this->em->persist($ue);
        foreach (['R301' => 10, 'R302' => 6] as $code => $td) {
            $enseignement = (new ScolEnseignement())->setLibelle('Ressource '.$code)->setCodeEnseignement($code)
                ->setType(TypeEnseignementEnum::TYPE_RESSOURCE)->setHeures(['CM' => ['PN' => 0, 'IUT' => 0], 'TD' => ['PN' => $td, 'IUT' => $td], 'TP' => ['PN' => 0, 'IUT' => 0]]);
            $lien = new ScolEnseignementUe($enseignement, $ue);
            $ue->getEnseignementUes()->add($lien);
            $enseignement->getEnseignementUes()->add($lien);
            $this->em->persist($enseignement);
            $this->em->persist($lien);
            if ($code === 'R301') {
                $this->em->persist((new Previsionnel())->setPersonnel($intervenant)->setEnseignement($enseignement)
                    ->setAnneeUniversitaire($periode->getAnneeUniversitaire())->setReferent(false)
                    ->setHeures(['CM' => 0, 'TD' => 8, 'TP' => 0])->setGroupes(['CM' => 0, 'TD' => 1, 'TP' => 0]));
            }
        }

        return $semestre;
    }

    public function testLeJournalNEstOuvertQuAuPremierAppelDOutil(): void
    {
        $journal = $this->service('app.journal_assistant');
        self::assertInstanceOf(LazyObjectInterface::class, $journal);
        // Le noyau est partagé : un autre test a pu l'ouvrir.
        $journal->resetLazyObject();
        $this->service(RegistreOutils::class)->tous();

        self::assertFalse($journal->isLazyObjectInitialized(), 'lister les outils n’exige pas un journal accessible');
    }

    public function testLaSynthesePrevisionnelleCompareSansNommerPersonne(): void
    {
        $dept = $this->departement();
        $enseignant = $this->personnel($dept);
        $direction = $this->personnel($dept, ['ROLE_DIRECTEUR_ETUDES']);
        $semestre = $this->maquette($this->periode($dept), $enseignant);
        $this->enregistrer();

        $resultat = $this->executer('synthese_previsionnel', $direction, ['semestreId' => $semestre->getId()]);

        self::assertSame(['attendu' => 16.0, 'saisi' => 8.0, 'ecart' => -8.0], $resultat['totaux']['Total']);
        self::assertSame(1, $resultat['nbEnseignementsSansIntervenant']);
        self::assertSame([1, 0], array_column($resultat['enseignements'], 'nbIntervenants'));
        self::assertSame('2026/2027', $resultat['contexte']['anneeUniversitaire']);
        self::assertStringNotContainsStringIgnoringCase($enseignant->getNom(), json_encode($resultat, \JSON_UNESCAPED_UNICODE));
    }

    public function testLePrevisionnelSuitLesRolesLeDepartementEtLeDiplome(): void
    {
        $dept = $this->departement('A');
        $enseignant = $this->personnel($dept);
        $periode = $this->periode($dept);
        $semestre = $this->maquette($periode, $enseignant);
        $autre = $this->periode($dept)->getSemestreProgramme();
        $responsable = $this->personnel($dept, ['ROLE_RESP_PARCOURS']);
        $responsable->getDepartementsPersonnel()->first()->addResponsableParcoursDiplome($semestre->getDiplome());
        $voisin = $this->personnel($this->departement('B'), ['ROLE_DIRECTEUR_ETUDES']);
        $assistant = $this->personnel($dept, ['ROLE_ASSISTANT']);
        $superAdmin = $this->personnel(null, ['SUPER_ADMIN']);
        $this->enregistrer();
        $id = ['semestreId' => $semestre->getId()];

        foreach ([$responsable, $assistant, $superAdmin] as $autorise) {
            self::assertArrayHasKey('totaux', $this->executer('synthese_previsionnel', $autorise, $id));
        }
        $this->assertRefus('synthese_previsionnel', $enseignant, $id, 'enseignant qui n’a que ses lignes');
        $this->assertRefus('synthese_previsionnel', $voisin, $id, 'autre département');
        $this->assertRefus('synthese_previsionnel', $responsable, ['semestreId' => $autre->getId()], 'autre diplôme');
        $this->assertRefus('synthese_previsionnel', $superAdmin, ['semestreId' => 999999999], 'semestre absent');

        $liste = fn (Personnel $p) => array_column($this->executer('lister_semestres_previsionnel', $p)['semestres'], 'semestreId');
        self::assertSame([$semestre->getId()], $liste($responsable));
        self::assertEqualsCanonicalizing([$semestre->getId(), $autre->getId()], $liste($assistant));
        self::assertSame([], $liste($enseignant));
        self::assertSame([], $liste($voisin));
    }

    public function testLEtatDesStagesCompteSansNommerPersonne(): void
    {
        $dept = $this->departement();
        $responsable = $this->personnel($dept, ['ROLE_STAGE_MANAGER']);
        $periode = $this->periode($dept);
        $etudiant = $this->etudiant();
        $this->dossier($periode, $etudiant, EtatStageEnum::DEPOSE);
        $valide = $this->dossier($periode, $this->etudiant(), EtatStageEnum::VALIDE, $responsable);
        $this->dossier($this->periode($dept), $this->etudiant(), EtatStageEnum::DEPOSE);
        $this->em->persist((new StageSoutenance())->setStagePeriode($periode)->setStageEtudiant($valide)->setDateSoutenance(new \DateTime('2027-06-28 10:00')));
        $this->enregistrer();

        $resultat = $this->executer('etat_stages', $responsable, ['periodeId' => $periode->getId()]);

        self::assertSame(2, $resultat['nbDossiers']);
        self::assertSame(1, $resultat['dossiersSansTuteur']);
        self::assertSame(['total' => 1, 'sansJury' => 1, 'sansSalle' => 1], $resultat['soutenances']);
        self::assertSame(1, array_column($resultat['dossiersParEtat'], 'nombre', 'etat')['Validée']);
        $json = json_encode($resultat, \JSON_UNESCAPED_UNICODE);
        self::assertStringNotContainsStringIgnoringCase($etudiant->getNom(), $json);
        self::assertStringNotContainsStringIgnoringCase($responsable->getNom(), $json);
    }

    public function testLesStagesSuiventLeDepartementLEtablissementEtLeModule(): void
    {
        $dept = $this->departement('A');
        $responsable = $this->personnel($dept, ['ROLE_STAGE_MANAGER']);
        $sansModule = $this->personnel($dept);
        $sansModule->getDepartementsPersonnel()->first()->setPackages(['intranet']);
        $autreEtablissement = (new Etablissement())->setLibelle('Autre établissement');
        $this->em->persist($autreEtablissement);
        $ailleurs = $this->departement('B')->setEtablissement($autreEtablissement);
        $externe = $this->personnel($ailleurs, ['ROLE_ADMIN_DEPARTEMENT']);
        $periode = $this->periode($dept);
        $this->enregistrer();
        $id = ['periodeId' => $periode->getId()];

        self::assertSame([$periode->getId()], array_column($this->executer('lister_periodes_stage', $responsable)['periodes'], 'periodeId'));
        self::assertSame([], $this->executer('lister_periodes_stage', $externe)['periodes']);
        $this->assertRefus('etat_stages', $sansModule, $id, 'module non attribué');
        $this->assertRefus('etat_stages', $externe, $id, 'autre établissement');

        $dept->getEtablissement()->setBundles(['stage' => false]);
        $this->enregistrer();
        $this->assertRefus('etat_stages', $responsable, $id, 'module désactivé');
        self::assertSame([], $this->executer('lister_periodes_stage', $responsable)['periodes']);
    }

    public function testLaRouteExigeUnPersonnelEtUneConversationValide(): void
    {
        $personnel = $this->personnel($this->departement());
        $etudiant = $this->etudiant();
        $this->enregistrer();
        $question = ['messages' => [['role' => 'user', 'content' => 'Bonjour']]];

        self::assertSame(401, $this->requete('POST', '/api/assistant/messages', null, $question)->getStatusCode());
        self::assertSame(403, $this->requete('POST', '/api/assistant/messages', $etudiant, $question)->getStatusCode());
        self::assertSame(403, $this->requete('GET', '/api/assistant', $etudiant)->getStatusCode());

        $etat = $this->requete('GET', '/api/assistant', $personnel);
        self::assertSame(200, $etat->getStatusCode(), (string) $etat->getContent());
        if (!$this->json($etat)['actif']) {
            self::assertSame(404, $this->requete('POST', '/api/assistant/messages', $personnel, $question)->getStatusCode(), 'assistant non configuré');

            return;
        }
        foreach ([[], [['role' => 'system', 'content' => 'x']], [['role' => 'assistant', 'content' => 'x']], ['x'], [['role' => 'user', 'content' => str_repeat('a', 4001)]]] as $messages) {
            self::assertSame(400, $this->requete('POST', '/api/assistant/messages', $personnel, ['messages' => $messages])->getStatusCode());
        }
    }
}
