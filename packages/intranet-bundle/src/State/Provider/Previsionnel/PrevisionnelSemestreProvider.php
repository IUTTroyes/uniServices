<?php

declare(strict_types=1);

namespace IntranetBundle\State\Provider\Previsionnel;

use ApiPlatform\Doctrine\Orm\State\CollectionProvider;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\AnneeUniversitaire\AnneeUniversitaireContext;
use App\Entity\Scolarite\ScolEnseignement;
use App\Repository\Structure\StructureSemestreRepository;
use IntranetBundle\Dto\Previsionnel\PrevisionnelSemestreDto;
use IntranetBundle\Entity\Previsionnel\Previsionnel;
use IntranetBundle\Service\Previsionnel\SynthesePrevisionnelSemestre;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final readonly class PrevisionnelSemestreProvider implements ProviderInterface
{
    public function __construct(
        private CollectionProvider $collectionProvider,
        private StructureSemestreRepository $semestreRepository,
        private AnneeUniversitaireContext $anneeUniversitaireContext,
        private SynthesePrevisionnelSemestre $synthese,
    ) {}

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $semestreId = $operation->getParameters()?->get('semestre')?->getValue(null) ?? $context['filters']['semestre'] ?? null;
        $enseignementId = $operation->getParameters()?->get('enseignement')?->getValue(null) ?? $context['filters']['enseignement'] ?? null;
        $semestre = is_numeric($semestreId) ? $this->semestreRepository->find((int) $semestreId) : null;
        if ($semestre && $this->anneeUniversitaireContext->request()
            && $semestre->getAnnee()?->getPn()?->getAnneeUniversitaire()?->getId() !== $this->anneeUniversitaireContext->requireId()) {
            throw new ConflictHttpException('Le semestre ne correspond pas à l’année universitaire de la requête.');
        }
        $resultat = $this->synthese->calculer(
            $semestre,
            $this->collectionProvider->provide($operation, $uriVariables, $context),
            is_numeric($enseignementId) ? (int) $enseignementId : null,
        );

        $synthese = [];
        foreach ($resultat['enseignements'] as $id => $enseignement) {
            $ligne = $this->enseignementToDto($enseignement['enseignement']);
            $ligne->setId($id);
            $ligne->setPersonnels($enseignement['personnels']);
            $ligne->setGroupes($enseignement['groupes']);
            $ligne->setHeures($enseignement['heures']);
            $synthese[] = $ligne;
        }
        $service = $resultat['service'];

        return [
            array_map($this->formToDto(...), $resultat['lignes']),
            $synthese,
            $resultat['totaux'],
            $resultat['verification'],
            array_map(static fn ($heures) => round($heures, 1), $service),
            [
                'TotalClassique' => round($service['Total'], 1),
                'TotalTd' => round($service['CM'] * ScolEnseignement::MAJORATION_CM + $service['TD'] + $service['TP'], 1),
            ],
            $resultat['nbGroupes'],
        ];
    }

    private function enseignementToDto(ScolEnseignement $enseignement): PrevisionnelSemestreDto
    {
        $dto = new PrevisionnelSemestreDto();
        $dto->setIdEnseignement($enseignement->getId());
        $dto->setCodeEnseignement($enseignement->getCodeEnseignement() ?? '');
        $dto->setLibelleEnseignement($enseignement->getDisplay());
        $dto->setTypeEnseignement($enseignement->getType());

        return $dto;
    }

    public function formToDto(Previsionnel $item): PrevisionnelSemestreDto
    {
        $personnel = $item->getPersonnel();
        $dto = $this->enseignementToDto($item->getEnseignement());
        $dto->setId($item->getId());
        $dto->setIdPersonnel($personnel->getId());
        $dto->setPersonnels([$personnel]);
        $dto->setIntervenant($personnel->getDisplay());
        $dto->setHeures($item->getRepartitionHeures());
        $dto->setGroupes($item->getGroupes());
        $dto->setAnneeUniversitaire($item->getAnneeUniversitaire());

        return $dto;
    }
}
