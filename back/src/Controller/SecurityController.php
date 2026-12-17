<?php

namespace App\Controller;

use App\ApiDto\Security\ResetPasswordDto;
use App\Security\CorePermissionProvider;
use App\Entity\ResetToken;
use App\Repository\EtudiantRepository;
use App\Repository\PersonnelRepository;
use App\Repository\ResetTokenRepository;
use App\Security\DepartmentPermissionChecker;
use App\Security\PermissionRegistry;
use App\Security\PermissionResolver;
use App\Security\UserEffectivePermissionService;
use App\Security\UserPackageResolver;
use App\Entity\Users\Personnel;
use App\Entity\Users\Etudiant;
use App\Repository\Structure\StructureDepartementPersonnelRepository;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTCreatedEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[\App\AnneeUniversitaire\ContexteAnnuel('independant', 'Identité, paramétrage partagé ou données sans année universitaire.')]
class SecurityController extends AbstractController
{
    public function __construct(
        private readonly EtudiantRepository $etudiantRepository,
        private readonly PersonnelRepository $personnelRepository,
        private readonly ResetTokenRepository $resetTokenRepository,
    ) {

    }

    #[Route('/api/login', name: 'api_login', methods: ['POST'])]
    public function login(
        Request $request,
        JWTTokenManagerInterface $jwtManager,
        EventDispatcherInterface $dispatcher,
    ): JsonResponse
    {
        $user = $this->getUser();
        if (!$user) {
            // HelpdeskMessage générique pour ne pas révéler si l'utilisateur existe ou non
            return new JsonResponse(['error' => 'Identifiants invalides'], JsonResponse::HTTP_UNAUTHORIZED);
        }

        // Générez un token JWT pour l'utilisateur authentifié
        $token = $jwtManager->create($user);

        // ajouter l'ID de l'utilisateur au token
        $dispatcher->dispatch(new JWTCreatedEvent(['token' => $token], $user));

        $response = new JsonResponse([
            'token' => $token
        ]);

        // Ajouter des en-têtes de sécurité
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate');
        $response->headers->set('Pragma', 'no-cache');

        return $response;
    }

