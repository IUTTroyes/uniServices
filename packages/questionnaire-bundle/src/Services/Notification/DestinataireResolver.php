<?php

namespace QuestionnaireBundle\Services\Notification;

use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Compte de l'application correspondant à une adresse d'invitation (adresse universitaire ou personnelle).
 * Sans compte (adresse extérieure), l'invitation passe par un e-mail direct.
 */
class DestinataireResolver
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function pourAdresse(?string $email): Etudiant|Personnel|null
    {
        $email = mb_strtolower(trim((string) $email));
        if ($email === '') {
            return null;
        }
        foreach ([Etudiant::class, Personnel::class] as $classe) {
            $compte = $this->em->getRepository($classe)->createQueryBuilder('u')
                ->where('LOWER(u.mailUniv) = :email OR LOWER(u.mailPerso) = :email')
                ->setParameter('email', $email)
                ->setMaxResults(1)
                ->getQuery()
                ->getOneOrNullResult();
            if ($compte !== null) {
                return $compte;
            }
        }

        // Pas de cache : le service est partagé et des entités gardées d'une requête à l'autre seraient détachées.
        return null;
    }

    /**
     * Résout en lot le nom complet (« Prénom Nom ») des comptes correspondant aux adresses fournies.
     *
     * @param iterable<string|null> $emails
     * @return array<string, string> indexé par adresse en minuscules
     */
    public function nomsParAdresses(iterable $emails): array
    {
        $normalisees = [];
        foreach ($emails as $email) {
            $email = mb_strtolower(trim((string) $email));
            if ($email !== '') {
                $normalisees[$email] = true;
            }
        }
        $liste = array_keys($normalisees);
        if ($liste === []) {
            return [];
        }

        $noms = [];
        foreach (array_chunk($liste, 500) as $lot) {
            foreach ([Etudiant::class, Personnel::class] as $classe) {
                $lignes = $this->em->getRepository($classe)->createQueryBuilder('u')
                    ->select('u.mailUniv, u.mailPerso, u.prenom, u.nom')
                    ->where('LOWER(u.mailUniv) IN (:emails) OR LOWER(u.mailPerso) IN (:emails)')
                    ->setParameter('emails', $lot)
                    ->getQuery()
                    ->getArrayResult();

                foreach ($lignes as $ligne) {
                    $nomComplet = trim(trim((string) ($ligne['prenom'] ?? '')).' '.trim((string) ($ligne['nom'] ?? '')));
                    if ($nomComplet === '') {
                        continue;
                    }
                    foreach (['mailUniv', 'mailPerso'] as $champ) {
                        $adresse = mb_strtolower(trim((string) ($ligne[$champ] ?? '')));
                        if ($adresse !== '' && isset($normalisees[$adresse]) && !isset($noms[$adresse])) {
                            $noms[$adresse] = $nomComplet;
                        }
                    }
                }
            }
        }

        return $noms;
    }
}
