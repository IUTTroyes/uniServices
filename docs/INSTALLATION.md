# Assistant de première installation

Une instance vierge (aucun `Personnel`, aucun `Etudiant`) ne permet aucune connexion. La page de connexion bascule alors vers `/app/auth/installation`, qui crée en une seule transaction :

- l'établissement principal (`isMain`), pédagogique ou administratif, prérempli par les variables `ETABLISSEMENT_*` / `UNIVERSITE_*` (paramètre `app.establishment`) ;
- ses premiers services et départements (pas de département pour un établissement administratif) ;
- l'année universitaire active ;
- les applications disponibles dans l'installation (`InstanceConfiguration::bundles`) ;
- le compte super-administrateur (`instancePermissions: ['SUPER_ADMIN']`), rattaché à l'établissement et au premier département saisi.

## Préparer le serveur

Définir un jeton d'au moins 16 caractères hors du dépôt (`back/.env.local` ou environnement du serveur), puis ouvrir `/app/auth/installation` :

```bash
echo "INSTALL_TOKEN=$(openssl rand -hex 24)" >> back/.env.local
```

Le jeton peut être retiré une fois l'installation terminée.

## Sécurité

- Sans `INSTALL_TOKEN` valide (16 caractères au moins), l'assistant refuse toute écriture (503) et l'écran explique comment le définir.
- Un jeton faux consomme le quota du limiteur `installation` (5 essais par IP et par quart d'heure). Quota épuisé, tout est refusé, jeton juste compris.
- Dès qu'un compte existe, `GET /api/installation` renvoie `disponible: false` et les écritures répondent 404. Le contrôle est refait dans la transaction d'enregistrement.
- `^/api/installation` a son propre pare-feu sans authentification (`security.yaml`) : un cookie JWT périmé, après une réinstallation par exemple, ne bloque pas l'assistant.
- Le serveur contrôle toute la saisie (`AuthBundle\Services\Installation\Installateur`) : longueurs, doublons, lundi de rentrée, mot de passe d'au moins 12 caractères avec minuscule, majuscule, chiffre et caractère spécial, modules limités à ceux du `ModuleCatalog`.

## Code

| Rôle | Emplacement |
| --- | --- |
| Endpoints `GET /api/installation`, `POST /api/installation/jeton`, `POST /api/installation` | `packages/auth-bundle/src/Controller/InstallationController.php` |
| Contrôles et création | `packages/auth-bundle/src/Services/Installation/Installateur.php` |
| Écran et logique des étapes | `packages/auth-bundle/assets/views/installation/` |
| Appels API | `packages/auth-bundle/assets/service/installationService.js` |

L'assistant crée les entités sans passer par leurs opérations API Platform : aucun utilisateur n'existe encore pour porter les voters, et l'ensemble doit être enregistré ou refusé d'un bloc.
