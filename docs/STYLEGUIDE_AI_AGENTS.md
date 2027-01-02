# Guide du Styleguide & Système de Design pour Agents IA (UniServices)

Ce document est la référence absolue pour concevoir, refactorer et maintenir des interfaces utilisateur cohérentes, élégantes et accessibles au sein de l'application **UniServices** (Vue 3, PrimeVue 4, TailwindCSS).

Tous les agents IA intervenant sur le frontend doivent suivre scrupuleusement ces règles et privilégier **systématiquement** les composants partagés disponibles dans `@components`.

---

## 1. Principes Fondamentaux & Bonnes Pratiques

1. **Priorité aux composants partagés** : Avant de créer du balisage personnalisé, vérifiez toujours si un composant de `@components` (`shared/components/`) répond au besoin (`HeaderComponent`, `Card`, `Kpi`, `EmptyState`, `ActionButtonVertical`, etc.).
2. **Double compatibilité des icônes** : Les composants du design system acceptent de manière transparente :
   - Les composants **Heroicons** (`@heroicons/vue/24/outline` ou `@heroicons/vue/24/solid`).
   - Les chaînes de classe **PrimeIcons** (`pi pi-check`, `pi pi-user`, etc.).
3. **Thématisation unifiée (`color`)** : N'utilisez pas de classes Tailwind arbitraires de couleur (`text-red`, `bg-green-200`). Utilisez les clés de thème standardisées :
   `'blue' | 'green' | 'emerald' | 'yellow' | 'amber' | 'purple' | 'violet' | 'indigo' | 'red' | 'pink' | 'teal' | 'orange' | 'gray'`.
4. **Statuts et badges** : Utilisez toujours le composant PrimeVue `<Tag>` avec les sévérités standards (`'success' | 'warn' | 'info' | 'danger' | 'secondary' | 'primary'`).
5. **États vides (Empty States)** : Remplacez les messages bruts "Aucun résultat" par `<EmptyState>`. Utilisez la prop `compact` à l'intérieur des tableaux et des petites cartes.
6. **Actions verticales de header** : Les actions principales d'une page doivent être regroupées dans le slot `#actions` du `HeaderComponent` via `<ActionButtonVertical>`.

### 1.1. Choix des icônes

Jamais d'emoji comme icône d'interface : leur dessin change d'un système à l'autre et ils ignorent la couleur et le thème.

| Emplacement | Bibliothèque |
| --- | --- |
| Boutons et menus PrimeVue, lignes de tableau, tuiles, métadonnées | PrimeIcons (`pi pi-...`) |
| `HeaderComponent`, `ActionButtonVertical` | Heroicons outline |

Une action garde la même icône partout :

| Action | PrimeIcons | Heroicons |
| --- | --- | --- |
| Télécharger, exporter | `pi pi-download` | `ArrowDownTrayIcon` |
| Ajouter | `pi pi-plus` | `PlusIcon` |
| Modifier | `pi pi-pencil` | `PencilIcon` |
| Supprimer | `ButtonDelete` | `ButtonDelete` |
| Rechercher | `pi pi-search` | `MagnifyingGlassIcon` |
| Favori | `pi pi-star` / `pi pi-star-fill` | `StarIcon` |

Un bouton sans texte porte un `aria-label` ; une icône décorative porte `aria-hidden="true"`.

```vue
<Button icon="pi pi-download" text rounded severity="secondary" aria-label="Télécharger" />
```

---

## 2. Bibliothèque des Composants Partagés (`@components`)

### 2.1. `HeaderComponent` — En-tête standardisé de page

Gère le titre de niveau 1, la description explicative, l'icône thématique, le bouton retour et la barre d'actions de page.

```vue
<script setup lang="ts">
import { ChartBarIcon, ArrowDownTrayIcon, PlusIcon } from '@heroicons/vue/24/outline';
import { HeaderComponent, ActionButtonVertical } from '@components';
</script>

<template>
  <HeaderComponent
    titre="Titre de la Page"
    description="Description claire de la section et des fonctionnalités disponibles."
    :icon="ChartBarIcon"
    color="blue"
    :show-back="true"
    :back-url="{ name: 'dashboard' }"
  >
    <template #actions>
      <div class="flex items-center gap-2">
        <ActionButtonVertical
          :icon="PlusIcon"
          label="Nouveau"
          severity="primary"
          @click="onCreate"
        />
        <ActionButtonVertical
          :icon="ArrowDownTrayIcon"
          label="Exporter"
          severity="secondary"
          @click="onExport"
        />
      </div>
    </template>
  </HeaderComponent>
</template>
```

