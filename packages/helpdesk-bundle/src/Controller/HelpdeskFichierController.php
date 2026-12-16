<?php

namespace HelpdeskBundle\Controller;

use HelpdeskBundle\Entity\HelpdeskTicket;
use HelpdeskBundle\Security\TicketVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Pièces jointes d'un ticket, stockées hors webroot (helpdesk.tickets_dir) : seuls ceux qui voient le ticket les
 * téléchargent. Le fichier est désigné par sa position dans files_names, jamais par un nom fourni par le client.
 */
#[IsGranted('IS_AUTHENTICATED_FULLY')]
#[\App\AnneeUniversitaire\ContexteAnnuel('independant', 'Pièce jointe d’un ticket, sans année universitaire.')]
final class HelpdeskFichierController extends AbstractController
{
    public function __construct(
        #[Autowire('%helpdesk.tickets_dir%')]
        private readonly string $dossier,
    ) {}

    #[Route('/api/helpdesk_tickets/{id}/fichiers/{index}', name: 'api_helpdesk_ticket_fichier', requirements: ['id' => '\d+', 'index' => '\d+'], methods: ['GET'])]
    public function telecharger(HelpdeskTicket $ticket, int $index): BinaryFileResponse
    {
        $this->denyAccessUnlessGranted(TicketVoter::CAN_VIEW_TICKET, $ticket);

        $nom = $ticket->getFilesNames()[$index] ?? null;
        $chemin = is_string($nom) && basename($nom) === $nom ? $this->dossier.'/'.$nom : null;
        if ($chemin === null || !is_file($chemin)) {
            throw $this->createNotFoundException('Pièce jointe introuvable.');
        }

        $reponse = new BinaryFileResponse($chemin);
        $reponse->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $nom);
        $reponse->headers->set('X-Content-Type-Options', 'nosniff');
        // Si un navigateur ouvrait quand même le fichier : aucun script, aucun accès à l'application.
        $reponse->headers->set('Content-Security-Policy', "sandbox; default-src 'none'");
        $reponse->headers->set('Cache-Control', 'private, no-cache');

        return $reponse;
    }
}
