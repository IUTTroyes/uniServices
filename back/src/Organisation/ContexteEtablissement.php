<?php

namespace App\Organisation;

use App\Entity\Etablissement;
use App\Entity\Users\Personnel;
use App\Security\UserEffectivePermissionService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/** Le contexte de navigation ne confère jamais de permissions métier. */
final class ContexteEtablissement
{
    public function __construct(private Security $security, private RequestStack $requests, private EntityManagerInterface $em, private UserEffectivePermissionService $permissions, private ?\App\Security\DepartmentPermissionChecker $departements = null) {}

    /** @return list<Etablissement> */
    public function accessibles(): array
    {
        $user = $this->security->getUser();
        if ($user instanceof \App\Entity\Users\Etudiant) {
            $e = $this->departements?->getStudentDepartment($user)?->getEtablissement();
            return $e?->isActif() ? [$e] : [];
        }
        if (!$user instanceof Personnel) return [];
        if ($this->permissions->isSuperAdmin($user) || $user->getInstancePermissions() !== []) {
            return $this->em->getRepository(Etablissement::class)->findBy(['actif' => true], ['libelle' => 'ASC']);
        }
        $result = [];
        foreach ($user->getEtablissementsPersonnel() as $affectation) {
            $e = $affectation->getEtablissement();
            if ($e?->isActif()) $result[$e->getId()] = $e;
        }
        foreach ($user->getDepartementsPersonnel() as $affectation) {
            $e = $affectation->getDepartement()?->getEtablissement();
            if ($e?->isActif()) $result[$e->getId()] = $e;
        }
        return array_values($result);
    }

    public function courant(): ?Etablissement
    {
        $header = $this->requests->getCurrentRequest()?->headers->get('X-Etablissement');
        if ($header !== null && (!ctype_digit($header) || (int) $header < 1)) {
            throw new BadRequestHttpException('Identifiant d’établissement invalide.');
        }
        $accessibles = $this->accessibles();
        if ($header === null) {
            $user = $this->security->getUser();
            $default = $user instanceof Personnel ? $this->permissions->getDefaultEtablissement($user) : null;
            foreach ($accessibles as $etablissement) {
                if ($etablissement === $default || ($default?->getId() !== null && $etablissement->getId() === $default->getId())) return $etablissement;
            }
            return $accessibles[0] ?? null;
        }
        foreach ($accessibles as $etablissement) {
            if ($etablissement->getId() === (int) $header) return $etablissement;
        }
        throw new AccessDeniedHttpException('Établissement inaccessible.');
    }
}