#### Propriétés
| Propriété | Type | Défaut | Description |
|---|---|---|---|
| `titre` | `String` | *(Requis)* | Titre principal de la page. |
| `description` | `String` | *(Requis)* | Description ou consigne affichée sous le titre. |
| `icon` | `String \| Object` | `null` | Classe PrimeIcons (`'pi pi-table'`) ou composant Heroicons. |
| `color` | `String` | `''` | Thème de couleur de l'icône (`'blue'`, `'indigo'`, `'emerald'`, etc.). |
| `showBack` | `Boolean` | `true` | Affiche ou masque le bouton "Retour". |
| `backUrl` | `String \| Object` | `null` | Route ou URL pour le retour. Si absent, utilise l'historique (`router.go(-1)`). |

#### Slots
- `#actions` : Boutons d'actions principaux situés à l'extrémité droite de l'en-tête (à côté du bouton Retour).

---

### 2.2. `Kpi` — Cartes de métriques & indicateurs clés

Affiche un indicateur statistique avec icône, couleur thématique, valeur grand format et description optionnelle.

```vue
<script setup lang="ts">
import { UserGroupIcon, CheckCircleIcon, ClockIcon } from '@heroicons/vue/24/outline';
import { Kpi } from '@components';
</script>

<template>
  <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-8">
    <Kpi
      label="Total Participants"
      :value="142"
      :icon="UserGroupIcon"
      color="blue"
      :to="{ name: 'analytics_view' }"
    />
    <Kpi
      label="Taux de complétion"
      value="85.4%"
      :icon="CheckCircleIcon"
      color="emerald"
      description="+4.2% par rapport au mois dernier"
    />
    <Kpi
      label="Temps moyen"
      value="6 min"
      :icon="ClockIcon"
      color="amber"
    />
    <Kpi
      label="En attente"
      :value="18"
      icon="pi pi-hourglass"
      color="purple"
      :loading="isLoading"
    />
  </div>
</template>
```

#### Propriétés
| Propriété | Type | Défaut | Description |
|---|---|---|---|
| `label` | `String` | *(Requis)* | Libellé supérieur de la statistique. |
| `value` | `String \| Number` | *(Requis)* | Valeur mise en valeur. |
| `icon` | `String \| Object` | `null` | Heroicon ou classe PrimeIcons. |
| `color` | `String` | `'blue'` | Thème de couleur (`'blue'`, `'emerald'`, `'purple'`, `'amber'`, etc.). |
| `description` | `String` | `''` | Texte informatif ou indicateur de tendance sous la valeur. |
| `loading` | `Boolean` | `false` | Affiche un `SimpleSkeleton` au lieu de la valeur si `true`. |
| `to` | `String \| Object` | `undefined` | Transforme le KPI en lien Vue Router interactif avec micro-animations au survol. |

---

### 2.3. `Card` — Boîte conteneur universelle

Conteneur de référence pour les sections, les tableaux et les formulaires.

```vue
<script setup lang="ts">
import { Card } from '@components';
</script>

<template>
  <Card
    title="Liste des réponses"
    subtitle="124 réponses enregistrées"
    icon="pi pi-table"
    color="blue"
    badge="Actif"
    badge-severity="success"
    body-class="p-4 sm:p-6"
  >
    <template #header-actions>
      <div class="flex items-center gap-2">
        <IconField>
          <InputIcon><i class="pi pi-search" /></InputIcon>
          <InputText v-model="searchQuery" placeholder="Rechercher..." class="text-xs" />
        </IconField>
      </div>
    </template>

    <!-- Contenu principal -->
    <DataTable :value="items">...</DataTable>
  </Card>
</template>
```

