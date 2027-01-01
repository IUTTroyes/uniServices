<?php

namespace DocumentBundle\Doctrine;

use App\Entity\Etablissement;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use App\Organisation\ContexteEtablissement;
use Doctrine\ORM\QueryBuilder;
use DocumentBundle\Entity\Document;
use Symfony\Bundle\SecurityBundle\Security;

/** Même périmètre avant pagination pour les collections, compteurs et widgets. */
final readonly class DocumentScope
{
    public function __construct(private ContexteEtablissement $contexte, private Security $security, private \App\Security\UserEffectivePermissionService $permissions) {}

    /** @return list<int> départements dont le compte est membre (affectation, ou scolarité en cours). */
    public static function departements(Personnel|Etudiant $user): array
    {
        $ids = [];
        if ($user instanceof Personnel) {
            foreach ($user->getDepartementsPersonnel() as $affectation) $ids[] = $affectation->getDepartement()?->getId();
        } else {
            foreach ($user->getScolarites() as $scolarite) {
                if ($scolarite->isActif()) $ids[] = $scolarite->getDepartement()?->getId();
            }
        }

        return array_values(array_filter($ids));
    }

    /** @return list<int> semestres dans lesquels l'étudiant est inscrit cette année. */
    public static function semestres(Etudiant $user): array
    {
        $ids = [];
        foreach ($user->getScolarites() as $scolarite) {
            if (!$scolarite->isActif()) continue;
            foreach ($scolarite->getScolariteSemestre() as $inscription) $ids[] = $inscription->getSemestre()?->getId();
        }

        return array_values(array_filter($ids));
    }

    /** Gestion documentaire de l'établissement : voit et range partout. */
    public function gerePartout(Personnel $user, ?Etablissement $etablissement): bool
    {
        return $this->permissions->isSuperAdmin($user)
            || $this->permissions->hasAnyInstancePermission($user, ['ROLE_DOCUMENT_MANAGER'])
            || ($etablissement !== null && $this->permissions->hasAnyPermissionInEtablissement($user, ['ROLE_DOCUMENT_MANAGER'], $etablissement));
    }

    /** @return list<int> départements dont le compte administre les documents. */
    public function departementsAdministres(Personnel $user): array
    {
        $ids = [];
        foreach ($user->getDepartementsPersonnel() as $affectation) {
            $departement = $affectation->getDepartement();
            if ($departement !== null && $this->permissions->hasAnyPermissionInDepartment($user, ['ROLE_ADMIN_DEPARTEMENT'], $departement)) $ids[] = $departement->getId();
        }

        return array_values(array_filter($ids));
    }

    public function apply(QueryBuilder $qb, bool $document): void
    {
        $user = $this->security->getUser();
        if (!$user instanceof Personnel && !$user instanceof Etudiant) { $qb->andWhere('1 = 0'); return; }
        $alias = $qb->getRootAliases()[0];
        $e = $this->contexte->courant();
        $qb->andWhere('('.$alias.'.partageInstance = true OR IDENTITY('.$alias.'.etablissement) = :documentInstitution)')->setParameter('documentInstitution', $e?->getId() ?? 0);
        if (!$document || ($user instanceof Personnel && $this->gerePartout($user, $e))) {
            return;
        }

        $membre = '('.$alias.'.departement IS NULL OR IDENTITY('.$alias.'.departement) IN (:documentDepartements))';
        $audiences = [
            $alias.".visibility = 'PUBLIC'",
            '('.$alias.".visibility = 'DEPARTEMENT' AND IDENTITY(".$alias.'.departement) IN (:documentDepartements))',
        ];
        if ($user instanceof Personnel) {
            $types = $alias.'.typesPersonnel IS NULL';
            if ($user->getStatut() !== null) {
                $types .= ' OR '.$alias.'.typesPersonnel LIKE :documentStatut';
                $qb->setParameter('documentStatut', '%"'.$user->getStatut()->value.'"%');
            }
            $audiences[] = '('.$alias.".visibility = 'PERSONNEL' AND ".$membre.' AND ('.$types.'))';
            $administres = $this->departementsAdministres($user);
            if ($administres !== []) {
                $audiences[] = 'IDENTITY('.$alias.'.departement) IN (:documentAdministres)';
                $qb->setParameter('documentAdministres', $administres);
            }
            $audiences[] = 'IDENTITY('.$alias.'.deposePar) = :documentDeposant';
            $qb->setParameter('documentDeposant', $user->getId() ?? 0);
        } else {
            $audiences[] = '('.$alias.".visibility = 'ETUDIANT' AND ".$membre.' AND ('.$alias.'.semestres IS EMPTY OR EXISTS ('
                .'SELECT dcible.id FROM '.Document::class.' dcible JOIN dcible.semestres scible WHERE dcible = '.$alias.' AND scible.id IN (:documentSemestres))))';
            $qb->setParameter('documentSemestres', self::semestres($user) ?: [0]);
        }
        $qb->andWhere(implode(' OR ', $audiences))->setParameter('documentDepartements', self::departements($user) ?: [0]);
    }
}
