<?php

namespace App\Organisation;

use App\Entity\Etablissement;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\OptionsResolver\Exception\ExceptionInterface as OptionsException;

/**
 * Contrôle d'une configuration saisie (réglages et activation des modules), pour un établissement
 * (EtablissementProcessor) comme pour la configuration commune (OrganisationController::instance).
 */
final readonly class SaisieConfiguration
{
    public function __construct(
        private ModuleCatalog $modules,
        private SecretCipher $cipher,
    ) {}

    /**
     * Réglages prêts à être stockés : le masque conserve le secret stocké, une nouvelle valeur est chiffrée.
     * Les options inconnues ou mal typées sont refusées (400).
     */
    public function settings(mixed $saisis, array $stockes): array
    {
        if (!is_array($saisis)) throw new BadRequestHttpException('Configuration invalide.');
        try {
            $settings = IntegrationCatalog::preparerSecrets($saisis, $stockes, $this->cipher);
            (new Etablissement())->setSettings($settings);
        } catch (\TypeError $e) {
            throw new BadRequestHttpException('Configuration invalide.', $e);
        } catch (OptionsException $e) {
            throw new BadRequestHttpException('Configuration invalide : '.$e->getMessage(), $e);
        }
        return $settings;
    }

    /**
     * Restrictions de l'administrateur d'établissement (ROLE_ETAB_ADMIN) : URL et clés d'intégration inchangées
     * (IntegrationCatalog::TYPES_SENSIBLES), et aucune activation d'un module désactivé pour toute l'installation.
     *
     * @param array<string, mixed> $avant  surcharges stockées
     * @param array<string, mixed> $apres  surcharges préparées par settings()
     * @param array<string, bool>  $bundlesAvant
     * @param array<string, bool>  $bundlesApres
     * @param array<string, mixed> $bundlesInstance activation des modules dans InstanceConfiguration
     */
    public function controlerAdminEtablissement(array $avant, array $apres, array $bundlesAvant, array $bundlesApres, array $bundlesInstance): void
    {
        $sensibles = IntegrationCatalog::sensiblesModifies($avant, $apres);
        if ($sensibles !== []) {
            throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException('URL et clés d’intégration réservées au super administrateur : '.implode(', ', $sensibles).'.');
        }
        foreach ($bundlesApres as $module => $actif) {
            if ($actif === true && ($bundlesAvant[$module] ?? null) !== true && ($bundlesInstance[$module] ?? true) === false) {
                throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException('Le module « '.$module.' » est désactivé pour toute l’installation.');
            }
        }
    }

    /** @return array<string, bool> */
    public function bundles(mixed $bundles): array
    {
        if (!is_array($bundles)) throw new BadRequestHttpException('Configuration invalide.');
        foreach ($bundles as $name => $enabled) {
            if (!is_string($name) || !in_array($name, $this->modules->cles(), true) || !is_bool($enabled)) {
                throw new BadRequestHttpException('Activation de module invalide.');
            }
        }
        return $bundles;
    }
}