#### Propriétés
| Propriété | Type | Défaut | Description |
|---|---|---|---|
| `title` | `String` | `''` | Titre de l'en-tête de carte. |
| `subtitle` | `String` | `''` | Sous-titre explicatif sous le titre. |
| `icon` | `String \| Object` | `null` | Icône d'en-tête (PrimeIcons ou Heroicons). |
| `color` | `String` | `''` | Thème de couleur de l'icône. |
| `badge` | `String` | `''` | Texte d'un badge à droite. |
| `badgeSeverity` | `String` | `'secondary'` | Sévérité du badge (`'success'`, `'warn'`, etc.). |
| `bodyClass` | `String` | `''` | Classes CSS appliquées à la zone intérieure (`card-body`). |

#### Slots
- `#header-actions` : Contrôles (recherche, filtres rapides, boutons) situés à droite de l'en-tête, sans remplacer le titre ni l'icône.
- `#header` : Remplacement complet de l'en-tête si une personnalisation totale est requise.
- `#default` : Contenu principal de la carte.

---

### 2.4. `EmptyState` — Placeholder d'absence de données

Ne créez plus d'état vide maison avec du texte centré basique. Utilisez `<EmptyState>`.

```vue
<script setup lang="ts">
import { EmptyState } from '@components';
</script>

<!-- Au niveau de la page -->
<EmptyState
  v-if="items.length === 0"
  title="Aucun participant invité"
  description="Commencez par ajouter des participants pour lancer la collecte des réponses."
  icon="pi pi-users"
  color="blue"
  action-label="Inviter des participants"
  action-icon="pi pi-user-plus"
  @action="openInviteModal"
/>

<!-- Dans le slot #empty d'un DataTable -->
<DataTable :value="items">
  <template #empty>
    <EmptyState
      title="Aucun résultat trouvé"
      description="Aucune ligne ne correspond aux filtres actuels."
      icon="pi pi-search"
      color="gray"
      compact
    />
  </template>
</DataTable>
```

#### Propriétés
| Propriété | Type | Défaut | Description |
|---|---|---|---|
| `title` | `String` | `'Aucune donnée disponible'` | Titre mis en avant. |
| `description` | `String` | `''` | Texte d'explication ou conseil d'action. |
| `icon` | `String \| Object` | `'pi pi-inbox'` | Icône centrale (Heroicons ou PrimeIcons). |
| `color` | `String` | `'gray'` | `'gray' \| 'blue' \| 'emerald' \| 'amber' \| 'violet' \| 'rose' \| 'indigo'`. |
| `compact` | `Boolean` | `false` | Version réduite idéale pour tableaux (`#empty`) et petites cartes. |
| `actionLabel` | `String` | `''` | Texte du bouton d'action principal. |
| `actionIcon` | `String \| Object` | `''` | Icône du bouton d'action. |

#### Événements
- `@action` : Émis lors du clic sur le bouton d'action.

---

### 2.5. Indicateurs de chargement — `ListSkeleton`, `SimpleSkeleton` & `GlobalLoader`

Pour garantir la stabilité visuelle (éviter le *Cumulative Layout Shift*) et une sensation de réactivité optimale, respectez la règle de répartition suivante :

| Composant | Rôle & Cas d'usage | Exemples |
|---|---|---|
| **`ListSkeleton`** | Chargement de **données structurées** de liste ou tableau. | Liste d'étudiants, trombinoscope, vue agenda/planning, liste de tâches. |
| **`SimpleSkeleton`** | Chargement d'un **élément textuel ou sélecteur unique**. | Sélecteur de semestre/année, titre d'en-tête, valeur de KPI (`:loading="true"`). |
| **`GlobalLoader`** | **Opération bloquante** ou traitement global. | Synchronisation Apogée, génération lourde de PDF/Excel, initialisation pleine page. |

> ⚠️ **Interdiction stricte** : Ne jamais concevoir de spinner CSS ad-hoc (`animate-spin`) ou d'indicateur inline non standardisé. Toujours importer depuis `@components`.

#### Exemple d'utilisation

```vue
<script setup lang="ts">
import { ListSkeleton, SimpleSkeleton, GlobalLoader } from '@components';
</script>

<template>
  <!-- Données en cours de chargement : utiliser ListSkeleton -->
  <ListSkeleton v-if="isLoading" class="w-full" />

  <!-- Sélecteur en attente : utiliser SimpleSkeleton -->
  <SimpleSkeleton v-if="isLoadingSemestres" width="180px" />

  <!-- Traitement lourd bloquant : utiliser GlobalLoader -->
  <GlobalLoader v-if="isSynchronizingApogee" />
</template>
```

