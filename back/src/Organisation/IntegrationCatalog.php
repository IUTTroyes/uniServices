<?php

namespace App\Organisation;

use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Catalogue des intégrations configurables par établissement (stockées dans `settings.integrations`).
 * Source unique pour la validation (Etablissement), le formulaire de configuration et le masquage des secrets.
 * Ajouter une intégration = ajouter une entrée ici, puis un accesseur dans EtablissementSettingsService.
 */
final class IntegrationCatalog
{
    /** Valeur renvoyée au navigateur à la place d'un secret défini ; renvoyée telle quelle, elle conserve le secret. */
    public const MASQUE = '__secret_defini__';

    public const TYPES = ['booleen', 'choix_multiples', 'url', 'secret'];

    /**
     * Types de champ réservés au super administrateur : une URL ou un point d'accès (où partent les appels,
     * avec une clé éventuellement héritée de la configuration commune) et une clé, un secret ou un jeton.
     */
    public const TYPES_SENSIBLES = ['url', 'secret'];

    public const DEFINITIONS = [
        'edusign' => [
            'libelle' => 'Edusign',
            'description' => 'Émargement électronique des étudiants.',
            'champs' => [
                'enabled' => ['type' => 'booleen', 'libelle' => 'Activer Edusign', 'defaut' => false],
                'scope' => ['type' => 'choix_multiples', 'libelle' => 'Périmètre', 'options' => ['FI', 'FC'], 'defaut' => []],
                'apiUrl' => ['type' => 'url', 'libelle' => 'URL de l’API', 'defaut' => null],
                'apiKey' => ['type' => 'secret', 'libelle' => 'Clé API', 'defaut' => null],
            ],
        ],
        'orebut' => [
            'libelle' => 'OréBut',
            'description' => 'Référentiels de compétences BUT.',
            'champs' => [
                'enabled' => ['type' => 'booleen', 'libelle' => 'Activer OréBut', 'defaut' => false],
                'apiUrl' => ['type' => 'url', 'libelle' => 'URL de l’API', 'defaut' => null],
                'apiKey' => ['type' => 'secret', 'libelle' => 'Clé API', 'defaut' => null],
            ],
        ],
        'cas' => [
            'libelle' => 'Authentification universitaire (CAS)',
            'description' => 'Adresse affichée sur « Mot de passe oublié » et envoyée aux comptes sans mot de passe UniServices.',
            'champs' => [
                'urlMotDePasse' => ['type' => 'url', 'libelle' => 'Adresse de gestion du mot de passe', 'defaut' => null],
            ],
        ],
        'edt' => [
            'libelle' => 'Emploi du temps',
            'description' => 'URL enregistrée ; aucun import automatique n’est encore raccordé.',
            'champs' => [
                'apiUrl' => ['type' => 'url', 'libelle' => 'URL de l’API', 'defaut' => null],
            ],
        ],
        'maquette' => [
            'libelle' => 'Maquette pédagogique',
            'description' => 'URL enregistrée ; la synchronisation OReOF existante ne l’utilise pas encore.',
            'champs' => [
                'apiUrl' => ['type' => 'url', 'libelle' => 'URL de l’API', 'defaut' => null],
            ],
        ],
    ];

    /** @return array<string, array<string, mixed>> */
    public static function valeursParDefaut(): array
    {
        return array_map(
            static fn (array $definition) => array_map(static fn (array $champ) => $champ['defaut'], $definition['champs']),
            self::DEFINITIONS,
        );
    }

    /** Valide et complète `settings.integrations` ; une clé inconnue est refusée. */
    public static function resoudre(array $integrations): array
    {
        $resolver = new OptionsResolver();
        $resolver->setDefaults(array_fill_keys(array_keys(self::DEFINITIONS), []));
        foreach (array_keys(self::DEFINITIONS) as $cle) $resolver->setAllowedTypes($cle, 'array');
        $resolues = $resolver->resolve($integrations);
        foreach (self::DEFINITIONS as $cle => $definition) {
            $resolues[$cle] = self::resolveur($definition['champs'])->resolve($resolues[$cle]);
        }
        return $resolues;
    }

