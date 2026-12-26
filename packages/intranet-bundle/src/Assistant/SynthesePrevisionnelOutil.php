<?php

declare(strict_types=1);

namespace IntranetBundle\Assistant;

use App\Assistant\AccesOutil;
use App\Assistant\Exception\OutilRefuseException;
use App\Entity\Structure\StructureSemestre;
use App\Entity\Users\Personnel;
use App\Extension\OutilAssistantInterface;
use Doctrine\ORM\EntityManagerInterface;
use IntranetBundle\Repository\Previsionnel\PrevisionnelRepository;
use IntranetBundle\Security\Voter\PrevisionnelVoter;
use IntranetBundle\Service\Previsionnel\SynthesePrevisionnelSemestre;

/**
 * Exige la lecture du semestre entier : comparées à la maquette complète, les seules lignes d'un enseignant
 * donneraient des écarts faux.
 */
final readonly class SynthesePrevisionnelOutil implements OutilAssistantInterface
{
    public function __construct(
        private EntityManagerInterface $em,
        private PrevisionnelRepository $previsionnels,
        private SynthesePrevisionnelSemestre $synthese,
        private AccesOutil $acces,
    ) {
    }

    public function nom(): string
    {
        return 'synthese_previsionnel';
    }

    public function libelle(): string
    {
        return 'Synthèse du prévisionnel';
    }

    public function description(): string
    {
        return 'Compare, pour un semestre, les heures de service prévues par la maquette (tous groupes compris) et celles saisies au prévisionnel, par enseignement et par type (CM, TD, TP). Un écart négatif signifie qu’il manque des heures.';
    }

    public function parametres(): array
    {
        return ['semestreId' => ['description' => 'Identifiant donné par lister_semestres_previsionnel.', 'requis' => true]];
    }

    public function executer(Personnel $personnel, array $arguments): array
    {
        $semestre = $this->em->find(StructureSemestre::class, $arguments['semestreId']);
        $departement = $semestre?->getDepartement();
        if ($semestre === null || !$this->acces->autorise($personnel, PrevisionnelVoter::ROLES_LECTURE, $departement, 'intranet', $semestre)) {
            throw OutilRefuseException::ressource();
        }

        $resultat = $this->synthese->calculer($semestre, $this->previsionnels->findForSemester($semestre));
        $enseignements = [];
        foreach ($resultat['enseignements'] as $ligne) {
            $enseignements[] = [
                'code' => $ligne['enseignement']->getCodeEnseignement(),
                'enseignement' => $ligne['enseignement']->getDisplay(),
                'nbIntervenants' => count($ligne['personnels']),
                'heures' => $this->ecarts($ligne['heures']),
            ];
        }

        return [
            'contexte' => $this->acces->contexte($departement, $semestre->getAnnee()?->getPn()?->getAnneeUniversitaire(), trim($semestre->getDiplome()?->getLibelle().' '.$semestre->getLibelle())),
            'nbGroupes' => $resultat['nbGroupes'],
            'totaux' => $this->ecarts($resultat['totaux']),
            'nbEnseignementsSansIntervenant' => count(array_filter($enseignements, static fn (array $e) => $e['nbIntervenants'] === 0)),
            'enseignements' => $enseignements,
        ];
    }

    /**
     * @param array<string, array{Maquette: float, Previsionnel: float, Diff: float}> $heures
     *
     * @return array<string, array{attendu: float, saisi: float, ecart: float}>
     */
    private function ecarts(array $heures): array
    {
        return array_map(static fn (array $h) => ['attendu' => $h['Maquette'], 'saisi' => $h['Previsionnel'], 'ecart' => $h['Diff']], $heures);
    }
}