---

### 2.6. `ActionButtonVertical` — Boutons d'action modernes

Idéal dans les barres d'actions et les en-têtes de page.

```vue
<ActionButtonVertical
  :to="{ name: 'analytics_view', params: { id: surveyId } }"
  :icon="ChartBarIcon"
  label="Statistiques"
  severity="help"
/>
<ActionButtonVertical
  :icon="UserPlusIcon"
  label="Inviter"
  severity="primary"
  @click="showInvite = true"
/>
<ActionButtonVertical
  icon="pi pi-download"
  label="Exporter"
  severity="secondary"
  :disabled="items.length === 0"
  @click="exportCsv"
/>
```

#### Sévérités disponibles
- `'primary'` (couleur du module actif)
- `'secondary'` (Gris neutre)
- `'success'` (Émeraude)
- `'info'` (Bleu)
- `'warning'` (Ambre)
- `'help'` (Violet/Mauve)
- `'danger'` (Rouge)

---

### 2.6. Boutons d'Action & Confirmation (`Buttons/`)

Utilisez les boutons avec dialogue de confirmation intégré pour éviter les suppressions accidentelles :

```vue
<script setup lang="ts">
import { ButtonDelete, ButtonSave, ButtonEdit, ButtonInfo, ButtonDuplicate } from '@components';
</script>

<template>
  <!-- Suppression avec dialogue de confirmation PrimeVue automatique -->
  <ButtonDelete
    tooltip="Supprimer cet élément"
    label="Supprimer"
    @confirm-delete="onDelete(item)"
  />

  <!-- Modification -->
  <ButtonEdit tooltip="Modifier l'élément" @click="onEdit(item)" />

  <!-- Sauvegarde avec confirmation optionnelle -->
  <ButtonSave tooltip="Enregistrer les modifications" @confirm-save="onSave" />

  <!-- Duplication -->
  <ButtonDuplicate tooltip="Dupliquer" @confirm-duplicate="onDuplicate" />

  <!-- Information -->
  <ButtonInfo tooltip="Détails" @click="onInfo" />
</template>
```

---

### 2.7. `ApplicationBadge` — Badge d'application avec les couleurs du bundle

Affiche un badge thématique standardisé représentant une application du portail UniServices, en appliquant rigoureusement les couleurs et icônes officielles configurées dans `bundle.meta.json`.

```vue
<script setup lang="ts">
import { ApplicationBadge } from '@components';
</script>

<template>
  <div class="flex flex-wrap items-center gap-2">
    <!-- Puce par défaut -->
    <ApplicationBadge app="intranet" />

    <!-- Avec icône PrimeIcon de l'application -->
    <ApplicationBadge app="stage" show-icon />

    <!-- Avec indicateur point (dot) -->
    <ApplicationBadge app="questionnaire" show-dot />

    <!-- Format pilule (rounded-full) -->
    <ApplicationBadge app="helpdesk" rounded show-icon />

    <!-- Tailles disponibles : xs, sm (défaut), md -->
    <ApplicationBadge app="documents" size="xs" />
    <ApplicationBadge app="unifolio" size="sm" show-icon />
    <ApplicationBadge app="finance" size="md" show-dot />
  </div>
</template>
```

#### Propriétés
| Propriété | Type | Défaut | Description |
|---|---|---|---|
| `app` | `String \| Object` | *(Requis)* | Clé de l'application (`'intranet'`, `'stage'`, `'questionnaire'`, `'documents'`, `'helpdesk'`, `'unifolio'`, `'finance'`, `'auth'`) ou objet contenant un identifiant. |
| `size` | `String` | `'sm'` | Taille d'affichage : `'xs'` (compact/tableaux), `'sm'` (standard), `'md'` (confort). |
| `showIcon` | `Boolean` | `false` | Affiche l'icône PrimeIcon associée à l'application. |
| `showDot` | `Boolean` | `false` | Affiche une pastille ronde colorée (dot) à gauche du libellé. |
| `rounded` | `Boolean` | `false` | Style de bordure : `false` pour puce (`rounded-md`), `true` pour pilule (`rounded-full`). |

