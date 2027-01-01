<?php

declare(strict_types=1);

namespace StageBundle\Assistant;

use App\Assistant\AccesOutil;
use App\Entity\Users\Personnel;
use App\Extension\OutilAssistantInterface;
use Doctrine\ORM\EntityManagerInterface;
use StageBundle\Entity\Stages\StagePeriode;

final readonly class ListerPeriodesStageOutil implements OutilAssistantInterface
{
    /** Lecture des dossiers d'un département : mêmes rôles que StageVoter::canViewStage. */
    public const ROLES_LECTURE = ['ROLE_STAGE_VIEW', 'ROLE_ADMIN_DEPARTEMENT'];

    public function __construct(private EntityManagerInterface $em, private AccesOutil $acces)
    {
    }

    public function nom(): string
    {
        return 'lister_periodes_stage';
    }

    public function libelle(): string
    {
        return 'Périodes de stage que vous suivez';
    }

    public function description(): string
    {
        return 'Liste les périodes de stage dont la personne peut lire les dossiers, avec leur periodeId. À utiliser avant etat_stages.';
    }

    public function parametres(): array
    {
        return ['anneeUniversitaireId' => ['description' => 'Année universitaire ; année active par défaut.', 'requis' => false]];
    }

    public function executer(Personnel $personnel, array $arguments): array
    {
        $annee = $this->acces->annee($arguments['anneeUniversitaireId'] ?? null);
        $periodes = $this->em->createQueryBuilder()
            ->select('p', 's', 'a', 'pn', 'd', 'dep')->from(StagePeriode::class, 'p')
            ->join('p.semestreProgramme', 's')->join('s.annee', 'a')->join('a.pn', 'pn')->join('pn.diplome', 'd')->join('d.departement', 'dep')
            ->where('p.anneeUniversitaire = :annee')->setParameter('annee', $annee)
            ->orderBy('dep.libelle')->addOrderBy('p.dateDebut')->addOrderBy('p.id')
            ->getQuery()->getResult();

        $lignes = [];
        foreach ($periodes as $periode) {
            if ($this->acces->autorise($personnel, self::ROLES_LECTURE, $periode->getDepartement(), 'stage')) {
                $lignes[] = [
                    'periodeId' => $periode->getId(),
                    'periode' => $periode->getLibelle(),
                    'semestre' => $periode->getSemestreProgramme()?->getLibelle(),
                    'diplome' => $periode->getSemestreProgramme()?->getDiplome()?->getLibelle(),
                    'departement' => $periode->getDepartement()?->getLibelle(),
                    'debut' => $periode->getDateDebut()?->format('Y-m-d'),
                    'fin' => $periode->getDateFin()?->format('Y-m-d'),
                ];
            }
        }

        return ['contexte' => $this->acces->contexte(null, $annee), 'periodes' => $lignes];
    }
}
