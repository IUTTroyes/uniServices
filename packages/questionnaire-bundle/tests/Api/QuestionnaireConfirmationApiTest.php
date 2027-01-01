<?php

namespace QuestionnaireBundle\Tests\Api;

use App\Entity\Scolarite\ScolEnseignement;
use App\Entity\Scolarite\ScolEnseignementUe;
use App\Entity\Structure\StructureAnnee;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Structure\StructureDiplome;
use App\Entity\Structure\StructurePn;
use App\Entity\Structure\StructureSemestre;
use App\Entity\Structure\StructureUe;
use App\Enum\TypeEnseignementEnum;
use QuestionnaireBundle\Entity\Questionnaires\QuestionnaireConfirmation;
use QuestionnaireBundle\Entity\Questionnaires\QuestionnaireSectionInstance;

/** Confirmation des matières à évaluer : droits, notifications et effet sur la publication. */
class QuestionnaireConfirmationApiTest extends QuestionnaireApiTestCase
{
    public function testDemandeConfirmationPuisPublication(): void
    {
        $departement = $this->departement();
        $gestionnaire = $this->personnel($departement, ['ROLE_QUESTIONNAIRE_MANAGER']);
        $chef = $this->personnel($departement, ['ROLE_CHEF_DEPARTEMENT']);
        $assistant = $this->personnel($departement, ['ROLE_ASSISTANT']);
        $etranger = $this->personnel($departement);
        [$semestre, [$retenu, $ecarte, $ajoute]] = $this->semestre($departement, ['Web', 'Réseau', 'Anglais']);
        $q = $this->questionnaire($departement, $gestionnaire);
        $this->sectionRepetee($q, array_map(
            fn (ScolEnseignement $e) => ['name' => $e->getLibelle(), 'enseignementId' => $e->getId(), 'semesters' => [$semestre->getId()]],
            [$retenu, $ecarte],
        ));
        $this->enregistrer();
        $this->capturerEmails();
        $base = '/api/questionnaires/'.$q->getUuidString();

        $reponse = $this->requete('POST', $base.'/confirmations', $gestionnaire, ['echeance' => (new \DateTimeImmutable('+7 days'))->format('Y-m-d')]);
        self::assertStatut(200, $reponse);
        $id = $this->json($reponse)['demandes'][0]['id'];
        // Chef (à confirmer) et assistant (en copie) sont prévenus par e-mail.
        self::assertCount(2, $this->emails);

        self::assertStatut(409, $this->requete('POST', $base.'/publish', $gestionnaire, ['recipients' => []]));

        $url = '/api/questionnaire/confirmations/'.$id;
        self::assertStatut(403, $this->requete('GET', $url, $etranger));
        self::assertStatut(200, $this->requete('GET', $url, $assistant));
        self::assertStatut(403, $this->requete('PUT', $url, $assistant, ['selection' => []]));
        self::assertStatut(422, $this->requete('PUT', $url, $chef, ['selection' => [999999]]));
        self::assertStatut(200, $this->requete('PUT', $url, $chef, ['selection' => [$retenu->getId(), $ajoute->getId()]]));
        // Le référent qualité n'est pas désigné : l'auteur est prévenu.
        self::assertCount(3, $this->emails);

        // L'aperçu avant publication annonce la liste confirmée, pas la proposition.
        $apercu = $this->json($this->requete('GET', $base.'/confirmations', $gestionnaire))['apercu'];
        $annonces = array_column($apercu[0]['elements'], 'name');
        sort($annonces);
        self::assertSame(['Anglais', 'Web'], $annonces);

        self::assertStatut(201, $this->requete('POST', $base.'/publish', $gestionnaire, ['recipients' => []]));
        $sections = $this->em->getRepository(QuestionnaireSectionInstance::class)->findBy(['questionnaire' => $q->getId()]);
        $evalues = array_values(array_filter(array_map(static fn ($s) => $s->getEnseignement()?->getLibelle(), $sections)));
        sort($evalues);
        self::assertSame(['Anglais', 'Web'], $evalues);
    }

    public function testResponsableDeParcoursEtPublicationForcee(): void
    {
        $departement = $this->departement();
        $gestionnaire = $this->personnel($departement, ['ROLE_QUESTIONNAIRE_MANAGER']);
        $chef = $this->personnel($departement, ['ROLE_CHEF_DEPARTEMENT']);
        $responsable = $this->personnel($departement, ['ROLE_RESP_PARCOURS']);
        [$semestre, [$web]] = $this->semestre($departement, ['Web'], $responsable);
        $q = $this->questionnaire($departement, $gestionnaire);
        $this->sectionRepetee($q, [['name' => 'Web', 'enseignementId' => $web->getId(), 'semesters' => [$semestre->getId()]]]);
        $this->enregistrer();
        $base = '/api/questionnaires/'.$q->getUuidString();

        $reponse = $this->requete('POST', $base.'/confirmations', $gestionnaire, ['echeance' => (new \DateTimeImmutable('+7 days'))->format('Y-m-d')]);
        self::assertStatut(200, $reponse);
        self::assertSame([$responsable->getDisplay()], $this->json($reponse)['demandes'][0]['responsables']);
        $mes = $this->json($this->requete('GET', '/api/questionnaire/confirmations', $chef));
        self::assertTrue($mes[0]['peutConfirmer']);

        self::assertStatut(201, $this->requete('POST', $base.'/publish', $gestionnaire, ['recipients' => [], 'sansConfirmation' => true]));
        $confirmation = $this->em->getRepository(QuestionnaireConfirmation::class)->findOneBy(['questionnaire' => $q->getId()]);
        self::assertNotNull($confirmation->getForceeLe());
    }

    /**
     * Semestre d'un diplôme du département ; avec un responsable, le diplôme porte un parcours qui lui est confié.
     *
     * @param list<string> $libelles
     *
     * @return array{0: StructureSemestre, 1: list<ScolEnseignement>}
     */
    private function semestre(StructureDepartement $departement, array $libelles, ?\App\Entity\Users\Personnel $responsable = null): array
    {
        $diplome = (new StructureDiplome())->setLibelle($this->unique('BUT'))->setDepartement($departement);
        $pn = (new StructurePn($diplome))->setLibelle('PN');
        $annee = (new StructureAnnee())->setLibelle('BUT1')->setOrdre(1)->setPn($pn);
        $semestre = (new StructureSemestre())->setLibelle('S1')->setOrdreAnnee(1)->setOrdreLmd(1)->setAnnee($annee);
        $ue = (new StructureUe())->setLibelle('UE1')->setNumero(1)->setSemestre($semestre);
        foreach ([$diplome, $pn, $annee, $semestre, $ue] as $objet) {
            $this->em->persist($objet);
        }
        if ($responsable !== null) {
            $parcours = (new \App\Entity\Apc\ApcParcours())->setLibelle('Parcours')->setActif(true);
            $this->em->persist($parcours);
            $diplome->setParcours($parcours);
            $responsable->getDepartementsPersonnel()->first()->addResponsableParcoursDiplome($diplome);
        }
        $enseignements = [];
        foreach ($libelles as $libelle) {
            $enseignement = $this->enseignement($libelle)->setType(TypeEnseignementEnum::TYPE_RESSOURCE);
            $lien = new ScolEnseignementUe($enseignement, $ue);
            $this->em->persist($lien);
            $enseignements[] = $enseignement;
        }

        // Identifiants nécessaires aux éléments des sections répétées.
        $this->enregistrer();

        return [$semestre, $enseignements];
    }
}