Les métadonnées des outils externes sont dans `shared/global-data/external-tools/`. Les scripts de gestion des bundles régénèrent le catalogue commun. Les classes du badge, du fond d’icône et de la pastille sont déduites de `primaryColor`. La feuille Tailwind du shell inclut explicitement ces classes pour chaque couleur proposée par le wizard.

---

### 2.8. `DepartementSelect` — Sélecteur de département avec pastille de couleur

Sélecteur PrimeVue normalisé affichant la pastille de couleur de chaque département (`couleur`, normalisée avec ou sans `#`, repli `#3b82f6`). Il évite de dupliquer `getAllDepartementsService()` et les slots `#value` / `#option` personnalisés dans chaque vue.

```vue
<script setup lang="ts">
import { ref } from 'vue';
import { DepartementSelect } from '@components';

const departementId = ref<number | string | null>(null);
</script>

<template>
  <!-- Chargement automatique des départements -->
  <DepartementSelect v-model="departementId" filter show-clear class="w-full" />

  <!-- Portée établissement (null = tout l'établissement) comme dans SurveyBuilderView -->
  <DepartementSelect v-model="departementId" include-global class="w-full" @change="onSave" />

  <!-- Filtre de tableau / barre d'outils avec « Tous » et « Établissement » -->
  <DepartementSelect
    v-model="departementId"
    include-all
    include-global
    global-value="global"
    show-clear
    size="small"
  />

  <!-- Liste filtrée fournie explicitement (aucun appel API déclenché) -->
  <DepartementSelect v-model="departementId" :departements="mesDepartements" />
</template>
```

#### Propriétés et événements
| Propriété / Événement | Type | Défaut | Description |
|---|---|---|---|
| `modelValue` | `Number \| String \| Object \| null` | `null` | Valeur liée via `v-model` selon `optionValue`. |
| `departements` | `Array \| null` | `null` | Liste fournie (`{ id, libelle, couleur }`). Si `null`, charge automatiquement selon `source`. |
| `source` | `'all' \| 'user' \| 'administration'` | `'all'` | Source du chargement automatique (`getAllDepartementsService` avec repli `useUsersStore`, ou `useUsersStore` seul avec `'user'`). |
| `optionValue` | `'id' \| 'iri' \| 'object'` | `'id'` | Valeur émise : identifiant, `/api/structure_departements/{id}` ou objet département. |
| `includeGlobal` / `globalLabel` / `globalValue` | `Boolean` / `String` / `Any` | `false` / auto / `null` | Option de portée établissement (libellé issu de `useEtablissementStore` si omis). |
| `includeAll` / `allLabel` / `allValue` | `Boolean` / `String` / `String` | `false` / `'Tous les départements'` / `'all'` | Option « Tous les départements » pour les filtres. |
| `extraOptions` | `Array` | `[]` | Options spéciales supplémentaires (`{ label, value, couleur?, disabled? }`). |
| `filter`, `showClear`, `size`, `invalid`, `disabled`, `loading`, `inputId`, `placeholder` | Props PrimeVue `Select` | — | Relayées au `<Select>` PrimeVue sous-jacent. |
| `@change`, `@blur`, `@loaded` | Événements | — | `@loaded` renvoie la liste chargée quand `departements` est `null`. |

---

#### `DepartementBadge` — Badge d'un département

Pour afficher (sans le choisir) le département d'une ligne ou d'une fiche : pastille à sa couleur et libellé. Sans département, il affiche `emptyLabel`.

```vue
<DepartementBadge :departement="data.departement" />
<DepartementBadge :departement="null" empty-label="Tout l’établissement" />
```


### 2.9. `DateRangeInput` — Plage de dates début / fin

Deux champs date liés, à utiliser pour toute saisie d'un début et d'une fin (ne pas poser deux `ValidatedInput` indépendants). Les valeurs sont des chaînes `AAAA-MM-JJ`.

```vue
<DateRangeInput v-model:start="form.dateDebut" v-model:end="form.dateFin" name="periode" required />
```

| Propriété | Défaut | Rôle |
| --- | --- | --- |
| `name` | — (requis) | Préfixe des identifiants des deux champs. |
| `startLabel`, `endLabel` | « Date de début », « Date de fin » | Libellés. |
| `required` | `false` | Les deux dates sont obligatoires. |
| `allowSameDay` | `false` | Autorise une plage d'un seul jour ; sinon la fin doit suivre le début. |
| `min`, `max` | `''` | Bornes de la plage (`AAAA-MM-JJ`). |
| `compact` | `false` | Champs resserrés pour une ligne de liste. |