    #[Route('/api/change_password', name: 'api_reset_pwd', methods: ['POST'])]
    #[IsGranted('PUBLIC_ACCESS')]
    public function changePassword(
        Request $request,
        MailerInterface $mailer,
        #[Autowire(service: 'limiter.password_reset')] RateLimiterFactory $passwordResetLimiter
    ): JsonResponse
    {
        // Rate limiting : max 3 demandes par IP par heure
        $limiter = $passwordResetLimiter->create($request->getClientIp());
        if (false === $limiter->consume(1)->isAccepted()) {
            return new JsonResponse(
                ['message' => 'Trop de demandes. Veuillez réessayer plus tard.'],
                JsonResponse::HTTP_TOO_MANY_REQUESTS
            );
        }

        $emailAddress = $request->getContent();

        // chercher un utilisateur par son email dans les champs mail_univ ou mail_perso des entités Etudiant et Personnel
        $user = $this->personnelRepository->findOneBy(['mailUniv' => $emailAddress])
            ?? $this->personnelRepository->findOneBy(['mailPerso' => $emailAddress])
            ?? $this->etudiantRepository->findOneBy(['mailUniv' => $emailAddress])
            ?? $this->etudiantRepository->findOneBy(['mailPerso' => $emailAddress]);

        // si on trouve l'utilisateur
        if ($user) {
            // Nettoyer les anciens tokens pour cet utilisateur
            $this->resetTokenRepository->removeExpiredTokens();

            // Supprimer les anciens tokens de cet utilisateur (un seul token actif à la fois)
            $this->resetTokenRepository->removeTokensForUser($user);

            // Générer un token de réinitialisation
            $resetToken = bin2hex(random_bytes(32));

            // Stocker le HASH du token (pas le token en clair)
            // Ainsi, si la BDD est compromise, les tokens ne peuvent pas être utilisés
            $hashedToken = hash('sha256', $resetToken);

            // Créer et sauvegarder le token en base
            $tokenEntity = new ResetToken();
            $tokenEntity->setToken($hashedToken);

            // Associer le token à l'utilisateur (étudiant ou personnel)
            if ($user->getTypeUser() === 'etudiant') {
                $tokenEntity->setEtudiant($user);
            } else {
                $tokenEntity->setPersonnel($user);
            }

            $this->resetTokenRepository->save($tokenEntity, true);

            // Construire le mail de réinitialisation (le front est servi sous /app/)
            $resetUrl = sprintf(
                '%s/app/auth/reset-password/confirm?token=%s',
                rtrim((string) ($_ENV['URL_FRONTEND'] ?? ''), '/'),
                urlencode($resetToken)
            );

            // Déterminer l'adresse email à utiliser (mail universitaire en priorité, sinon mail personnel)
            $recipientEmail = $user->getMailUniv() ?? $user->getMailPerso();

            $email = (new TemplatedEmail())
                ->from('no-reply@univ-reims.fr')
                ->to($recipientEmail)
                ->subject('UniServices - Réinitialisation de mot de passe')
                ->htmlTemplate('emails/reset_password.html.twig')
                ->context(['resetUrl' => $resetUrl, 'user' => $user]);
            $mailer->send($email);

            return new JsonResponse(['message' => 'Un email de réinitialisation a été envoyé si l\'adresse existe dans notre système.'], JsonResponse::HTTP_OK);
        }

        // Pour des raisons de sécurité, ne pas indiquer si l'email existe ou non
        return new JsonResponse(['message' => 'Un email de réinitialisation a été envoyé si l\'adresse existe dans notre système.'], JsonResponse::HTTP_OK);
    }


    #[Route('/api/reset_password', name: 'api_reset_password', methods: ['POST'])]
    #[IsGranted('PUBLIC_ACCESS')]
    public function resetPassword(
        Request $request,
        UserPasswordHasherInterface $passwordHasher,
        ValidatorInterface $validator,
        #[Autowire(service: 'limiter.password_reset')] RateLimiterFactory $passwordResetLimiter
    ): JsonResponse
    {
        // Rate limiting : protection contre le brute force
        $limiter = $passwordResetLimiter->create($request->getClientIp());
        if (false === $limiter->consume(1)->isAccepted()) {
            return new JsonResponse(
                ['error' => 'Trop de tentatives. Veuillez réessayer plus tard.'],
                JsonResponse::HTTP_TOO_MANY_REQUESTS
            );
        }

        $data = json_decode($request->getContent(), true);

        if (!isset($data['token']) || !isset($data['password'])) {
            return new JsonResponse(['error' => 'Token et mot de passe requis'], JsonResponse::HTTP_BAD_REQUEST);
        }

        // Créer et valider le DTO
        $resetPasswordDto = new ResetPasswordDto();
        $resetPasswordDto->token = $data['token'];
        $resetPasswordDto->password = $data['password'];

        $errors = $validator->validate($resetPasswordDto);

        if (count($errors) > 0) {
            $errorMessages = [];
            foreach ($errors as $error) {
                $errorMessages[] = $error->getMessage();
            }
            return new JsonResponse(['error' => $errorMessages], JsonResponse::HTTP_BAD_REQUEST);
        }

        $token = $data['token'];
        $password = $data['password'];

        // Hasher le token reçu pour le comparer avec celui stocké en base
        $hashedToken = hash('sha256', $token);

        // Rechercher le token dans la base de données
        $resetToken = $this->resetTokenRepository->findOneByTokenSecure($hashedToken);

        if (!$resetToken) {
            return new JsonResponse(['error' => 'Token invalide'], JsonResponse::HTTP_BAD_REQUEST);
        }

        // Vérifier si le token n'est pas expiré
        if ($resetToken->isExpired()) {
            $this->resetTokenRepository->remove($resetToken, true);
            return new JsonResponse(['error' => 'Token expiré'], JsonResponse::HTTP_BAD_REQUEST);
        }

        // Récupérer l'utilisateur associé au token
        $user = $resetToken->getUser();

        if (!$user) {
            return new JsonResponse(['error' => 'Utilisateur non trouvé'], JsonResponse::HTTP_BAD_REQUEST);
        }

        // Hasher le nouveau mot de passe
        $hashedPassword = $passwordHasher->hashPassword($user, $password);
        $user->setPassword($hashedPassword);

        // Sauvegarder le nouveau mot de passe
        $entityManager = $this->resetTokenRepository->getEntityManager();
        $entityManager->persist($user);

        // Supprimer le token
        $entityManager->remove($resetToken);
        $entityManager->flush();

        return new JsonResponse(['message' => 'Mot de passe réinitialisé avec succès'], JsonResponse::HTTP_OK);
    }