    private static function resolveur(array $champs): OptionsResolver
    {
        $resolver = new OptionsResolver();
        foreach ($champs as $nom => $champ) {
            $resolver->setDefault($nom, $champ['defaut']);
            match ($champ['type']) {
                'booleen' => $resolver->setAllowedTypes($nom, 'bool'),
                // Types seulement : ce résolveur sert aussi à la lecture, une donnée historique ne doit pas la bloquer.
                'choix_multiples' => $resolver->setAllowedTypes($nom, 'array'),
                'url', 'secret' => $resolver->setAllowedTypes($nom, ['null', 'string']),
            };
        }
        return $resolver;
    }

    /** @return list<array{0: string, 1: string}> Chemins [intégration, champ] des secrets. */
    public static function cheminsSecrets(): array
    {
        $chemins = [];
        foreach (self::DEFINITIONS as $cle => $definition) {
            foreach ($definition['champs'] as $nom => $champ) {
                if ($champ['type'] === 'secret') $chemins[] = [$cle, $nom];
            }
        }
        return $chemins;
    }

    /** @return list<array{0: string, 1: string}> Chemins [intégration, champ] des URL et secrets (TYPES_SENSIBLES). */
    public static function cheminsSensibles(): array
    {
        $chemins = [];
        foreach (self::DEFINITIONS as $cle => $definition) {
            foreach ($definition['champs'] as $nom => $champ) {
                if (in_array($champ['type'], self::TYPES_SENSIBLES, true)) $chemins[] = [$cle, $nom];
            }
        }
        return $chemins;
    }

    /**
     * Chemins sensibles dont la surcharge diffère entre deux réglages stockés : valeur modifiée, ajoutée,
     * ou retirée (retour à la valeur commune).
     *
     * @return list<string> « intégration.champ »
     */
    public static function sensiblesModifies(array $avant, array $apres): array
    {
        $modifies = [];
        foreach (self::cheminsSensibles() as [$cle, $nom]) {
            $existaitAvant = is_array($avant['integrations'][$cle] ?? null) && array_key_exists($nom, $avant['integrations'][$cle]);
            $existeApres = is_array($apres['integrations'][$cle] ?? null) && array_key_exists($nom, $apres['integrations'][$cle]);
            if ($existaitAvant !== $existeApres || ($existeApres && $avant['integrations'][$cle][$nom] !== $apres['integrations'][$cle][$nom])) {
                $modifies[] = $cle.'.'.$nom;
            }
        }
        return $modifies;
    }

    /** Remplace chaque secret défini par MASQUE : aucun secret ne quitte le serveur. */
    public static function masquer(array $settings): array
    {
        foreach (self::cheminsSecrets() as [$cle, $nom]) {
            if (isset($settings['integrations'][$cle][$nom]) && $settings['integrations'][$cle][$nom] !== '') {
                $settings['integrations'][$cle][$nom] = self::MASQUE;
            }
        }
        return $settings;
    }

    /**
     * Prépare les surcharges reçues pour l'enregistrement : MASQUE conserve le secret stocké,
     * une nouvelle valeur est chiffrée, une chaîne vide ou null efface, une clé absente hérite.
     */
    public static function preparerSecrets(array $nouveaux, array $stockes, SecretCipher $cipher): array
    {
        foreach (self::cheminsSecrets() as [$cle, $nom]) {
            if (!is_array($nouveaux['integrations'][$cle] ?? null) || !array_key_exists($nom, $nouveaux['integrations'][$cle])) continue;
            $valeur = $nouveaux['integrations'][$cle][$nom];
            if ($valeur === self::MASQUE) {
                if (array_key_exists($nom, $stockes['integrations'][$cle] ?? [])) $nouveaux['integrations'][$cle][$nom] = $stockes['integrations'][$cle][$nom];
                else unset($nouveaux['integrations'][$cle][$nom]);
            } elseif (is_string($valeur) && $valeur !== '') {
                $nouveaux['integrations'][$cle][$nom] = $cipher->chiffrer($valeur);
            } elseif ($valeur === '') {
                $nouveaux['integrations'][$cle][$nom] = null;
            }
        }
        return $nouveaux;
    }
}
