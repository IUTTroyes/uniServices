# Fichiers déposés par les utilisateurs

Pièces jointes de la messagerie et fichiers des documents passent par `App\Service\Fichier\StockageFichiers`.

- **Formats** : PDF, images (PNG, JPEG, GIF, WebP), documents bureautiques sans macros (docx, xlsx, pptx, odt, ods, odp), texte et CSV. Ni programme, ni page web, ni script, ni archive. Extension et contenu sont vérifiés.
- **Taille** : 10 Mo par fichier, 5 pièces jointes par message. Au-delà, ou pour un autre format : outil de transfert (FileSender).
- **Stockage** : hors du dossier web, dans `var/fichiers` (variable `FICHIERS_DIR`). **Ce dossier doit être conservé entre deux déploiements et sauvegardé.**
- **Accès** : toujours par un contrôleur qui vérifie les droits, en téléchargement.

## À faire au déploiement

- Fermer l'accès direct à `public/uploads/messages/` (anciennes pièces jointes, toujours lues par le contrôleur) : déjà fait dans `docker/nginx/default.conf` et `apache.conf`, à reporter dans la configuration réelle du serveur.
- Reprise Intranet V3 des documents : copier les fichiers dans `var/fichiers/documents/v3` (`--files-target`).
