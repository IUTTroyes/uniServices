<?php

declare(strict_types=1);

namespace IntranetBundle\Assistant;

use App\Assistant\AccesOutil;
use App\Entity\Structure\StructureSemestre;
use App\Entity\Users\Personnel;
use App\Extension\OutilAssistantInterface;
use Doctrine\ORM\EntityManagerInterface;
use IntranetBundle\Security\Voter\PrevisionnelVoter;

final readonly class ListerSemestresPrevisionnelOutil implements OutilAssistantInterface
{
    public function __construct(private EntityManagerInterface $em, private AccesOutil $acces)
    {
    }

    public function nom(): string
    {
        return 'lister_semestres_previsionnel';
    }

    public function libelle(): string
    {
        return 'Semestres dont vous suivez le prévisionnel';
    }

    public function description(): string
    {
        return 'Liste les semestres dont la personne peut lire tout le prévisionnel, avec leur semestreId. À utiliser avant synthese_previsionnel.';
    }

    public function parametres(): array
    {
        return ['anneeUniversitaireId' => ['description' => 'Année universitaire ; année active par défaut.', 'requis' => false]];
    }

    public function executer(Personnel $personnel, array $arguments): array
    {
        $annee = $this->acces->annee($arguments['anneeUniversitaireId'] ?? null);
        $semestres = $this->em->createQueryBuilder()
            ->select('s', 'a', 'pn', 'd', 'dep')->from(StructureSemestre::class, 's')
            ->join('s.annee', 'a')->join('a.pn', 'pn')->join('pn.diplome', 'd')->join('d.departement', 'dep')
            ->where('pn.anneeUniversitaire = :annee')->setParameter('annee', $annee)
            ->orderBy('dep.libelle')->addOrderBy('d.libelle')->addOrderBy('s.ordreLmd')->addOrderBy('s.id')
            ->getQuery()->getResult();

        $lignes = [];
        foreach ($semestres as $semestre) {
            if ($this->acces->autorise($personnel, PrevisionnelVoter::ROLES_LECTURE, $semestre->getDepartement(), 'intranet', $semestre)) {
                $lignes[] = [
                    'semestreId' => $semestre->getId(),
                    'semestre' => $semestre->getLibelle(),
                    'anneeFormation' => $semestre->getAnnee()?->getLibelle(),
                    'diplome' => $semestre->getDiplome()?->getLibelle(),
                    'departement' => $semestre->getDepartement()?->getLibelle(),
                ];
            }
        }

        return ['contexte' => $this->acces->contexte(null, $annee), 'semestres' => $lignes];
    }
}
