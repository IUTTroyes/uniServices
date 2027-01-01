<?php

namespace DocumentBundle\Controller;

use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use Doctrine\ORM\EntityManagerInterface;
use DocumentBundle\Entity\Document;
use DocumentBundle\Entity\DocumentFavori;
use DocumentBundle\Repository\DocumentFavoriRepository;
use DocumentBundle\Security\DocumentVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Ajout (PUT) et retrait (DELETE) d'un document visible dans ses propres favoris. */
#[IsGranted('IS_AUTHENTICATED_FULLY')]
#[\App\AnneeUniversitaire\ContexteAnnuel('independant', 'Favoris personnels, sans année universitaire.')]
final class DocumentFavoriController extends AbstractController
{
    #[Route('/api/documents/{id}/favori', name: 'api_document_favori', requirements: ['id' => '\d+'], methods: ['PUT', 'DELETE'])]
    public function __invoke(Document $document, Request $request, DocumentFavoriRepository $favoris, EntityManagerInterface $em): JsonResponse
    {
        $this->denyAccessUnlessGranted(DocumentVoter::VIEW, $document);
        $compte = $this->getUser();
        if (!$compte instanceof Personnel && !$compte instanceof Etudiant) {
            throw $this->createAccessDeniedException();
        }

        $voulu = $request->isMethod('PUT');
        $existant = $favoris->trouver($document, $compte);
        if ($voulu && $existant === null) {
            $em->persist(DocumentFavori::pour($document, $compte));
        } elseif (!$voulu && $existant !== null) {
            $em->remove($existant);
        }
        $em->flush();

        return $this->json(['isFavorite' => $voulu]);
    }
}