    #[Route(path: '/api/me/security-context', name: 'api_me_security_context', methods: ['GET'])]
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    public function getSecurityContext(
        DepartmentPermissionChecker $checker,
        StructureDepartementPersonnelRepository $sdpRepo,
        PermissionResolver $resolver,
        UserEffectivePermissionService $effectivePermissionService,
        UserPackageResolver $packageResolver,
        \App\Organisation\ContexteEtablissement $contexte,
        \App\Repository\Structure\StructureDepartementRepository $departementsRepository,
    ): JsonResponse
    {
        $user = $this->getUser();
        if (!$user) {
            return new JsonResponse(['message' => 'Non authentifié'], JsonResponse::HTTP_UNAUTHORIZED);
        }

        $departmentsData = [];
        $currentDepartment = null;
        $activePackages = [];
        $resolvedPermissions = [];

        if ($user instanceof Personnel) {
            $selected = $contexte->courant();
            $dps = array_values(array_filter($sdpRepo->findBy(['personnel' => $user]), fn ($dp) => $selected === null || $dp->getDepartement()?->getEtablissement() === $selected));
            foreach ($dps as $dp) {
                $dept = $dp->getDepartement();
                if (!$dept) {
                    continue;
                }

                $departmentsData[] = [
                    'id' => $dept->getId(),
                    'libelle' => $dept->getLibelle(),
                    'couleur' => $dept->getCouleur(),
                    'actif' => $dept->isActif(),
                    'defaut' => $dp->isDefaut(),
                ];

                if ($dp->isDefaut()) {
                    $currentDepartment = [
                        'id' => $dept->getId(),
                        'libelle' => $dept->getLibelle(),
                        'couleur' => $dept->getCouleur(),
                        'actif' => $dept->isActif(),
                    ];
                    $resolvedPermissions = $resolver->resolveForDepartment($dp);
                }
            }

            if (null === $currentDepartment && !empty($dps)) {
                $dp = $dps[0];
                $dept = $dp->getDepartement();
                if ($dept) {
                    $currentDepartment = [
                        'id' => $dept->getId(),
                        'libelle' => $dept->getLibelle(),
                        'couleur' => $dept->getCouleur(),
                        'actif' => $dept->isActif(),
                    ];
                    $resolvedPermissions = $resolver->resolveForDepartment($dp);
                }
            }
            if ($selected !== null) {
                foreach ($departementsRepository->findBy(['etablissement' => $selected]) as $department) {
                    if ($effectivePermissionService->isSuperAdmin($user) || $effectivePermissionService->hasAnyPermissionInDepartment($user, [...CorePermissionProvider::ROLES_ADMINISTRATION_INTRANET, 'ROLE_SCOLARITE', 'ROLE_NOTES_MANAGER', 'ROLE_EDT', 'ROLE_REFERENT_PORTFOLIO', 'ROLE_STAGE_MANAGER'], $department)) {
                        if (!in_array($department->getId(), array_column($departmentsData, 'id'), true)) $departmentsData[] = ['id' => $department->getId(), 'libelle' => $department->getLibelle(), 'couleur' => $department->getCouleur(), 'actif' => $department->isActif(), 'defaut' => false];
                    }
                }
            }
            $active = $effectivePermissionService->getActiveDepartment($user);
            if ($active !== null) $currentDepartment = ['id' => $active->getId(), 'libelle' => $active->getLibelle(), 'couleur' => $active->getCouleur(), 'actif' => $active->isActif()];
            $activePackages = $packageResolver->packages($user);
            $resolvedPermissions = $effectivePermissionService->getEffectivePermissions($user);
        } elseif ($user instanceof Etudiant) {
            $studentDept = $checker->getStudentDepartment($user);
            if ($studentDept) {
                $currentDepartment = [
                    'id' => $studentDept->getId(),
                    'libelle' => $studentDept->getLibelle(),
                    'couleur' => $studentDept->getCouleur(),
                    'actif' => $studentDept->isActif(),
                ];
                $departmentsData[] = $currentDepartment;
            }

            $activePackages = $packageResolver->packages($user);
            $resolvedPermissions = [];
        }

        return new JsonResponse([
            'user' => [
                'id' => $user->getId(),
                'username' => $user->getUsername(),
                'prenom' => $user->getPrenom(),
                'nom' => $user->getNom(),
                'email' => $user->getMailUniv() ?? $user->getMailPerso(),
                'type' => $user instanceof Personnel ? 'personnels' : 'etudiants',
                'roles' => $effectivePermissionService->getEffectivePermissions($user),
                'applications' => $activePackages,
            ],
            'currentDepartment' => $currentDepartment,
            'departments' => $departmentsData,
            'packages' => $activePackages,
            // Modules visibles du seul super administrateur alors qu'ils sont désactivés : signalés dans l'interface.
            'packagesDesactives' => $packageResolver->packagesDesactives($user),
            'permissions' => $resolvedPermissions,
            'instancePermissions' => $user instanceof Personnel ? $resolver->resolve($user->getInstancePermissions(), $user->getInstancePackages(), \App\Security\PermissionDefinition::INSTANCE) : [],
            // Rôles portés par le rattachement à l'établissement courant (fonctions transversales à l'établissement).
            'etablissementPermissions' => $user instanceof Personnel ? $effectivePermissionService->getEtablissementPermissions($user) : [],
            'scopedPermissions' => $effectivePermissionService->getScopedPermissions($user),
            // Établissements dont la personne est administratrice (ROLE_ETAB_ADMIN) : ouvre le menu Configuration.
            'etablissementsAdministres' => $user instanceof Personnel ? array_map(static fn ($e) => $e->getId(), $effectivePermissionService->etablissementsAdministres($user)) : [],
        ]);
    }

    #[Route(path: '/api/security/permissions', name: 'api_security_permissions', methods: ['GET'])]
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    public function getPermissions(PermissionRegistry $registry): JsonResponse
    {
        // Les indicateurs « réservé » informent l'interface ; OrganisationController et StructureMembres restent seuls juges.
        $grouped = [];
        foreach ($registry->getPermissions() as $definition) {
            $grouped[$definition->getPackage()][] = $definition->toArray() + [
                'reserveSuperAdmin' => in_array($definition->getRole(), UserEffectivePermissionService::ROLES_SUPER_ADMIN_SEUL, true),
                'reserveDirection' => in_array($definition->getRole(), \App\Organisation\StructureMembres::ROLES_RESERVES, true),
            ];
        }
        return new JsonResponse($grouped);
    }

    #[Route(path: '/logout', name: 'app_logout')]
    public function logout(): void
    {
        throw new \LogicException('This method can be blank - it will be intercepted by the logout key on your firewall.');
    }
}
