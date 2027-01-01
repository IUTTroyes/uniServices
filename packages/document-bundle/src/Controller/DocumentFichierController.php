<?php

namespace DocumentBundle\Controller;

use App\Service\Fichier\FichierRefuseException;
use App\Service\Fichier\StockageFichiers;
use Doctrine\ORM\EntityManagerInterface;
use DocumentBundle\Entity\Document;
use DocumentBundle\Security\DocumentVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Fichier d'un document : dépôt par un gestionnaire ou la personne qui a déposé le document, téléchargement par ceux qui voient le document. */
#[IsGranted('IS_AUTHENTICATED_FULLY')]
#[\App\AnneeUniversitaire\ContexteAnnuel('independant', 'Fichier d’un document, sans année universitaire.')]
final class DocumentFichierController extends AbstractController
{
    public function __construct(
        private readonly StockageFichiers $fichiers,
        private readonly EntityManagerInterface $em,
    ) {
    }

    #[Route('/api/documents/{id}/fichier', name: 'api_document_fichier_depot', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function deposer(Document $document, Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted(DocumentVoter::EDIT, $document);
        $fichier = $request->files->get('file');
        if (!$fichier instanceof UploadedFile) {
            return $this->json(['error' => 'Aucun fichier reçu (fichier trop lourd ?). '.StockageFichiers::CONSEIL], Response::HTTP_BAD_REQUEST);
        }

        try {
            $depot = $this->fichiers->enregistrer($fichier, 'documents');
        } catch (FichierRefuseException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $ancien = str_starts_with((string) $document->getFilename(), 'documents/') ? $document->getFilename() : null;
        $extension = pathinfo($depot['chemin'], \PATHINFO_EXTENSION);
        $document->setFilename($depot['chemin'])->setMimeType($depot['mimeType'])->setFileSize($depot['taille'])->setType(match ($extension) {
            'docx', 'odt' => 'word',
            'xlsx', 'ods', 'csv' => 'excel',
            'pptx', 'odp' => 'powerpoint',
            'png', 'jpg', 'jpeg', 'gif', 'webp' => 'image',
            'txt' => 'text',
            default => 'pdf',
        });
        $document->numeroterDepot();
        $this->em->flush();
        $this->fichiers->supprimer($ancien);

        return $this->json(['type' => $document->getType(), 'fileSize' => $document->getFileSize(), 'mimeType' => $document->getMimeType(), 'version' => $document->getVersion()], Response::HTTP_CREATED);
    }

    #[Route('/api/documents/{id}/fichier', name: 'api_document_fichier_suppression', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function supprimer(Document $document): Response
    {
        $this->denyAccessUnlessGranted(DocumentVoter::EDIT, $document);
        // Comme au remplacement, les fichiers repris de la V3 restent dans le stockage.
        $ancien = str_starts_with((string) $document->getFilename(), 'documents/') ? $document->getFilename() : null;
        $document->setFilename('')->setFileSize(0);
        $this->em->flush();
        $this->fichiers->supprimer($ancien);

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    #[Route('/api/documents/{id}/fichier', name: 'api_document_fichier', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function telecharger(Document $document): Response
    {
        $this->denyAccessUnlessGranted(DocumentVoter::VIEW, $document);
        $chemin = $document->getCheminFichier();
        if ($chemin === null || !is_file($this->fichiers->cheminAbsolu($chemin))) {
            throw $this->createNotFoundException('Aucun fichier pour ce document.');
        }

        $extension = pathinfo($chemin, \PATHINFO_EXTENSION);

        return StockageFichiers::reponse($this->fichiers->cheminAbsolu($chemin), $document->getTitre().($extension !== '' ? '.'.$extension : ''));
    }
}