Le composant affiche les incohérences et émet `validation` (`{ isValid, errorMessage }`). À l'envoi d'un formulaire, revérifier avec `dateRangeError({ start, end, ... })` de `@components`, qui couvre aussi les onglets non affichés. Le serveur doit porter le même contrôle (`Assert\GreaterThan` sur la date de fin).

### 2.10. `PersonnelSelect` — Choix d'un ou plusieurs personnels

Ne pas refaire un `Select` de personnel à la main. Le composant (PrimeVue `Select` ou `MultiSelect`) charge la liste, affiche « Prénom NOM » sans civilité et garde le nom d'une personne déjà choisie hors du périmètre.

```vue
<PersonnelSelect v-model="form.responsable" input-id="responsable" inclure-moi show-clear />
<PersonnelSelect v-model="form.intervenants" multiple perimetre="tous" categorie="enseignant" />
```

| Propriété | Défaut | Rôle |
| --- | --- | --- |
| `modelValue` | `null` | IRI ou identifiant (`optionValue`) ; tableau avec `multiple`. |
| `perimetre` | `'departement'` | `'departement'`, ou `'tous'` : l'établissement, dans la limite des droits du serveur. |
| `departement` | `null` | Département visé ; à défaut celui du bandeau. Sans département, la liste est vide. |
| `categorie` | `'tous'` | `'enseignant'` ou `'biatss'`. |
| `inclureMoi` | `false` | Propose la personne connectée même hors du périmètre. |
| `personnels` | `null` | Liste fournie par le parent, sans chargement. |
| `showClear`, `filter`, `disabled`, `invalid`, `inputId`, `placeholder`, `ariaLabel` | — | Comportements PrimeVue. |

