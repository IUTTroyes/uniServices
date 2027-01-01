<?php

namespace QuestionnaireBundle\Services\Confirmation;

use App\Entity\Structure\StructureDepartement;
use App\Entity\Structure\StructureDepartementPersonnel;
use App\Entity\Structure\StructureSemestre;
use App\Entity\Users\Personnel;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Qui confirme les enseignements d'un semestre, et qui est en copie.
 *  - semestre avec parcours : le responsable du parcours confirme ; chef de département et assistants en copie ;
 *  - sans parcours : le chef de département confirme ; assistants en copie.
 * Le chef de département peut toujours confirmer à la place d'un responsable absent.
 */
class ConfirmationResponsables
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /** @return list<Personnel> */
    public function responsables(StructureSemestre $semestre): array
    {
        $departement = $semestre->getDepartement();
        $diplome = $semestre->getDiplome();
        if ($departement === null || $diplome === null) {
            return [];
        }
        if ($diplome->getParcours() !== null) {
            $responsables = $this->personnes($departement, static fn (StructureDepartementPersonnel $a) => \in_array('ROLE_RESP_PARCOURS', $a->getPermissions(), true)
                && $a->isResponsableParcoursForDiplome($diplome));
            if ($responsables === [] && $diplome->getResponsableDiplome() !== null) {
                $responsables = [$diplome->getResponsableDiplome()];
            }
            if ($responsables !== []) {
                return $responsables;
            }
        }

        return $this->chefs($departement);
    }

    /** @return list<Personnel> personnes informées, hors responsables */
    public function copies(StructureSemestre $semestre): array
    {
        $departement = $semestre->getDepartement();
        if ($departement === null) {
            return [];
        }
        $copies = [];
        foreach ([...$this->chefs($departement), ...$this->avecRole($departement, 'ROLE_ASSISTANT')] as $personne) {
            $copies[$personne->getId()] = $personne;
        }
        foreach ($this->responsables($semestre) as $responsable) {
            unset($copies[$responsable->getId()]);
        }

        return array_values($copies);
    }

    public function peutConfirmer(Personnel $user, StructureSemestre $semestre): bool
    {
        $departement = $semestre->getDepartement();

        return $departement !== null
            && $this->contient([...$this->responsables($semestre), ...$this->chefs($departement)], $user);
    }

    public function estEnCopie(Personnel $user, StructureSemestre $semestre): bool
    {
        return $this->contient($this->copies($semestre), $user);
    }

    /** @return list<Personnel> */
    private function chefs(StructureDepartement $departement): array
    {
        return $this->avecRole($departement, 'ROLE_CHEF_DEPARTEMENT');
    }

    /** @return list<Personnel> */
    private function avecRole(StructureDepartement $departement, string $role): array
    {
        return $this->personnes($departement, static fn (StructureDepartementPersonnel $a) => \in_array($role, $a->getPermissions(), true));
    }

    /**
     * @param callable(StructureDepartementPersonnel): bool $filtre
     *
     * @return list<Personnel>
     */
    private function personnes(StructureDepartement $departement, callable $filtre): array
    {
        $personnes = [];
        foreach ($this->em->getRepository(StructureDepartementPersonnel::class)->findBy(['departement' => $departement]) as $affectation) {
            $personne = $affectation->getPersonnel();
            if ($personne !== null && $filtre($affectation)) {
                $personnes[$personne->getId()] = $personne;
            }
        }

        return array_values($personnes);
    }

    /** @param list<Personnel> $personnes */
    private function contient(array $personnes, Personnel $user): bool
    {
        foreach ($personnes as $personne) {
            if ($personne->getId() === $user->getId()) {
                return true;
            }
        }

        return false;
    }
}
