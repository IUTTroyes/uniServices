# Recherche globale

Bouton « Rechercher » de la barre du haut, ou Ctrl/Cmd+K : palette [RechercheGlobale.vue](../shared/components/components/Recherche/RechercheGlobale.vue). Résultats groupés, 5 par catégorie ; « Voir tout » déplie une catégorie (50 au plus).

## Ce qui est cherché

| Catégorie | Source | Qui |
| --- | --- | --- |
| Pages et actions | Navigateur : menus des modules et, pour le personnel, routes protégées par une permission ([indexPages.js](../shared/components/components/Recherche/indexPages.js)). Mêmes refus que le garde du routeur. | Tous, selon droits et modules actifs |
| Étudiants, personnels | `GET /api/recherche?q=&type=` | Personnel de l'établissement, module Intranet actif |
| Enseignements | Code, libellé, mots-clés ; année universitaire sélectionnée (à défaut active), hors suspendus. Ouvre la fiche `/intranet/enseignements/{id}` | Tous, module Intranet actif, dans l'établissement |
| Documents | Titre, description, auteur, catégorie. Ouvre le volet du document (`/documents?document={id}`) | Selon les partages ([DocumentScope](../packages/document-bundle/src/Doctrine/DocumentScope.php)), module Documents actif |
| Liens utiles | Libellé et adresse (`http`/`https` seulement), ouverts dans un nouvel onglet | Tous |

**Département.** Les résultats sont limités au département actif : étudiants, personnels, enseignements et documents de ce département, plus les documents sans département. La règle est portée côté serveur par [PorteeRecherche](../back/src/Recherche/PorteeRecherche.php) :

| Qui | Par défaut | En élargissant (`portee=tous`) |
| --- | --- | --- |
| Super administrateur ; administration, direction ou scolarité exercées sur l'établissement | département actif | tout l'établissement |
| Autre personnel, étudiant | département actif, pris parmi les siens | ses départements de rattachement |
| Sans département de rattachement | aucun résultat de département | idem |

Un `X-Departement` étranger à ses rattachements est ignoré. Au-delà d'un seul département, chaque résultat porte la pastille de couleur des siens. Cette règle est propre à la recherche : les collections API gardent leur propre périmètre (la liste des étudiants, notamment, y reste ouverte au personnel pour tout l'établissement).

Côté navigateur seulement :

- **Récemment ouverts** : les 6 derniers résultats choisis, à l'ouverture de la palette, mémorisés dans le navigateur par compte (`localStorage`), effaçables. Ils ne donnent aucun droit ; le titre d'une fiche devenue inaccessible peut y rester jusqu'à effacement.
- **Synonymes** des pages : liste `SYNONYMES` dans [indexPages.js](../shared/components/components/Recherche/indexPages.js).

Les étudiants ne cherchent aucune personne (décision du 1er janvier 2027). Le périmètre des personnes est celui des collections API (mêmes extensions Doctrine), toutes années confondues, restreint par département comme ci-dessous. Choisir une personne ouvre sa fiche dans le trombinoscope (`?fiche=etudiant-12`), qui applique ses propres droits aux champs.

## Ajouter une catégorie

Dans le cœur ou un package, écrire un service qui implémente [RechercheFournisseurInterface](../back/src/Recherche/RechercheFournisseurInterface.php) ; il est enregistré seul. `#[AsTaggedItem(priority: …)]` fixe l'ordre.

- `module()` : module des résultats (`core` pour le cœur). La recherche ne l'interroge que si ce module est actif pour la personne et l'établissement.
- `accessible()` : profil et droits.
- `rechercher()` : périmètre appliqué dans la requête, **avant** la limite et le comptage ; réutiliser les extensions ou voters de la ressource, et son année universitaire si elle en a une (le contrôleur est déclaré indépendant de l'année).
- Ne jamais interroger un champ réservé (INE, coordonnées personnelles) : la présence d'un résultat le révélerait.
- `lien` : chemin du routeur Vue vers un écran que la personne peut ouvrir.
- Ajouter les tests d'accès croisés à [RechercheApiTest](../tests/Security/RechercheApiTest.php).

Lots prévus : stages, tickets, messages, puis page de résultats avec filtres.
