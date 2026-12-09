<?php

namespace QuestionnaireBundle\Tests\Security;

use App\Entity\Structure\StructureDepartement;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use App\Security\DepartmentPermissionChecker;
use App\Security\UserEffectivePermissionService;
use PHPUnit\Framework\TestCase;
use QuestionnaireBundle\Entity\Questionnaires\Questionnaire;
use QuestionnaireBundle\Security\QuestionnaireAccess;
use QuestionnaireBundle\Security\QuestionnaireVoter;
use QuestionnaireBundle\Services\QuestionnaireReglages;

/** Les services entrants doivent appliquer les règles du voter local, sans exception liée à l'auteur. */
final class QuestionnaireAccessTest extends TestCase
{
    private function access(?StructureDepartement $autorise = null, string $role = 'ROLE_QUESTIONNAIRE_MANAGER'): QuestionnaireAccess
    {
        $permissions = $this->createMock(UserEffectivePermissionService::class);
        $permissions->method('hasAnyPermissionInDepartment')->willReturnCallback(
            fn ($user, array $roles, $departement) => $autorise !== null && $departement === $autorise && in_array($role, $roles, true)
        );
        return new QuestionnaireAccess($permissions, $this->createMock(DepartmentPermissionChecker::class), new QuestionnaireVoter($permissions), new QuestionnaireReglages());
    }

    public function testGestionnaireDuDepartementCreeModifieEtSupprime(): void
    {
        $a = new StructureDepartement();
        $b = new StructureDepartement();
        $access = $this->access($a);
        $user = new Personnel();
        self::assertTrue($access->peutGerer($user, (new Questionnaire())->setDepartement($a)));
        self::assertTrue($access->peutSupprimer($user, (new Questionnaire())->setDepartement($a)));
        self::assertFalse($access->peutGerer($user, (new Questionnaire())->setDepartement($b)));
        self::assertTrue($access->peutCreer($user, $a));
        self::assertFalse($access->peutCreer($user, $b));
    }

    public function testDirectionDuDepartementVoitLesResultatsSansGerer(): void
    {
        $a = new StructureDepartement();
        $user = new Personnel();
        $q = (new Questionnaire())->setDepartement($a);
        foreach (['ROLE_CHEF_DEPARTEMENT', 'ROLE_CHEF_DEPT'] as $role) {
            $access = $this->access($a, $role);
            self::assertTrue($access->peutVoir($user, $q), $role);
            self::assertTrue($access->peutVoirSynthese($user, $q), $role);
            self::assertFalse($access->peutGerer($user, $q), $role);
            self::assertFalse($access->peutSupprimer($user, $q), $role);
            self::assertFalse($access->peutCreer($user, $a), $role);
        }
    }

    public function testAutresRolesNeGerentPlus(): void
    {
        $a = new StructureDepartement();
        $user = new Personnel();
        $q = (new Questionnaire())->setDepartement($a);
        foreach (['ROLE_QUALITE', 'ROLE_ADMIN', 'ROLE_RESP_PARCOURS', 'ROLE_DIRECTEUR_ETUDES'] as $role) {
            $access = $this->access($a, $role);
            self::assertFalse($access->peutGerer($user, $q), $role);
            self::assertFalse($access->peutVoirSynthese($user, $q), $role);
        }
    }

    public function testAuteurVoitLesResultatsSansGerer(): void
    {
        $user = new Personnel();
        $q = (new Questionnaire())->setAuthor($user)->setDepartement(new StructureDepartement());
        $access = $this->access();
        self::assertFalse($access->peutGerer($user, $q));
        self::assertFalse($access->peutSupprimer($user, $q));
        self::assertTrue($access->peutVoir($user, $q));
        self::assertTrue($access->peutVoirSynthese($user, $q));
    }

    public function testLectureEtudianteLocaleConserveeSansDroitDEcriture(): void
    {
        $user = new Etudiant();
        $q = new Questionnaire();
        self::assertTrue($this->access()->peutVoir($user, $q));
        self::assertFalse($this->access()->peutGerer($user, $q));
        self::assertFalse($this->access()->peutVoirSynthese($user, $q));
    }
}
