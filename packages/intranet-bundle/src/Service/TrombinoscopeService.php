<?php

namespace IntranetBundle\Service;

use App\Entity\Etudiant\EtudiantScolarite;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Structure\StructureDepartementPersonnel;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use App\Organisation\ContexteEtablissement;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Annuaire illustré d'un département : le strict nécessaire, sans donnée sensible. Les fiches restent protégées par
 * leurs propres opérations, un étudiant n'y accédant qu'à la sienne.
 *
 * Règle RGPD de l'université : un étudiant ne reçoit aucune photo d'étudiant.
 */
final class TrombinoscopeService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ContexteEtablissement $contexte,
    ) {
    }

    /** @return array<string, mixed> */
    public function consulter(Personnel|Etudiant $user, int $departementId, int $anneeId): array
    {
        $departement = $this->em->find(StructureDepartement::class, $departementId);
        if ($departement === null || $departement->getEtablissement() !== $this->contexte->courant()) {
            throw new NotFoundHttpException('Département introuvable.');
        }

        $estEtudiant = $user instanceof Etudiant;
        if ($estEtudiant && $this->em->getRepository(EtudiantScolarite::class)->findOneBy([
            'etudiant' => $user, 'departement' => $departement, 'anneeUniversitaire' => $anneeId, 'actif' => true,
        ]) === null) {
            throw new AccessDeniedException('Le trombinoscope est limité à votre département.');
        }

        /** @var list<EtudiantScolarite> $scolarites */
        $scolarites = $this->em->createQueryBuilder()
            ->select('s', 'e', 'i', 'sem', 'g')
            ->from(EtudiantScolarite::class, 's')
            ->join('s.etudiant', 'e')
            ->leftJoin('s.scolariteSemestre', 'i')
            ->leftJoin('i.semestre', 'sem')
            ->leftJoin('i.groupes', 'g')
            ->where('s.departement = :departement')
            ->andWhere('s.anneeUniversitaire = :annee')
            ->andWhere('e.annee_sortie IS NULL OR e.annee_sortie = 0')
            ->setParameter('departement', $departement)
            ->setParameter('annee', $anneeId)
            ->orderBy('e.nom')->addOrderBy('e.prenom')
            ->getQuery()->getResult();

        $etudiants = [];
        $semestres = [];
        $groupes = [];
        foreach ($scolarites as $scolarite) {
            $etudiant = $scolarite->getEtudiant();
            $id = $etudiant->getId();
            $etudiants[$id] ??= [
                'id' => $id,
                'prenom' => $etudiant->getPrenom(),
                'nom' => $etudiant->getNom(),
                'mail' => $etudiant->getMailUniv(),
                'photo' => $estEtudiant ? null : $etudiant->getPhotoName(),
                'inscriptions' => [],
            ] + ($estEtudiant ? [] : ['numEtudiant' => $etudiant->getNumEtudiant()]);

            foreach ($scolarite->getScolariteSemestre() as $inscription) {
                $semestre = $inscription->getSemestre();
                if ($semestre === null) {
                    continue;
                }
                $semestres[$semestre->getId()] = [
                    'id' => $semestre->getId(),
                    'libelle' => $semestre->getLibelle(),
                    'ordre' => $semestre->getOrdreLmd(),
                ];
                $ids = [];
                foreach ($inscription->getGroupes() as $groupe) {
                    $ids[] = $groupe->getId();
                    // Les groupes parents permettent de descendre CM → TD → TP côté client.
                    for ($courant = $groupe; $courant !== null && !isset($groupes[$courant->getId()]); $courant = $courant->getParent()) {
                        $groupes[$courant->getId()] = [
                            'id' => $courant->getId(),
                            'libelle' => $courant->getLibelle(),
                            'type' => $courant->getType()->value,
                            'parent' => $courant->getParent()?->getId(),
                        ];
                    }
                }
                $etudiants[$id]['inscriptions'][] = ['semestre' => $semestre->getId(), 'groupes' => $ids];
            }
        }

        return [
            'etudiants' => array_values($etudiants),
            'semestres' => array_values($semestres),
            'groupes' => array_values($groupes),
            'personnels' => $this->personnels($departement),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function personnels(StructureDepartement $departement): array
    {
        /** @var list<Personnel> $personnels */
        $personnels = $this->em->createQueryBuilder()
            ->select('p')
            ->from(Personnel::class, 'p')
            ->where('EXISTS (SELECT 1 FROM '.StructureDepartementPersonnel::class.' a WHERE a.personnel = p AND a.departement = :departement)')
            ->setParameter('departement', $departement)
            ->orderBy('p.nom')->addOrderBy('p.prenom')
            ->getQuery()->getResult();

        return array_map(static fn (Personnel $personnel): array => [
            'id' => $personnel->getId(),
            'prenom' => $personnel->getPrenom(),
            'nom' => $personnel->getNom(),
            'mail' => $personnel->getMailUniv(),
            'photo' => $personnel->getPhotoName(),
            'statut' => $personnel->getStatut()?->value,
            'bureau' => $personnel->getBureau(),
            'telephone' => $personnel->getTelBureau(),
        ], $personnels);
    }
}
