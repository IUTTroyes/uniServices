<?php

namespace App\Service\Etablissement;

use App\Entity\Etablissement;

class EtablissementSettingsService
{
    public function __construct(
        private readonly ?\Doctrine\ORM\EntityManagerInterface $em = null,
        private readonly ?\App\Organisation\SecretCipher $cipher = null,
    ) {}

    /** Les secrets sont stockés chiffrés ; les valeurs historiques en clair restent lisibles. */
    private function secret(?string $valeur): ?string
    {
        return $this->cipher?->dechiffrer($valeur) ?? (\App\Organisation\SecretCipher::estChiffre($valeur) ? null : $valeur);
    }

    private const EDUSIGN_SCOPES = ['FI', 'FC'];

    /** Applications fermées par défaut à un établissement administratif (sans choix explicite de sa part). */
    public const MODULES_PEDAGOGIQUES = ['intranet', 'unifolio', 'stage', 'questionnaire'];

    public function getSettings(Etablissement $etablissement): array
    {
        $global = $this->em?->find(\App\Entity\InstanceConfiguration::class, 1)?->getSettings() ?? [];
        $resolved = new Etablissement();
        $resolved->setSettings(self::merge($global, $etablissement->getSettingsOverrides()));
        return $resolved->getSettings();
    }

    /** Les objets fusionnent ; listes et valeurs explicites (false, null, []) remplacent. */
    public static function merge(array $global, array $local): array
    {
        foreach ($local as $key => $value) {
            $global[$key] = is_array($value) && $value !== [] && !array_is_list($value)
                && isset($global[$key]) && is_array($global[$key])
                ? self::merge($global[$key], $value) : $value;
        }
        return $global;
    }

    public function bundleActif(Etablissement $etablissement, string $bundle): bool
    {
        $bundle = \App\Security\UserPackageResolver::canonique($bundle);
        if (in_array($bundle, ['auth', 'core'], true)) return true;
        if (!$this->bundleActifPourInstance($bundle)) return false;
        return $etablissement->getBundles()[$bundle] ?? $this->bundleParDefaut($etablissement, $bundle);
    }

    /** Module non désactivé pour toute l'installation (InstanceConfiguration), sans tenir compte des établissements. */
    public function bundleActifPourInstance(string $bundle): bool
    {
        $bundle = \App\Security\UserPackageResolver::canonique($bundle);
        if (in_array($bundle, ['auth', 'core'], true)) return true;
        $global = $this->em?->find(\App\Entity\InstanceConfiguration::class, 1)?->getBundles() ?? [];
        return ($global[$bundle] ?? true) !== false;
    }

    /** Activation d'une application sans choix de l'établissement (la configuration commune n'est pas prise en compte). */
    public function bundleParDefaut(Etablissement $etablissement, string $bundle): bool
    {
        return $etablissement->isPedagogique()
            || !in_array(\App\Security\UserPackageResolver::canonique($bundle), self::MODULES_PEDAGOGIQUES, true);
    }

    public function gratificationMinimale(Etablissement $etablissement): float
    {
        return (float) $this->getSettings($etablissement)['stage']['gratification_minimale'];
    }

    public function isEdusignEnabled(Etablissement $etablissement): bool
    {
        return $this->getSettings($etablissement)['integrations']['edusign']['enabled'] ?? false;
    }

    public function getEdusignScope(Etablissement $etablissement): array
    {
        $scope = $this->getSettings($etablissement)['integrations']['edusign']['scope'] ?? [];

        return array_values(array_intersect(self::EDUSIGN_SCOPES, $scope));
    }

    public function getEdusignApiKey(Etablissement $etablissement): ?string
    {
        return $this->secret($this->getSettings($etablissement)['integrations']['edusign']['apiKey'] ?? null);
    }

    public function getEdusignApiUrl(Etablissement $etablissement): ?string
    {
        return $this->getSettings($etablissement)['integrations']['edusign']['apiUrl'] ?? null;
    }

    public function isOrebutEnabled(Etablissement $etablissement): bool
    {
        return $this->getSettings($etablissement)['integrations']['orebut']['enabled'] ?? false;
    }

    public function getOrebutApiKey(Etablissement $etablissement): ?string
    {
        return $this->secret($this->getSettings($etablissement)['integrations']['orebut']['apiKey'] ?? null);
    }

    public function getOrebutApiUrl(Etablissement $etablissement): ?string
    {
        return $this->getSettings($etablissement)['integrations']['orebut']['apiUrl'] ?? null;
    }

    public function getEdtApiUrl(Etablissement $etablissement): ?string
    {
        return $this->getSettings($etablissement)['integrations']['edt']['apiUrl'] ?? null;
    }

    public function getMaquetteApiUrl(Etablissement $etablissement): ?string
    {
        return $this->getSettings($etablissement)['integrations']['maquette']['apiUrl'] ?? null;
    }
}
