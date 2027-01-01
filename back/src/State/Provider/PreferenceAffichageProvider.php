<?php

declare(strict_types=1);

namespace App\State\Provider;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Entity\PreferenceAffichage;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use App\Repository\PreferenceAffichageRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/** Les préférences de la personne connectée, ou les valeurs par défaut tant qu'elle n'a rien enregistré. */
final readonly class PreferenceAffichageProvider implements ProviderInterface
{
    public function __construct(private Security $security, private PreferenceAffichageRepository $preferences) {}

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): PreferenceAffichage
    {
        $personne = $this->security->getUser();
        if (!$personne instanceof Personnel && !$personne instanceof Etudiant) {
            throw new AccessDeniedHttpException();
        }

        return $this->preferences->deLaPersonne($personne) ?? PreferenceAffichage::pour($personne);
    }
}
