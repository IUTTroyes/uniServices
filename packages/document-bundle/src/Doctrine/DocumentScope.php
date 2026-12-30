<?php

namespace DocumentBundle\Doctrine;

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

    public function apply(QueryBuilder $qb, bool $document): void
    {
        $user = $this->security->getUser();
        if (!$user instanceof Personnel && !$user instanceof Etudiant) { $qb->andWhere('1 = 0'); return; }
        $alias = $qb->getRootAliases()[0];
        $e = $this->contexte->courant();
        $qb->andWhere('('.$alias.'.partageInstance = true OR IDENTITY('.$alias.'.etablissement) = :documentInstitution)')->setParameter('documentInstitution', $e?->getId() ?? 0);
        if ($document) {
            $gestionnaire = $user instanceof Personnel && ($this->permissions->isSuperAdmin($user)
                || $this->permissions->hasAnyInstancePermission($user, ['ROLE_DOCUMENT_MANAGER'])
                || ($e !== null && $this->permissions->hasAnyPermissionInEtablissement($user, ['ROLE_DOCUMENT_MANAGER'], $e)));
            if (!$gestionnaire) {
                $qb->andWhere($alias.'.visibility != :documentDepartement OR IDENTITY('.$alias.'.departement) IN (:documentDepartements)')
                    ->setParameter('documentDepartement', 'DEPARTEMENT')->setParameter('documentDepartements', self::departements($user) ?: [0]);
            }
            $qb->andWhere($alias.'.visibility != :documentOtherAudience')->setParameter('documentOtherAudience', $user instanceof Personnel ? 'ETUDIANT' : 'PERSONNEL');
        }
    }
}
