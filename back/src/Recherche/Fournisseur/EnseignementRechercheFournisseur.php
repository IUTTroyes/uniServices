<?php

namespace App\Recherche\Fournisseur;

use ApiPlatform\Doctrine\Orm\Util\QueryNameGenerator;
use App\AnneeUniversitaire\AnneeUniversitaireContext;
use App\Entity\Scolarite\ScolEnseignement;
use App\Entity\Scolarite\ScolEnseignementUe;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use App\Organisation\OrganisationQueryExtension;
use App\Recherche\FiltreTexte;
use App\Recherche\GroupeRecherche;
use App\Recherche\RechercheFournisseurInterface;
use App\Recherche\ResultatRecherche;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Ressources, SAÉ et matières de l'année universitaire sélectionnée (à défaut l'année active). Visibles de tous
 * (ScolariteVoter::CAN_VIEW_ENSEIGNEMENT), dans les limites de l'établissement comme la collection API.
 */
#[AsTaggedItem(priority: 80)]
final readonly class EnseignementRechercheFournisseur implements RechercheFournisseurInterface
{
    public function __construct(
        private EntityManagerInterface $em,
        private OrganisationQueryExtension $organisation,
        private AnneeUniversitaireContext $annees,
    ) {
    }

    public function type(): string
    {
        return 'enseignement';
    }

    public function libelle(): string
    {
        return 'Enseignements';
    }

    public function module(): string
    {
        return 'intranet';
    }

    public function accessible(Personnel|Etudiant $user): bool
    {
        return true;
    }

    public function rechercher(Personnel|Etudiant $user, array $termes, int $limite, ?array $departements = null): GroupeRecherche
    {
        $annee = $this->annee();
        if ($annee === null) {
            return new GroupeRecherche($this->type(), $this->libelle(), 0, []);
        }

        $qb = $this->em->createQueryBuilder()->select('e')->from(ScolEnseignement::class, 'e')->andWhere('e.suspendu = false');
        FiltreTexte::appliquer($qb, $termes, ['e.libelle', 'e.libelle_court', 'e.codeEnseignement', 'e.motsCles']);
        $this->organisation->applyToCollection($qb, new QueryNameGenerator(), ScolEnseignement::class);
        $this->annees->apply($qb, ScolEnseignement::class, 'e', $annee);
        if ($departements !== null) {
            $this->limiter($qb, $departements);
        }

        $total = (int) (clone $qb)->select('COUNT(DISTINCT e.id)')->getQuery()->getSingleScalarResult();
        /** @var list<ScolEnseignement> $enseignements */
        $enseignements = $total === 0 ? [] : $qb
            ->orderBy('e.codeEnseignement')->addOrderBy('e.libelle')->addOrderBy('e.id')
            ->setMaxResults($limite)
            ->getQuery()->getResult();

        return new GroupeRecherche($this->type(), $this->libelle(), $total, array_map($this->resultat(...), $enseignements));
    }

    /** @param list<int> $departements */
    private function limiter(QueryBuilder $qb, array $departements): void
    {
        $chaine = 'SELECT 1 FROM '.ScolEnseignementUe::class.' re JOIN re.ue ru JOIN ru.semestre rs JOIN rs.annee ra JOIN ra.pn rp'
            .' JOIN rp.diplome rd WHERE re.enseignement = e AND rd.departement IN (:departements)';
        $qb->andWhere('EXISTS ('.$chaine.')')->setParameter('departements', $departements ?: [0]);
    }

    private function annee(): ?int
    {
        try {
            return $this->annees->id($this->annees->request()?->headers->get(AnneeUniversitaireContext::HEADER) ?? 'courante');
        } catch (BadRequestHttpException) {
            return null;
        }
    }

    private function resultat(ScolEnseignement $enseignement): ResultatRecherche
    {
        $semestres = $departements = [];
        foreach ($enseignement->getEnseignementUes() as $lien) {
            $departements[] = $lien->getUe()?->getSemestre()?->getAnnee()?->getPn()?->getDiplome()?->getDepartement();
            $libelle = $lien->getUe()?->getSemestre()?->getLibelle();
            if ($libelle !== null) {
                $semestres[$libelle] = true;
            }
        }
        $details = array_filter([$enseignement->getType()->getLibelle(), implode(', ', \array_slice(array_keys($semestres), 0, 3))]);

        return new ResultatRecherche(
            $this->type(),
            (int) $enseignement->getId(),
            trim($enseignement->getCodeEnseignement().' '.$enseignement->getLibelle()),
            implode(' · ', $details),
            'pi pi-book',
            '/intranet/enseignements/'.$enseignement->getId(),
            $departements,
        );
    }
}
