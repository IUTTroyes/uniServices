<?php

namespace QuestionnaireBundle\Tests\Api;

use QuestionnaireBundle\Entity\Questionnaires\Questionnaire;

/** « Vous avez dit, nous avons fait » : rédaction après clôture, lecture réservée aux personnes invitées. */
class QuestionnaireRestitutionApiTest extends QuestionnaireApiTestCase
{
    public function testRedactionPublicationEtLecture(): void
    {
        $departement = $this->departement();
        $gestionnaire = $this->personnel($departement, ['ROLE_QUESTIONNAIRE_MANAGER']);
        $autre = $this->personnel($departement);
        $invite = $this->etudiant();
        $nonInvite = $this->etudiant();
        $q = $this->questionnaire($departement, $gestionnaire);
        $this->publier($q, $gestionnaire, [(string) $invite->getMailUniv()]);
        $q = $this->em->getRepository(Questionnaire::class)->find($q->getId());
        $uri = '/api/questionnaires/'.$q->getUuidString();
        $corps = ['points' => [['dit' => 'Trop de cours le vendredi', 'fait' => 'Emploi du temps revu']], 'publier' => true];

        self::assertStatut(409, $this->requete('PUT', $uri.'/restitution', $gestionnaire, $corps));
        self::assertStatut(200, $this->requete('POST', $uri.'/cloture', $gestionnaire));
        self::assertStatut(403, $this->requete('PUT', $uri.'/restitution', $autre, $corps));
        self::assertStatut(403, $this->requete('PUT', $uri.'/restitution', $invite, $corps));
        self::assertStatut(409, $this->requete('PUT', $uri.'/restitution', $gestionnaire, $corps), 'Pas avant la publication aux départements.');
        self::assertStatut(200, $this->requete('PUT', $uri.'/publication-departements', $gestionnaire, ['publie' => true]));
        self::assertStatut(422, $this->requete('PUT', $uri.'/restitution', $gestionnaire, ['points' => [['dit' => 'Seul', 'fait' => '']], 'publier' => true]));

        // Brouillon : invisible des répondants.
        self::assertStatut(200, $this->requete('PUT', $uri.'/restitution', $gestionnaire, ['publier' => false] + $corps));
        self::assertSame([], $this->json($this->requete('GET', '/api/questionnaire/mes-restitutions', $invite)));

        self::assertStatut(200, $this->requete('PUT', $uri.'/restitution', $gestionnaire, $corps));
        $lues = $this->json($this->requete('GET', '/api/questionnaire/mes-restitutions', $invite));
        self::assertSame($corps['points'], $lues[0]['points']);
        self::assertSame([], $this->json($this->requete('GET', '/api/questionnaire/mes-restitutions', $nonInvite)));
    }
}
