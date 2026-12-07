# Système de configuration des intégrations établissement

## Objectif

Le système permet de piloter, par établissement, l’activation et la configuration des intégrations externes (ex: Edusign, OréBut) sans codage en dur.

## Modèle de données

La configuration globale est stockée dans `InstanceConfiguration.settings` et les surcharges partielles dans `Etablissement.settings` (colonnes JSON). `EtablissementSettingsService` fusionne récursivement les objets ; une clé absente hérite, tandis que les listes, `false`, `null` et les chaînes vides explicitement renseignés remplacent la valeur globale. Les valeurs par défaut complètent le résultat.

Structure attendue :

```json
{
  "integrations": {
    "edusign": {
      "enabled": false,
      "scope": [],
      "apiKey": null,
      "apiUrl": null
    },
    "orebut": {
      "enabled": false,
      "apiKey": null,
      "apiUrl": null
    },
    "edt": { "apiUrl": null },
    "maquette": { "apiUrl": null }
  }
}
```

## Catalogue des intégrations (Back)

- Source unique : `back/src/Organisation/IntegrationCatalog.php` (`DEFINITIONS`). Chaque intégration déclare ses champs et leur type : `booleen`, `choix_multiples`, `url`, `secret`.
- `Etablissement::getSettings()` valide et complète `integrations` avec ce catalogue (types seulement, pour ne pas bloquer la lecture d'une donnée historique). Une clé inconnue est refusée.
- Le formulaire de la fiche établissement est généré à partir du catalogue renvoyé par `GET /api/organisation/administration`.

## Secrets (clés API)

- Chiffrés avec sodium par `back/src/Organisation/SecretCipher.php`, au format `enc:v1:<base64>`. Clé : variable `APP_SETTINGS_KEY` (32 octets en base64), à définir hors de `.env`.
- Jamais renvoyés au navigateur : `IntegrationCatalog::masquer()` remplace une valeur définie par `__secret_defini__` (API organisation et sérialisation `settings` de la ressource Etablissement).
- À l'enregistrement (`IntegrationCatalog::preparerSecrets()`) : le masque conserve la valeur stockée, une nouvelle valeur est chiffrée, une chaîne vide ou `null` efface, une clé absente hérite.
- Les valeurs historiques en clair restent lisibles par `EtablissementSettingsService`. `php bin/console app:configuration:chiffrer-secrets [--dry-run]` les chiffre.
- Sans `APP_SETTINGS_KEY`, l'enregistrement d'une nouvelle clé est refusé (400) et l'écran l'indique.

## Service d’accès métier

- Fichier : `back/src/Service/Etablissement/EtablissementSettingsService.php` ; il fusionne configuration commune et surcharges et déchiffre les secrets.
- Méthodes : `isEdusignEnabled()`, `getEdusignScope()`, `getEdusignApiKey()`, `getEdusignApiUrl()`, `isOrebutEnabled()`, `getOrebutApiKey()`, `getOrebutApiUrl()`, `getEdtApiUrl()`, `getMaquetteApiUrl()`, `bundleActif()`.

## Interface et API

- Fiche établissement `/auth/configuration/etablissements/{id}` (onglet Intégrations) et configuration commune `/auth/configuration/etablissements/commune`, réservées au super administrateur. Badge « valeur commune » ou « propre à l’établissement », retour à la valeur commune, clé en écriture seule.
- Écriture : `PATCH /api/etablissements/{id}` (merge-patch, super administrateur) ou `PUT /api/organisation/instance` avec `{ "settings": … }` (enregistrement partiel : les autres clés sont facultatives). Côté `Etablissement`, la clé `settings` écrite alimente `settingsSaisis` ; `EtablissementProcessor` en prépare les secrets et la valide (`App\Organisation\SaisieConfiguration`) avant de l'enregistrer dans `settings`.
- L'onglet Paramètres avancés expose les surcharges en JSON pour `stage` et `emails`.
- Les URL EDT et maquette sont enregistrées mais ne déclenchent aucun import.

## Recommandations d’usage

- Ne pas accéder directement au JSON `settings` depuis les fonctionnalités métier : passer par `EtablissementSettingsService`.
- Pour une nouvelle intégration :
  1. ajouter la structure dans les defaults + normalisation,
  2. exposer des getters dédiés dans le service,
  3. la déclarer dans `IntegrationCatalog::DEFINITIONS` (le formulaire suit),
  4. documenter la nouvelle clé dans ce document.
