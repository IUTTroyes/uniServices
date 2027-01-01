<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\Edt\EdtProgression;
use App\Entity\Etudiant\EtudiantNote;
use App\Entity\Etudiant\EtudiantScolariteSemestre;
use App\Entity\Scolarite\ScolEvaluation;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Structure\StructureGroupe;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use App\Enum\TypeGroupeEnum;
use StageBundle\Entity\Stages\StagePeriode;
use StageBundle\Tests\Api\StageApiTestCase;

/** Aucune lecture détournée (relation imbriquée, opération oubliée, paramètre libre) ne sort du périmètre. */
final class LectureHorsPerimetreApiTest extends StageApiTestCase
{
    private StructureDepartement $departement;
    private StagePeriode $periode;
    private Etudiant $etudiant;
    private EtudiantScolariteSemestre $inscription;

    protected function setUp(): void
    {
        parent::setUp();
        $this->departement = $this->departement('Visé');
        $this->periode = $this->periode($this->departement);
        $this->etudiant = $this->etudiant();
        $this->inscrire($this->etudiant, $this->periode);
        $this->inscription = $this->etudiant->getScolarites()->first()->getScolariteSemestre()->first();
    }

    public function testLesNotesDUneEvaluationNeSortentQuePourQuiPeutLesVoir(): void
    {
        $evaluation = $this->evaluation();
        $correcteur = $this->enseignantAilleurs();
        $evaluation->addPersonnelAutorise($correcteur);
        $autre = $this->enseignantAilleurs();
        $directeurEtudes = $this->personnel($this->departement, ['ROLE_DIRECTEUR_ETUDES']);
        $this->enregistrer();
        $uri = '/api/scol_evaluations/'.$evaluation->getId();

        foreach ([$autre, $this->etudiant] as $lecteur) {
            foreach ([$uri, '/api/scol_evaluations'] as $cible) {
                $reponse = $this->requete('GET', $cible, $lecteur);
                self::assertSame(200, $reponse->getStatusCode(), (string) $reponse->getContent());
                self::assertStringNotContainsString('"notes"', (string) $reponse->getContent(), $cible);
                self::assertStringNotContainsString('"stats"', (string) $reponse->getContent(), $cible);
            }
        }

        foreach ([$correcteur, $directeurEtudes] as $lecteur) {
            $lu = $this->json($this->requete('GET', $uri, $lecteur));
            self::assertSame(13.5, $lu['notes'][0]['note']);
            self::assertArrayHasKey('stats', $lu);
        }
    }

    public function testLaFicheScolariteCompleteNExistePlus(): void
    {
        $enseignant = $this->enseignantAilleurs();
        $this->enregistrer();

        $reponse = $this->requete('GET', '/api/scolarite/etudiant/'.$this->etudiant->getId(), $enseignant);

        self::assertSame(404, $reponse->getStatusCode(), (string) $reponse->getContent());
    }

    public function testLesResultatsRepisNeSortentPasParLaFicheEtudiant(): void
    {
        $this->inscription->setLegacyContext([
            'source' => 'intranet-v3',
            'semestre' => ['oldId' => 12, 'libelle' => 'Semestre repris'],
            'resultatsV3' => ['rang' => 7, 'moyennesUes' => ['UE secrète' => 9.5]],
            'proposition' => 'Proposition secrète',
        ]);
        $enseignant = $this->enseignantAilleurs();
        $this->enregistrer();

        foreach (['/api/etudiants/'.$this->etudiant->getId(), '/api/etudiants?nom='.$this->etudiant->getNom()] as $uri) {
            $reponse = $this->requete('GET', $uri, $enseignant);
            self::assertSame(200, $reponse->getStatusCode(), (string) $reponse->getContent());
            $contenu = (string) $reponse->getContent();
            self::assertStringContainsString('Semestre repris', $contenu, 'le libellé du semestre repris reste affichable');
            foreach (['resultatsV3', 'moyennesUes', 'secr', 'legacyContext'] as $interdit) {
                self::assertStringNotContainsString($interdit, $contenu, $uri);
            }
        }
    }

    public function testUnExportNePrendPasLeGroupeDUnAutreSemestre(): void
    {
        $ailleurs = $this->departement('Demandeur');
        $semestre = $this->periode($ailleurs)->getSemestreProgramme();
        $admin = $this->personnel($ailleurs, ['ROLE_ADMIN_DEPARTEMENT']);
        $groupeVise = (new StructureGroupe())->setLibelle('TD visé')->setType(TypeGroupeEnum::TYPE_GROUPE_TD);
        $groupeVise->addSemestre($this->periode->getSemestreProgramme());
        $groupeVise->addEtudiant($this->etudiant);
        $this->em->persist($groupeVise);
        $this->enregistrer();

        $base = '/api/intranet/export/listing/semestre/'.$semestre->getId();
        $reponse = $this->requete('GET', $base.'?format=csv&groupeId='.$groupeVise->getId(), $admin);

        self::assertSame(404, $reponse->getStatusCode(), (string) $reponse->getContent());
    }

    public function testLesProgressionsNeSeListentPas(): void
    {
        $progression = (new EdtProgression())->setProgression(['S1']);
        $this->em->persist($progression);
        $enseignant = $this->enseignantAilleurs();
        $this->enregistrer();

        foreach ([$enseignant, $this->etudiant] as $lecteur) {
            $reponse = $this->requete('GET', '/api/edt_progressions', $lecteur);
            self::assertContains($reponse->getStatusCode(), [404, 405], (string) $reponse->getContent());
        }
    }

    private function enseignantAilleurs(): Personnel
    {
        return $this->personnel($this->departement('Autre'));
    }

    private function evaluation(): ScolEvaluation
    {
        $evaluation = new ScolEvaluation();
        $evaluation->setLibelle('DS')->setVisible(true)
            ->setSemestre($this->periode->getSemestreProgramme())
            ->setAnneeUniversitaire($this->periode->getAnneeUniversitaire());
        $note = (new EtudiantNote())->setNote(13.5)->setScolariteSemestre($this->inscription);
        $evaluation->addNote($note);
        $this->em->persist($evaluation);
        $this->em->persist($note);

        return $evaluation;
    }
}
