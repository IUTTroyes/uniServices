<?php

namespace App\Controller\Etudiant;

use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use App\Photo\PhotosEtudiants;
use App\Security\UserEffectivePermissionService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Photo d'un étudiant (règle RGPD de l'université) : le personnel de l'établissement où il est inscrit et l'étudiant
 * lui-même. Tout refus répond 404, pour ne pas confirmer l'existence d'un fichier.
 */
#[IsGranted('IS_AUTHENTICATED_FULLY')]
#[\App\AnneeUniversitaire\ContexteAnnuel('independant', 'Photo rattachée à l’identité, quelle que soit l’année.')]
final class PhotoEtudiantController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserEffectivePermissionService $permissions,
    ) {
    }

    #[Route('/api/photos/etudiants/{nom}', name: 'api_photo_etudiant', requirements: ['nom' => '[^/]+'], methods: ['GET'])]
    public function __invoke(string $nom, PhotosEtudiants $photos): BinaryFileResponse
    {
        $chemin = $photos->chemin($nom);
        if ($chemin === null || !$this->autorise($nom)) {
            throw $this->createNotFoundException('Photo introuvable.');
        }

        $reponse = new BinaryFileResponse($chemin);
        // Jamais dans un cache partagé ; le navigateur revalide, les droits pouvant changer.
        $reponse->setPrivate();
        $reponse->headers->addCacheControlDirective('no-cache');
        $reponse->headers->set('X-Content-Type-Options', 'nosniff');

        return $reponse;
    }

    private function autorise(string $nom): bool
    {
        $user = $this->getUser();
        if ($user instanceof Etudiant) {
            return $user->getPhotoName() === $nom;
        }
        if (!$user instanceof Personnel) {
            return false;
        }
        if ($this->permissions->isSuperAdmin($user)) {
            return true;
        }

        // Une balise image n'envoie pas l'établissement sélectionné : on teste ceux du personnel.
        foreach ($this->em->getRepository(Etudiant::class)->findBy(['photoName' => $nom]) as $etudiant) {
            foreach ($etudiant->getScolarites() as $scolarite) {
                $departement = $scolarite->getDepartement();
                if ($departement === null) {
                    continue;
                }
                $etablissement = $departement->getEtablissement();
                if ($etablissement === null || $user->appartientAEtablissement($etablissement)) {
                    return true;
                }
            }
        }

        return false;
    }
}
