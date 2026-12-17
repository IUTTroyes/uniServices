<?php

namespace App\Organisation;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Extension\QueryItemExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use App\Entity\Users\Personnel;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\SecurityBundle\Security;

/** Complète les voters : aucune collection pédagogique ne traverse le contexte sélectionné. */
final class OrganisationQueryExtension implements QueryCollectionExtensionInterface, QueryItemExtensionInterface
{
    public function __construct(private ContexteEtablissement $contexte, private PerimetreOrganisationRegistry $registry, private Security $security) {}

    public function applyToCollection(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        $this->apply($queryBuilder, $queryNameGenerator, $resourceClass);
    }

    public function applyToItem(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, array $identifiers, ?Operation $operation = null, array $context = []): void
    {
        $this->apply($queryBuilder, $queryNameGenerator, $resourceClass);
    }

    private function apply(QueryBuilder $qb, QueryNameGeneratorInterface $names, string $class): void
    {
        $path = $this->registry->chemin($class);
        $user = $this->security->getUser();
        if ($path === null || (!$user instanceof Personnel && !$user instanceof \App\Entity\Users\Etudiant)) return;
        $etablissement = $this->contexte->courant();
        $personalEvent = $class === \App\Entity\Edt\EdtEvent::class && $user instanceof Personnel;
        $personalCondition = null;
        if ($personalEvent) {
            $root = $qb->getRootAliases()[0];
            $owner = $names->generateParameterName('organisationOwner');
            $type = $names->generateParameterName('organisationPersonalEvent');
            $personalCondition = sprintf('(%s.typeEvenement = :%s AND %s.personnel = :%s)', $root, $type, $root, $owner);
            $qb->setParameter($owner, $user)->setParameter($type, \App\Enum\TypeEvenementEdt::Personnel->value);
        }
        if ($etablissement === null) {
            if ($personalCondition !== null) $qb->andWhere($personalCondition);
            elseif ($class === Personnel::class) $qb->andWhere($qb->getRootAliases()[0].'.id = :organisationSelf')->setParameter('organisationSelf', $user->getId());
            else $qb->andWhere('1 = 0');
            return;
        }
        $root = $qb->getRootAliases()[0];
        if ($class === \App\Entity\Scolarite\ScolEnseignement::class) {
            \App\Doctrine\PerimetreEnseignement::contraindre($qb, $root, $path, $etablissement->getId());
            return;
        }
        $national = $class === \UnifolioBundle\Entity\PortfolioModele::class;
        // Questionnaire d'établissement (sans département) et sa structure : rattachés à l'instance, pas à un département.
        $sansDepartement = in_array($class, [
            \QuestionnaireBundle\Entity\Questionnaires\Questionnaire::class,
            \QuestionnaireBundle\Entity\Questionnaires\QuestionnaireSection::class,
            \QuestionnaireBundle\Entity\Questionnaires\QuestionnaireQuestion::class,
        ], true);
        [$sub, $aliases] = \App\Doctrine\SousRequetePerimetre::chemin($qb, $class, $path, 'organisation', $sansDepartement);
        $parameter = $names->generateParameterName('organisation');
        $sub->andWhere($aliases[$path].'.id = :'.$parameter);
        if ($sansDepartement) {
            $parent = substr($path, 0, -strlen('departement.etablissement'));
            $sub->orWhere($aliases[rtrim($parent, '.')].'.departement IS NULL');
        }
        $condition = \App\Doctrine\SousRequetePerimetre::condition($qb, $class, $root, $sub);
        if ($personalCondition !== null) $condition = '('.$condition.' OR '.$personalCondition.')';
        if ($national) $condition = '('.$condition.' OR '.$root.'.departement IS NULL)';
        if ($class === Personnel::class) {
            $selfParameter = $names->generateParameterName('organisationSelf');
            $condition = '('.$condition.' OR '.$root.'.id = :'.$selfParameter.')';
            $qb->setParameter($selfParameter, $user->getId());
        }
        $qb->andWhere($condition)->setParameter($parameter, $etablissement->getId());
    }
}
