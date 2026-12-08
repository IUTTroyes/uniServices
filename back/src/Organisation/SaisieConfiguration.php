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
