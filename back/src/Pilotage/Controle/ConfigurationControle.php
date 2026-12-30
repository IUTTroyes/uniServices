<?php

namespace App\Pilotage\Controle;

use App\Organisation\SecretCipher;
use App\Pilotage\ResultatControle;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Réglages de sécurité de l'installation ; aucune valeur n'est affichée. */
#[AsTaggedItem(priority: 10)]
final class ConfigurationControle implements ControleServiceInterface
{
    public function __construct(
        private readonly SecretCipher $secrets,
        #[Autowire('%env(resolve:JWT_SECRET_KEY)%')] private readonly string $clePrivee,
        #[Autowire('%env(resolve:JWT_PUBLIC_KEY)%')] private readonly string $clePublique,
        #[Autowire('%env(default::JWT_COOKIE_SECURE)%')] private readonly ?string $cookieSecurise,
        #[Autowire('%kernel.environment%')] private readonly string $environnement,
        #[Autowire('%kernel.debug%')] private readonly bool $debug,
    ) {
    }

    public function getCle(): string
    {
        return 'configuration';
    }

    public function getLibelle(): string
    {
        return 'Configuration de sécurité';
    }

    public function controler(): ResultatControle
    {
        $erreurs = [];
        $avertissements = [];
        if (!is_readable($this->clePrivee) || !is_readable($this->clePublique)) {
            $erreurs[] = 'les clés de connexion (JWT) sont illisibles';
        }
        if (!$this->secrets->disponible()) {
            $avertissements[] = 'la clé de chiffrement des secrets (APP_SETTINGS_KEY) est absente ou invalide';
        }
        if ($this->environnement === 'prod') {
            if ($this->debug) {
                $erreurs[] = 'le mode debug est actif en production';
            }
            if (!filter_var($this->cookieSecurise, \FILTER_VALIDATE_BOOL)) {
                $erreurs[] = 'le cookie de connexion n’est pas réservé à HTTPS (JWT_COOKIE_SECURE)';
            }
        }

        $points = [...$erreurs, ...$avertissements];
        if ($points === []) {
            return ResultatControle::ok($this->environnement === 'prod' ? 'Aucune anomalie détectée.' : 'Aucune anomalie détectée (environnement hors production).');
        }
        $message = 'À corriger : '.implode(' ; ', $points).'.';

        return $erreurs !== [] ? ResultatControle::erreur($message) : ResultatControle::avertissement($message);
    }
}
