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

## Validation et normalisation (Back)

- Fichier principal : `back/src/Entity/Etablissement.php`
- Le champ `settings` est exposé dans les groupes API : `etablissement:read`, `etablissement:write`.
- `getSettings()` et `setSettings()` passent par une normalisation via `OptionsResolver` :
  - valeurs par défaut garanties (`enabled=false`, `scope=[]`, `apiKey=null`, `apiUrl=null`),
  - types contrôlés (`bool`, `array`, `string|null`).
- Les surcharges sont conservées sans matérialiser les valeurs héritées ; les valeurs par défaut sont appliquées à la lecture des paramètres effectifs.

## Service d’accès métier

- Fichier : `back/src/Service/Etablissement/EtablissementSettingsService.php`
- Rôle : centraliser l’accès au paramétrage, éviter la lecture directe du JSON dans les règles métier.
- Méthodes disponibles :
  - `isEdusignEnabled()`
  - `getEdusignScope()`
  - `getEdusignApiKey()`
  - `getEdusignApiUrl()`
  - `isOrebutEnabled()`
  - `getOrebutApiKey()`
  - `getOrebutApiUrl()`
  - `getEdtApiUrl()`
  - `getMaquetteApiUrl()`

## Interface de configuration (Front)

La page super-administrateur `/auth/configuration/organisation` permet de modifier les paramètres globaux ou les surcharges d'un établissement. Les URL `integrations.edt.apiUrl` et `integrations.maquette.apiUrl` disposent de champs dédiés ; le bouton « Hériter » retire la surcharge. Elles sont enregistrées mais ne déclenchent aucun import et ne modifient pas la synchronisation OReOF existante. Les fenêtres d'information décrivent les modèles existants, pas un contrat générique d'import. Les autres paramètres restent modifiables sous forme d'objet JSON : retirer une clé rétablit l'héritage ; `{}` retire toutes les surcharges. Les sections admises sont `integrations`, `stage` (`gratification_minimale`) et `emails` (`couleur`, `expediteur_nom`, `reply_to`, `signature`, `mentions_legales`, `contact_rgpd`). Les clés et types sont validés par le serveur. Les clés API affichées dans cet écran sont sensibles : réserver son accès aux super-administrateurs. Les structures et les habilitations se gèrent sur `/auth/configuration/organisation-personnels`.

### Intégrations

- Vue dédiée : `packages/auth-bundle/assets/views/configuration/IntegrationsView.vue`
- Route : `/auth/configuration/integrations`
- Menu : section établissement dans `ConfigurationView.vue`.
- Champs gérés :
  - Edusign : activation, périmètre `FI/FC`, URL API, clé API.
  - OréBut : activation, URL API, clé API.
- La vue normalise toujours les données avant sauvegarde pour garantir une structure cohérente.

## API et persistance

- Ressource API : `Etablissement` (Api Platform)
- Mise à jour : `PATCH /api/etablissements/{id}` (`application/merge-patch+json`)
- Exécution de la persistance : `back/src/State/Processor/EtablissementProcessor.php`

## Recommandations d’usage

- Ne pas accéder directement au JSON `settings` depuis les fonctionnalités métier : passer par `EtablissementSettingsService`.
- Pour une nouvelle intégration :
  1. ajouter la structure dans les defaults + normalisation,
  2. exposer des getters dédiés dans le service,
  3. ajouter/adapter la partie UI de la vue Intégrations,
  4. documenter la nouvelle clé dans ce document.
