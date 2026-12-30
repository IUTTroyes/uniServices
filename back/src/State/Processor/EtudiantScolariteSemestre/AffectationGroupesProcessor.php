<?php

namespace App\State\Processor\EtudiantScolariteSemestre;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Etudiant\EtudiantScolariteSemestre;
use App\Entity\Structure\StructureGroupe;
use Doctrine\ORM\PersistentCollection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Affectation d'un étudiant à des groupes : un groupe ajouté doit appartenir à l'un des semestres où l'étudiant est
 * inscrit, dans le département de sa scolarité. Les affectations existantes ne bloquent pas l'enregistrement.
 *
 * @implements ProcessorInterface<EtudiantScolariteSemestre, EtudiantScolariteSemestre>
 */
final readonly class AffectationGroupesProcessor implements ProcessorInterface
{
    public function __construct(
        #[Autowire(service: 'api_platform.doctrine.orm.state.persist_processor')]
        private ProcessorInterface $persistance,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): mixed
    {
        $groupes = $data->getGroupes();
        $ajoutes = $groupes instanceof PersistentCollection ? $groupes->getInsertDiff() : $groupes->toArray();
        foreach ($ajoutes as $groupe) {
            if (!self::autorise($data, $groupe)) {
                throw new UnprocessableEntityHttpException(sprintf(
                    'Le groupe « %s » n\'appartient pas à un semestre de cet étudiant dans son département.',
                    $groupe->getLibelle(),
                ));
            }
        }

        return $this->persistance->process($data, $operation, $uriVariables, $context);
    }

    private static function autorise(EtudiantScolariteSemestre $inscription, StructureGroupe $groupe): bool
    {
        $scolarite = $inscription->getScolarite();
        foreach ($scolarite?->getScolariteSemestre() ?? [] as $autre) {
            $semestre = $autre->getSemestre();
            if ($semestre !== null && $groupe->getSemestres()->contains($semestre)
                && $semestre->getDepartement() === $scolarite->getDepartement()) {
                return true;
            }
        }

        return false;
    }
}