Démonstration : `/app/auth/configuration/styleguide/composants`, page des composants métier (ceux qui simplifient la saisie plus qu'ils ne décorent).

## 3. Conventions de Tableaux (`DataTable` PrimeVue)

Pour toutes les pages de liste et de gestion :
1. **Sélection multiple & Actions de masse** :
   - Ajoutez `<Column selectionMode="multiple" headerStyle="width: 3.5rem" />`.
   - Fournissez une barre de sélection contextuelle animée (`transition name="slide-down"`) quand `selectedItems.length > 0`.
   - Fournissez des raccourcis "Tout cocher / Tout décocher" et des sélections ciblées (ex: "Cocher ceux à relancer").
2. **Statuts** :
   - N'utilisez pas de classes Tailwind en dur (`bg-green-100 text-green-800`).
   - Utilisez `<Tag :value="item.statusLabel" :severity="getStatusSeverity(item)" />`.
3. **Boutons d'action par ligne** :
   - Privilégiez `<Button text size="small" icon="..." label="..." severity="..." />` pour un rendu net et uniforme.
4. **Filtres globaux & Recherche** :
   - Intégrez un `IconField` avec `InputIcon` et `InputText` dans le `#header-actions` de la carte ou le `#header` du DataTable.

---

## 4. Nuancier et Palette Thématique

| Clé | Fond d'accent (`bg`) | Texte (`text`) | Bordure (`border`) | Usage recommandé |
|---|---|---|---|---|
| `blue` | `bg-blue-50 dark:bg-blue-950/20` | `text-blue-600 dark:text-blue-400` | `border-blue-100 dark:border-blue-900/30` | Données générales, participants, listes |
| `emerald` / `green` | `bg-emerald-50 dark:bg-emerald-950/20` | `text-emerald-600 dark:text-emerald-400` | `border-emerald-100 dark:border-emerald-900/30` | Succès, validé, complété, publié |
| `amber` / `yellow` | `bg-amber-50 dark:bg-amber-950/20` | `text-amber-600 dark:text-amber-400` | `border-amber-100 dark:border-amber-900/30` | En cours, en attente, temps, rappel |
| `purple` / `violet` | `bg-purple-50 dark:bg-purple-950/20` | `text-purple-600 dark:text-purple-400` | `border-purple-100 dark:border-purple-900/30` | Taux, pourcentages, analytique |
| `indigo` | `bg-indigo-50 dark:bg-indigo-950/20` | `text-indigo-600 dark:text-indigo-400` | `border-indigo-100 dark:border-indigo-900/30` | Rôles, permissions, administration |
| `red` | `bg-red-50 dark:bg-red-950/20` | `text-red-600 dark:text-red-400` | `border-red-100 dark:border-red-900/30` | Erreur, fermé, supprimé, critique |
| `gray` | `bg-gray-50 dark:bg-gray-950/20` | `text-gray-600 dark:text-gray-400` | `border-gray-100 dark:border-gray-900/30` | Inactif, non commencé, brouillon |

---

## 5. Ce qu'un Agent IA ne doit JAMAIS faire (Anti-Patterns)

❌ **Anti-pattern 1** : Créer un en-tête avec un `<h1>` nu et un bouton retour fait main.  
👉 **Règle** : Toujours utiliser `<HeaderComponent :titre="..." :description="..." :show-back="true" />`.

❌ **Anti-pattern 2** : Fabriquer des blocs de statistiques en `div.card` avec des classes de couleur arbitraires non réactives.  
👉 **Règle** : Toujours utiliser `<Kpi label="..." :value="..." :icon="..." color="..." />`.

❌ **Anti-pattern 3** : Rédiger un état vide en simple texte `<div class="text-center">Aucun résultat</div>`.  
👉 **Règle** : Toujours utiliser `<EmptyState title="..." description="..." icon="..." :compact="..." />`.

❌ **Anti-pattern 4** : Laisser des backticks dans une chaîne de prop statique (ex: `description="`Texte`"`).  
👉 **Règle** : Écrire `description="Texte"` ou `:description="`Texte ${valeur}`"`.

❌ **Anti-pattern 5** : Réinventer des boîtes de dialogue de confirmation de suppression avec des `confirm()` natifs du navigateur.  
👉 **Règle** : Utiliser `<ButtonDelete @confirm-delete="..." />` avec `<ConfirmDialog />` de PrimeVue.

❌ **Anti-pattern 6** : Coder des badges d'applications personnalisés en HTML brut (ex: `<span class="bg-blue-100 text-blue-800">Stages</span>`).  
👉 **Règle** : Toujours utiliser `<ApplicationBadge :app="..." />` pour garantir l'application fidèle des couleurs et icônes officielles de `bundle.meta.json`.

❌ **Anti-pattern 7** : Dupliquer un `<Select>` PrimeVue avec `getAllDepartementsService()` et des slots `#value` / `#option` maison pour afficher la couleur d'un département.  
👉 **Règle** : Toujours utiliser `<DepartementSelect />` depuis `@components`.

❌ **Anti-pattern 8** : Afficher un département en texte seul, dans un `Tag` ou avec une pastille codée à la main.  
👉 **Règle** : Toujours utiliser `<DepartementBadge :departement="..." />` depuis `@components` (§ 2.8).

---

## 6. Page de Démonstration Interactive

Pour visualiser, tester et copier les extraits de code en direct, rendez-vous dans l'application sur la route du styleguide :
`http://localhost:3000/auth/configuration/styleguide` (composant `StyleguideView.vue`).


## 7. Règles communes de lisibilité et de densité

- Utiliser `--ui-page-title-size` pour les titres de page, les tokens `--ui-space-*` pour les espacements et `--ui-radius-*` pour les surfaces.
- Réserver `primary` à l'action principale ; utiliser `secondary` et `text` pour les actions courantes, `danger` pour les suppressions. Les couleurs de statut gardent leur sens indépendamment du module.
- Utiliser `text-sm` au minimum pour les labels, aides et sous-titres des nouveaux formulaires et cartes.
- Les classes de formulaire `q-*` sont définies dans `shared/styles/forms.css`. Les anciens points d'entrée des bundles réexportent ce fichier ; ne pas créer de variantes locales.
- Les tableaux peuvent utiliser `ui-table-compact` ou `ui-table-comfortable` selon leur densité. Ne pas fixer de hauteur qui coupe le contenu.
- Les panneaux secondaires se placent au-dessus du contenu sur mobile ; éviter `min-h-screen` dans un layout qui gère déjà la hauteur et le défilement.
- Vérifier le dashboard, une liste et un formulaire en mode clair/sombre et sur petit écran. Préserver les libellés accessibles des actions avec icône seule et les indicateurs de focus.
