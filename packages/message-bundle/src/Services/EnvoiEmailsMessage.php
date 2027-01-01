<?php

namespace MessageBundle\Services;

use App\Service\Email\EmailService;
use Doctrine\ORM\EntityManagerInterface;
use MessageBundle\Entity\MessageDestinataire;
use MessageBundle\Repository\MessageDestinataireRepository;
use Psr\Log\LoggerInterface;

/**
 * File des copies par e-mail : l'envoi d'un message ne fait que marquer les destinataires, cette classe expédie ensuite
 * par lots (commande « app:message:envoyer-emails », lancée chaque minute par le planificateur).
 */
final readonly class EnvoiEmailsMessage
{
    public const TENTATIVES_MAX = 3;

    public function __construct(
        private EntityManagerInterface $em,
        private MessageDestinataireRepository $destinataires,
        private EmailService $emails,
        private CheminPieceJointe $chemin,
        private LoggerInterface $logger,
    ) {
    }

    /** @return array{envoyes: int, echecs: int} */
    public function envoyer(int $limite): array
    {
        $bilan = ['envoyes' => 0, 'echecs' => 0];
        foreach ($this->destinataires->findEmailsAEnvoyer($limite) as $destinataire) {
            try {
                if ($this->expedier($destinataire)) {
                    ++$bilan['envoyes'];
                }
                $destinataire->setEmailAEnvoyer(false);
            } catch (\Throwable $e) {
                ++$bilan['echecs'];
                $destinataire->ajouterEmailTentative();
                if ($destinataire->getEmailTentatives() >= self::TENTATIVES_MAX) {
                    $destinataire->setEmailAEnvoyer(false);
                }
                $this->logger->error('Copie e-mail d’un message non envoyée.', ['destinataire' => $destinataire->getId(), 'tentative' => $destinataire->getEmailTentatives(), 'erreur' => $e->getMessage()]);
            }
            // Enregistré un à un : une interruption ne renvoie pas les e-mails déjà partis.
            $this->em->flush();
        }

        return $bilan;
    }

    /** False si le destinataire n'a pas d'adresse. */
    private function expedier(MessageDestinataire $destinataire): bool
    {
        $message = $destinataire->getMessage();
        $personne = $destinataire->getEtudiant() ?? $destinataire->getPersonnel();
        if ($message === null || empty($personne?->getMailUniv())) {
            return false;
        }

        $piecesJointes = [];
        foreach ($message->getPiecesJointes() as $pj) {
            $chemin = ($this->chemin)($pj);
            if (is_file($chemin)) {
                $piecesJointes[] = ['path' => $chemin, 'name' => $pj->getNomOriginal(), 'contentType' => $pj->getMimeType()];
            }
        }

        $expediteur = $message->getExpediteur();
        $prefixe = $destinataire->isCopie() ? '[Copie] ' : ($message->isPrioritaire() ? '[URGENT] ' : '');

        $this->emails->send(
            emailKey: 'message.new_message',
            to: $personne->getMailUniv(),
            context: [
                'message' => $message,
                'sujet' => $prefixe.$message->getSujet(),
                'contenu' => $message->getContenu(),
                'contenu_html' => ContenuMessage::html((string) $message->getContenu()),
                'destinataire_nom' => sprintf('%s %s', $personne->getPrenom(), $personne->getNom()),
                'expediteur_nom' => $expediteur ? sprintf('%s %s', $expediteur->getPrenom(), $expediteur->getNom()) : 'Expéditeur',
                'is_copie' => $destinataire->isCopie(),
                'prioritaire' => $message->isPrioritaire(),
                'date_envoi' => $message->getCreatedAt()?->format('d/m/Y H:i'),
            ],
            departement: $message->getDepartement(),
            attachments: $piecesJointes,
        );

        return true;
    }
}
