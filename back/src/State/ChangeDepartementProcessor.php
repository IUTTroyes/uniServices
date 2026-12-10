<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Structure\StructureDepartementPersonnel;
use App\Repository\Structure\StructureDepartementPersonnelRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;

class ChangeDepartementProcessor implements ProcessorInterface
{
    public function __construct(
        protected Security $security,
        protected StructureDepartementPersonnelRepository $structureDepartementPersonnelRepository,
        private EntityManagerInterface $entityManager,
        private \App\Organisation\ContexteEtablissement $contexte,
    )
    {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): mixed
    {
        $user = $this->security->getUser();
        // Handle the state
        if ($data instanceof StructureDepartementPersonnel && $data->getPersonnel() === $user) {
            //récupérer tous les départements de mon user
            $selected = $this->contexte->courant();
            if ($selected !== null && $data->getDepartement()?->getEtablissement() !== $selected) throw new \Symfony\Component\Security\Core\Exception\AccessDeniedException('Département hors établissement.');
            $departements = array_filter($this->structureDepartementPersonnelRepository->findBy(['personnel' => $user]), fn ($dp) => $selected === null || $dp->getDepartement()?->getEtablissement() === $selected);
            foreach ($departements as $departement) {
                $departement->setDefaut(false);
            }
            $data->setDefaut(true);
            $this->entityManager->flush();
        }
        return array_values(array_filter($this->structureDepartementPersonnelRepository->findBy(['personnel' => $user]), fn ($dp) => $this->contexte->courant() === null || $dp->getDepartement()?->getEtablissement() === $this->contexte->courant()));
    }
}
