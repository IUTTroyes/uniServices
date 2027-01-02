<?php

namespace StageBundle\Doctrine;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Extension\QueryItemExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use App\Entity\Etudiant\EtudiantScolariteSemestre;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use App\Security\UserEffectivePermissionService;
use Doctrine\ORM\QueryBuilder;
use StageBundle\Entity\Stages\StageEtudiant;
use StageBundle\Entity\Stages\StageEvaluationCritere;
use StageBundle\Entity\Stages\StagePeriode;
use StageBundle\Entity\Stages\StagePeriodeInterruption;
use StageBundle\Entity\Stages\StagePeriodeSoutenance;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Lecture des périodes et de leur paramétrage (soutenances, interruptions, critères), à l'unité comme en liste :
 *  - étudiant : les périodes de ses années de formation, et celles où il a un dossier ;
 *  - personnel : les périodes des départements où il a un droit sur les stages, et celles où il est tuteur ;
 *    en liste, le département sélectionné restreint encore (sauf filtre « departement » explicite) ;
 *  - super administrateur : tout.
 * Dans tous les cas, un brouillon n'est lu que par son auteur et son responsable principal.
 */
final readonly class StagePeriodeAccessExtension implements QueryCollectionExtensionInterface, QueryItemExtensionInterface
{
    private const ROLES = ['ROLE_STAGE_VIEW', 'ROLE_STAGE_MANAGER', 'ROLE_ADMIN_DEPARTEMENT'];
    private const PARAMETRAGE = [StagePeriodeSoutenance::class, StagePeriodeInterruption::class, StageEvaluationCritere::class];

    public function __construct(
        private Security $security,
        private UserEffectivePermissionService $permissions,
        private RequestStack $requests,
    ) {
    }

    public function applyToCollection(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        $this->restreindre($queryBuilder, $queryNameGenerator, $resourceClass, true);
    }

    public function applyToItem(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, array $identifiers, ?Operation $operation = null, array $context = []): void
    {
        $this->restreindre($queryBuilder, $queryNameGenerator, $resourceClass, false);
    }

    private function masquerBrouillons(QueryBuilder $qb, QueryNameGeneratorInterface $noms, bool $parametrage, mixed $user): void
    {
        $racine = $qb->getRootAliases()[0];
        $periode = $parametrage ? sprintf('IDENTITY(%s.stagePeriode)', $racine) : $racine.'.id';
        $p = $noms->generateJoinAlias('publiee');
        $condition = sprintf('%s.brouillon = false', $p);
        if ($user instanceof Personnel) {
            $moi = $noms->generateParameterName('auteur');
            $condition .= sprintf(' OR %1$s.auteur = :%2$s OR %1$s.responsablePrincipal = :%2$s', $p, $moi);
            $qb->setParameter($moi, $user);
        }
        $qb->andWhere(sprintf('%s IN (SELECT %s.id FROM %s %s WHERE %s)', $periode, $p, StagePeriode::class, $p, $condition));
    }

    private function restreindre(QueryBuilder $qb, QueryNameGeneratorInterface $noms, string $resourceClass, bool $liste): void
    {
        $parametrage = \in_array($resourceClass, self::PARAMETRAGE, true);
        if (!$parametrage && $resourceClass !== StagePeriode::class) {
            return;
        }
        $user = $this->security->getUser();
        $this->masquerBrouillons($qb, $noms, $parametrage, $user);
        if ($user instanceof Personnel && $this->permissions->isSuperAdmin($user)) {
            return;
        }
        if (!$user instanceof Personnel && !$user instanceof Etudiant) {
            $qb->andWhere('1 = 0');

            return;
        }
        $racine = $qb->getRootAliases()[0];
        $periode = $parametrage ? sprintf('IDENTITY(%s.stagePeriode)', $racine) : $racine.'.id';

        [$p, $s, $d, $moi] = [$noms->generateJoinAlias('p'), $noms->generateJoinAlias('s'), $noms->generateJoinAlias('dossier'), $noms->generateParameterName('moi')];
        $qb->setParameter($moi, $user);

        if ($user instanceof Etudiant) {
            [$ess, $se, $sco] = [$noms->generateJoinAlias('ess'), $noms->generateJoinAlias('se'), $noms->generateJoinAlias('sco')];
            $qb->andWhere(sprintf(
                '%1$s IN (SELECT %2$s.id FROM %3$s %2$s JOIN %2$s.semestreProgramme %4$s WHERE IDENTITY(%4$s.annee) IN '
                .'(SELECT IDENTITY(%5$s.annee) FROM %6$s %7$s JOIN %7$s.semestre %5$s JOIN %7$s.scolarite %8$s WHERE %8$s.etudiant = :%9$s)) '
                .'OR %1$s IN (SELECT IDENTITY(%10$s.stagePeriode) FROM %11$s %10$s WHERE %10$s.etudiant = :%9$s)',
                $periode, $p, StagePeriode::class, $s, $se, EtudiantScolariteSemestre::class, $ess, $sco, $moi, $d, StageEtudiant::class,
            ));

            return;
        }

        [$a, $pn, $di, $dep] = [$noms->generateJoinAlias('a'), $noms->generateJoinAlias('pn'), $noms->generateJoinAlias('di'), $noms->generateJoinAlias('dep')];
        $conditions = [];
        if (!$this->permissions->hasAnyInstancePermission($user, self::ROLES)) {
            $departements = [];
            foreach ($user->getDepartementsPersonnel() as $affectation) {
                $departement = $affectation->getDepartement();
                if ($departement?->getId() !== null && $this->permissions->hasAnyPermissionInDepartment($user, self::ROLES, $departement)) {
                    $departements[] = $departement->getId();
                }
            }
            $etablissements = $this->permissions->etablissementIdsAvecRoles($user, self::ROLES);
            $ids = $noms->generateParameterName('departements');
            $etabs = $noms->generateParameterName('etablissements');
            $conditions[] = sprintf('(%1$s.id IN (:%2$s) OR IDENTITY(%1$s.etablissement) IN (:%3$s))', $dep, $ids, $etabs);
            $qb->setParameter($ids, $departements ?: [0])->setParameter($etabs, $etablissements ?: [0]);
        }
        $requete = $this->requests->getCurrentRequest();
        $selection = $requete?->headers->get('X-Departement');
        if ($liste && $selection !== null && ctype_digit($selection) && !$requete->query->has('departement')) {
            $choisi = $noms->generateParameterName('selection');
            $conditions[] = sprintf('%s.id = :%s', $dep, $choisi);
            $qb->setParameter($choisi, (int) $selection);
        }
        if ($conditions === []) {
            $qb->getParameters()->removeElement($qb->getParameter($moi));

            return;
        }

        $qb->andWhere(sprintf(
            '%1$s IN (SELECT %2$s.id FROM %3$s %2$s JOIN %2$s.semestreProgramme %4$s JOIN %4$s.annee %5$s JOIN %5$s.pn %6$s '
            .'JOIN %6$s.diplome %7$s JOIN %7$s.departement %8$s WHERE %9$s) '
            .'OR %1$s IN (SELECT IDENTITY(%10$s.stagePeriode) FROM %11$s %10$s WHERE %10$s.tuteurUniversitaire = :%12$s)',
            $periode, $p, StagePeriode::class, $s, $a, $pn, $di, $dep, implode(' AND ', $conditions), $d, StageEtudiant::class, $moi,
        ));
    }
}
