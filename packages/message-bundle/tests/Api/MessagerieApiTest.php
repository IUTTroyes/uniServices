<?php

namespace MessageBundle\Tests\Api;

use App\Entity\Users\Personnel;
use MessageBundle\Entity\Message;
use MessageBundle\Services\EnvoiEmailsMessage;
use StageBundle\Tests\Api\StageApiTestCase;

/** Routes de la messagerie (noyau Symfony de test, transaction annulée). */
class MessagerieApiTest extends StageApiTestCase
{
    private function recharger(object $u): Personnel
    {
        return $this->em->find(Personnel::class, $u->getId());
    }

    /** @param array<string, mixed> $champs */
    private function envoyer(Personnel $auteur, array $champs): Message
    {
        $reponse = $this->requete('POST', '/api/messages', $this->recharger($auteur), $champs + ['sujet' => 'Sujet', 'contenu' => 'Texte']);
        self::assertSame(201, $reponse->getStatusCode(), (string) $reponse->getContent());

        return $this->em->find(Message::class, $this->json($reponse)['messageId']);
    }

    public function testCopiesLimiteesAuPerimetreCiblageEtAnnee(): void
    {
        $dA = $this->departement('A');
        $dB = $this->departement('B');
        $auteur = $this->personnel($dA);
        $collegue = $this->personnel($dA);
        $ailleurs = $this->personnel($dB);
        $periode = $this->periode($dA);
        $alice = $this->etudiant();
        $this->inscrire($alice, $periode);
        $this->enregistrer();
        $semestreId = $periode->getSemestreProgramme()->getId();
        // Les collections inverses (inscriptions du semestre) se relisent depuis la base.
        $this->em->clear();

        $message = $this->envoyer($auteur, ['destinataireType' => 'SEMESTRES', 'semestreIds' => [$semestreId], 'copiePersonnelIds' => [$collegue->getId(), $ailleurs->getId()]]);

        self::assertCount(2, $message->getDestinataires(), 'l’étudiant et le seul collègue du département');
        self::assertNotNull($message->getAnneeUniversitaire());
        $detail = $this->json($this->requete('GET', '/api/messages/'.$message->getId(), $this->recharger($auteur)));
        self::assertSame([$semestreId], $detail['ciblage']['semestreIds']);
        self::assertSame([$collegue->getId()], $detail['ciblage']['copiePersonnelIds']);
        self::assertFalse($detail['isDestinataire']);
        $recu = $this->json($this->requete('GET', '/api/messages/'.$message->getId(), $this->recharger($collegue)));
        self::assertNull($recu['ciblage'], 'la sélection n’est communiquée qu’à l’auteur');
        self::assertSame(0, $recu['unreadCount']);
    }

    public function testPaginationDeLaBoiteEtDesEnvoyes(): void
    {
        $d = $this->departement();
        $auteur = $this->personnel($d);
        $lecteur = $this->personnel($d);
        $this->enregistrer();
        foreach (range(1, 3) as $i) {
            // Deux destinataires par message : la limite doit compter des messages, pas des lignes jointes.
            $this->envoyer($auteur, ['destinataireType' => 'ENSEIGNANTS', 'enseignantsType' => 'AUCUN', 'copiePersonnelIds' => [$lecteur->getId(), $auteur->getId()]]);
        }

        foreach (['/api/messages' => $lecteur, '/api/messages/sent' => $auteur] as $url => $qui) {
            $page1 = $this->json($this->requete('GET', $url.'?limit=2', $this->recharger($qui)));
            $page2 = $this->json($this->requete('GET', $url.'?limit=2&offset=2', $this->recharger($qui)));
            self::assertCount(2, $page1['messages'], $url);
            self::assertCount(1, $page2['messages'], $url);
            self::assertSame(3, $page1['total'], $url);
        }
    }

    public function testLesCopiesEmailPartentApresLaRequete(): void
    {
        $d = $this->departement();
        $auteur = $this->personnel($d);
        $lecteur = $this->personnel($d);
        $this->enregistrer();
        $message = $this->envoyer($auteur, ['destinataireType' => 'ENSEIGNANTS', 'enseignantsType' => 'AUCUN', 'copiePersonnelIds' => [$lecteur->getId()], 'copieEmail' => true, 'contenu' => '<p>Bonjour</p>']);
        self::assertTrue($message->getDestinataires()->first()->isEmailAEnvoyer());

        $envoi = $this->service(EnvoiEmailsMessage::class);
        self::assertSame(['envoyes' => 1, 'echecs' => 0], $envoi->envoyer(10));
        self::assertSame(['envoyes' => 0, 'echecs' => 0], $envoi->envoyer(10), 'aucun second envoi');
    }
}
