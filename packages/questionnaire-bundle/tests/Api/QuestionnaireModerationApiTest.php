<?php

namespace QuestionnaireBundle\Tests\Api;

use QuestionnaireBundle\Entity\Questionnaires\Questionnaire;
use QuestionnaireBundle\Services\Moderation\AnalyseurCommentaires;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** Modération des commentaires : analyse (service simulé), décision, masquage des résultats et blocage de la diffusion. */
class QuestionnaireModerationApiTest extends QuestionnaireApiTestCase
{
    protected function setUp(): void
    {
        self::redemarrerNoyau();
        parent::setUp();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        self::redemarrerNoyau(); // le service simulé ne doit pas servir aux tests suivants
    }

    public function testAnalyseDecisionEtBlocage(): void
    {
        $envoyes = [];
        $http = new MockHttpClient(function (string $methode, string $url, array $options) use (&$envoyes): MockResponse {
            $envoyes[] = $options['body'];
            $signalement = ['signalements' => [['id' => 1, 'categorie' => 'nominatif', 'motif' => 'Un nom.', 'extraits' => ['M. Durand']]]];

            return new MockResponse(json_encode(['choices' => [['message' => ['content' => json_encode($signalement)]]]]));
        });
        $this->service('test.service_container')->set(AnalyseurCommentaires::class, new AnalyseurCommentaires($http, 'http://ia.test/v1', '', 'modele'));
        $departement = $this->departement();
        $gestionnaire = $this->personnel($departement, ['ROLE_QUESTIONNAIRE_MANAGER']);
        $autre = $this->personnel($departement);
        $q = $this->questionnaire($departement, $gestionnaire);
        [$invitation] = $this->publier($q, $gestionnaire, ['un@exemple.test']);
        $q = $this->em->getRepository(Questionnaire::class)->find($q->getId());
        // Sous le seuil d'anonymat à l'analyse, levé ensuite pour lire les résultats.
        $uri = '/api/questionnaires/'.$q->getUuidString();
        $section = $this->json($this->requete('GET', $uri.'/diffusion', $gestionnaire))['sections'][0]['id'];
        $jeton = '/api/invitations/'.$invitation->getToken();
        self::assertStatut(200, $this->requete('PATCH', $jeton.'/answers', null, ['publishedSectionInstanceId' => $section, 'answers' => [['questionId' => $this->premiereQuestion($q)->getId(), 'value' => 'M. Durand arrive en retard']]]));
        self::assertLessThan(300, $this->requete('POST', $jeton.'/submit', null, [])->getStatusCode());

        self::assertStatut(200, $this->requete('POST', $uri.'/cloture', $gestionnaire));
        self::assertStatut(200, $this->requete('PUT', $uri.'/diffusion', $gestionnaire, ['sections' => [], 'valider' => true]));
        self::assertStatut(409, $this->requete('POST', $uri.'/resultats/publier', $gestionnaire));
        self::assertStatut(403, $this->requete('POST', $uri.'/moderation/analyser', $autre));

        $etat = $this->json($this->requete('POST', $uri.'/moderation/analyser', $gestionnaire));
        self::assertSame('a_traiter', $etat['statut']);
        self::assertSame('*** arrive en retard', $etat['cas'][0]['proposition']);
        self::assertStringNotContainsString('exemple.test', implode('', $envoyes), 'Rien sur l\'auteur.');
        self::assertStatut(409, $this->requete('POST', $uri.'/resultats/publier', $gestionnaire));

        $etat = $this->json($this->requete('PUT', $uri.'/moderation/commentaires/'.$etat['cas'][0]['id'], $gestionnaire, ['decision' => 'masque', 'texte' => '*** arrive en retard']));
        self::assertSame('traite', $etat['statut']);
        // Une seule réponse : on lève l'anonymat pour ne plus être soumis au seuil et lire les résultats.
        $q = $this->em->getRepository(Questionnaire::class)->find($q->getId());
        $q->setOpt(['anonymous' => false]);
        $this->enregistrer();
        $resultats = (string) $this->requete('GET', $uri.'/analytics', $gestionnaire)->getContent();
        self::assertStringContainsString('*** arrive en retard', $resultats);
        self::assertStringNotContainsString('Durand', $resultats);
        self::assertStatut(200, $this->requete('PUT', $uri.'/publication-departements', $gestionnaire, ['publie' => true]));
        self::assertStatut(200, $this->requete('POST', $uri.'/resultats/publier', $gestionnaire));
    }
}
