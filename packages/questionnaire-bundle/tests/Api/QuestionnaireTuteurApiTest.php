<?php

namespace QuestionnaireBundle\Tests\Api;

use App\Entity\Structure\StructureAnnee;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Structure\StructureDiplome;
use App\Entity\Structure\StructurePn;
use App\Entity\Structure\StructureSemestre;
use QuestionnaireBundle\Entity\Questionnaires\QuestionnaireInvitation;
use QuestionnaireBundle\Entity\Questionnaires\QuestionnaireSectionInstance;

/** Enquête aux tuteurs d'entreprise : une invitation par étudiant, un e-mail par tuteur, préremplissage. */
class QuestionnaireTuteurApiTest extends QuestionnaireApiTestCase
{
    private const ENTETE = "tuteur_email;tuteur_nom;tuteur_prenom;etudiant_nom;etudiant_prenom;entreprise\n";

    public function testImportPublicationEtReponseParEtudiant(): void
    {
        $departement = $this->departement();
        $gestionnaire = $this->personnel($departement, ['ROLE_QUESTIONNAIRE_MANAGER']);
        $semestre = $this->semestre($departement);
        $q = $this->questionnaire($departement, $gestionnaire, false);
        $this->enregistrer();
        $this->capturerEmails();
        $base = '/api/questionnaires/'.$q->getUuidString();

        $csv = self::ENTETE
            ."tuteur@exemple.test;Martin;Alex;Durand;Sam;ACME\n"
            ."Tuteur@Exemple.test;Martin;Alex;Petit;Lou;ACME\n"
            ."autre@exemple.test;Bernard;Noa;Roux;Charlie;\n";
        self::assertStatut(422, $this->requete('POST', $base.'/tuteurs', $gestionnaire, ['semestre' => $semestre->getId(), 'csv' => self::ENTETE.'invalide;A;B;C;D;']));
        $reponse = $this->requete('POST', $base.'/tuteurs', $gestionnaire, ['semestre' => $semestre->getId(), 'csv' => $csv]);
        self::assertStatut(200, $reponse);
        self::assertSame(3, $this->json($reponse)['import']['ajoutes']);
        self::assertCount(0, $this->emails);

        self::assertStatut(201, $this->requete('POST', $base.'/publish', $gestionnaire, ['recipients' => []]));
        // Trois invitations, mais un seul e-mail par tuteur.
        self::assertCount(3, $this->em->getRepository(QuestionnaireInvitation::class)->findBy(['questionnaire' => $q->getId()]));
        self::assertCount(2, $this->emails);

        $corps = '';
        foreach ($this->emails as $email) {
            if ($email->getTo()[0]->getAddress() === 'tuteur@exemple.test') {
                $corps = (string) $email->getTextBody();
            }
        }
        self::assertStringContainsString('Sam Durand', $corps);
        self::assertStringContainsString('Lou Petit', $corps);
        self::assertSame(1, preg_match('#/app/questionnaire-tuteur/([a-f0-9]{64})#', $corps, $m));

        $page = $this->requete('GET', '/api/questionnaire-tuteur/'.$m[1]);
        self::assertStatut(200, $page);
        $demandes = $this->json($page)['demandes'];
        self::assertSame(['Sam Durand', 'Lou Petit'], array_column($demandes, 'etudiant'));
        self::assertStatut(404, $this->requete('GET', '/api/questionnaire-tuteur/'.str_repeat('a', 64)));

        [$premier, $second] = array_column($demandes, 'jeton');
        $index = $this->json($this->requete('GET', '/api/invitations/'.$premier));
        self::assertSame('Sam Durand', $index['sujet']['etudiant']);
        // Sans référent qualité désigné, l'auteur du questionnaire est le contact.
        self::assertSame($gestionnaire->getMailUniv(), $index['contact']['email'] ?? null);
        $section = $this->em->getRepository(QuestionnaireSectionInstance::class)->findOneBy(['questionnaire' => $q->getId()])->getId();
        $question = $this->json($this->requete('GET', '/api/invitations/'.$premier.'/sections/'.$section))['questions'][0]['questionId'];

        $this->requete('PATCH', '/api/invitations/'.$premier.'/answers', null, [
            'publishedSectionInstanceId' => $section,
            'answers' => [['questionId' => $question, 'value' => 'Très bien']],
        ]);
        // Rien n'est repris tant que la première réponse n'est pas envoyée.
        self::assertFalse($this->json($this->requete('GET', '/api/invitations/'.$second.'/sections/'.$section))['prerempli']);
        self::assertStatut(201, $this->requete('POST', '/api/invitations/'.$premier.'/submit', null, []));

        $suivante = $this->json($this->requete('GET', '/api/invitations/'.$second.'/sections/'.$section));
        self::assertTrue($suivante['prerempli']);
        self::assertSame('Très bien', $suivante['questions'][0]['answer']);
    }

    public function testUnQuestionnaireAnonymeRefuseLImport(): void
    {
        $departement = $this->departement();
        $gestionnaire = $this->personnel($departement, ['ROLE_QUESTIONNAIRE_MANAGER']);
        $semestre = $this->semestre($departement);
        $q = $this->questionnaire($departement, $gestionnaire);
        $this->enregistrer();

        self::assertStatut(409, $this->requete('POST', '/api/questionnaires/'.$q->getUuidString().'/tuteurs', $gestionnaire,
            ['semestre' => $semestre->getId(), 'csv' => self::ENTETE.'t@exemple.test;A;B;C;D;']));
    }

    private function semestre(StructureDepartement $departement): StructureSemestre
    {
        $diplome = (new StructureDiplome())->setLibelle($this->unique('BUT'))->setDepartement($departement);
        $pn = (new StructurePn($diplome))->setLibelle('PN');
        $annee = (new StructureAnnee())->setLibelle('BUT1')->setOrdre(1)->setPn($pn);
        $semestre = (new StructureSemestre())->setLibelle('S1')->setOrdreAnnee(1)->setOrdreLmd(1)->setAnnee($annee);
        foreach ([$diplome, $pn, $annee, $semestre] as $objet) {
            $this->em->persist($objet);
        }
        $this->enregistrer();

        return $semestre;
    }
}
