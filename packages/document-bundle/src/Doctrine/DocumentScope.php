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
    public function __construct(private ContexteEtablissement $contexte, private Security $security) {}

    public function apply(QueryBuilder $qb, bool $document): void
    {
        $user = $this->security->getUser();
        if (!$user instanceof Personnel && !$user instanceof Etudiant) { $qb->andWhere('1 = 0'); return; }
        $alias = $qb->getRootAliases()[0];
        $e = $this->contexte->courant();
        $qb->andWhere('('.$alias.'.partageInstance = true OR IDENTITY('.$alias.'.etablissement) = :documentInstitution)')->setParameter('documentInstitution', $e?->getId() ?? 0);
        if ($document) {
            $qb->andWhere($alias.'.visibility != :documentOtherAudience')->setParameter('documentOtherAudience', $user instanceof Personnel ? 'ETUDIANT' : 'PERSONNEL');
        }
    }
}
