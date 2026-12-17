<?php

namespace App\Tests\Security;

use App\Entity\Users\Personnel;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

/** Conteneur minimal pour appeler getUser() et denyAccessUnlessGranted() d'un contrôleur hors noyau Symfony. */
trait ConteneurSecuriteTrait
{
    /** @param list<VoterInterface> $voters Accord si un voter accorde ; SUPER_ADMIN accordé seulement si $superAdmin. */
    private function conteneurSecurite(?Personnel $user, array $voters = [], bool $superAdmin = false): Container
    {
        $storage = new TokenStorage();
        $token = null;
        if ($user !== null) {
            $token = new UsernamePasswordToken($user, 'main', $user->getRoles());
            $storage->setToken($token);
        }
        $checker = new class($token, $voters, $superAdmin) implements AuthorizationCheckerInterface {
            public function __construct(private $token, private array $voters, private bool $superAdmin) {}
            public function isGranted(mixed $attribute, mixed $subject = null, ?\Symfony\Component\Security\Core\Authorization\AccessDecision $accessDecision = null): bool
            {
                if ($attribute === 'SUPER_ADMIN') return $this->superAdmin;
                if ($this->token === null) return false;
                foreach ($this->voters as $voter) {
                    if ($voter->vote($this->token, $subject, [$attribute]) === VoterInterface::ACCESS_GRANTED) return true;
                }
                return false;
            }
        };
        $container = new Container();
        $container->set('security.token_storage', $storage);
        $container->set('security.authorization_checker', $checker);
        return $container;
    }
}
