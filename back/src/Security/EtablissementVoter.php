<?php

namespace App\Security;

use App\Entity\Etablissement;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use App\Organisation\SuppressionEtablissement;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class EtablissementVoter extends Voter
{
    public const VIEW = 'ETABLISSEMENT_VIEW';
    /** Suppression définitive : super administrateur, établissement désactivé et qui n'est pas le dernier. */
    public const SUPPRIMER = 'ETABLISSEMENT_SUPPRIMER';
    /** Modifier l'identité d'un établissement existant : super administrateur ou ROLE_ETAB_ADMIN de cet établissement. La création reste au super administrateur. */
    public const EDIT = 'CAN_EDIT_ETABLISSEMENT';
    /** Écrans de Configuration propres à un établissement : super administrateur ou ROLE_ETAB_ADMIN de cet établissement. */
    public const CONFIGURER = 'ETABLISSEMENT_CONFIGURER';
    /** Accès au menu Configuration (sans sujet) : super administrateur ou administrateur d'au moins un établissement. */
    public const CONFIGURATION_ACCES = 'CONFIGURATION_ACCES';

    public function __construct(
        private UserEffectivePermissionService $permissions,
        private DepartmentPermissionChecker $departements,
        private SuppressionEtablissement $suppression,
    ) {}

    protected function supports(string $attribute, mixed $subject): bool
    {
        if ($attribute === self::CONFIGURATION_ACCES) return true;
        // Sans établissement (ressource encore non rattachée) : seul le super administrateur passe.
        if ($attribute === self::CONFIGURER) return $subject === null || $subject instanceof Etablissement;
        return in_array($attribute, [self::VIEW, self::SUPPRIMER, self::EDIT, self::CONFIGURER], true) && $subject instanceof Etablissement;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if ($attribute === self::CONFIGURATION_ACCES) {
            return $user instanceof Personnel && $this->permissions->accedeConfiguration($user);
        }
        if ($attribute === self::EDIT) {
            return $user instanceof Personnel && ($this->permissions->isSuperAdmin($user)
                || ($subject->getId() !== null && $this->permissions->estAdminEtablissement($user, $subject)));
        }
        if ($attribute === self::CONFIGURER) {
            return $user instanceof Personnel && $this->permissions->administreEtablissement($user, $subject);
        }
        if ($attribute === self::SUPPRIMER) {
            return $user instanceof Personnel && $this->permissions->isSuperAdmin($user) && $this->suppression->raisonRefus($subject) === null;
        }
        if ($user instanceof Personnel) {
            return $this->permissions->isSuperAdmin($user) || ($subject->isActif()
                && ($user->appartientAEtablissement($subject) || $user->getInstancePermissions() !== []));
        }
        return $user instanceof Etudiant && $subject->isActif()
            && $this->departements->getStudentDepartment($user)?->getEtablissement()?->getId() === $subject->getId();
    }
}
