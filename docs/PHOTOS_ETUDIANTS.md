# Photos des étudiants

Règle RGPD de l'université : la photo d'un étudiant n'est visible que du personnel de l'établissement où il est inscrit et de l'étudiant lui-même.

L'application les sert par `GET /api/photos/etudiants/{nom}` (`PhotoEtudiantController`), avec le cookie de session. Les photos du personnel restent des fichiers statiques.

## À la mise en production

1. Déplacer les fichiers vers `<app.fichiers_dir>/photos_etudiants/` (par défaut `back/var/fichiers/photos_etudiants/`, ou sous `FICHIERS_DIR`). Ce dossier est à sauvegarder et ne doit pas être effacé par un déploiement.
2. Supprimer dans le serveur web toute publication de l'ancien dossier (`/common-images/photos_etudiants/`), ou la refuser. Par exemple avec nginx :

   ```nginx
   location ^~ /common-images/photos_etudiants/ { return 404; }
   ```

3. Vérifier qu'une adresse de photo ouverte sans session ne renvoie pas l'image, par l'ancien chemin comme par l'API.

Les anciens emplacements (`shared/images/photos_etudiants`, `back/public/uploads/etudiants`, `back/public/common-images/photos_etudiants`) restent lus par l'application pendant la transition. **Tant que l'étape 2 n'est pas faite, les fichiers qui y sont publiés restent accessibles à qui connaît leur adresse.**
