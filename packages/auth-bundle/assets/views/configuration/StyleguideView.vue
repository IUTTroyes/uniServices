<script setup lang="ts">
import { ref, computed } from 'vue';
import {
  DocumentTextIcon,
  RocketLaunchIcon,
  ChatBubbleLeftRightIcon,
  ArrowTrendingUpIcon,
  PlusIcon,
  DocumentDuplicateIcon,
  ListBulletIcon,
  CheckCircleIcon,
  ClockIcon,
  ExclamationTriangleIcon,
  InformationCircleIcon,
  ClipboardIcon,
  CheckIcon
} from '@heroicons/vue/24/outline';
import {
  HeaderComponent,
  Kpi,
  Card,
  EmptyState,
  ListSkeleton,
  SimpleSkeleton,
  GlobalLoader,
  QuickActionCard,
  ButtonDelete,
  ButtonEdit,
  ButtonSave,
  ButtonInfo,
  ButtonDuplicate,
  FormValidator,
  ValidatedInput,
  AddressAutocomplete,
  ApplicationBadge,
  DepartementSelect,
  DepartementBadge
} from '@components';
import { APPLICATION_REGISTRY } from '@utils';
import ActionButtonVertical from '@components/components/ActionButtonVertical.vue';
import Alert from '@components/components/Alert.vue';

// Active tab sidebar selection
const activeComponent = ref<'header' | 'card' | 'kpi' | 'quick-action' | 'action-btn' | 'alert' | 'empty-state' | 'loaders' | 'buttons' | 'forms' | 'application-badge' | 'departement-select'>('header');
const copiedText = ref(false);

function triggerCopiedNotification() {
  copiedText.value = true;
  setTimeout(() => {
    copiedText.value = false;
  }, 2000);
}

function copyCode(text: string) {
  navigator.clipboard.writeText(text);
  triggerCopiedNotification();
}

// -------------------------------------------------------------
// Interactive states for each component demo
// -------------------------------------------------------------

// 1. HeaderComponent
const headerProps = ref({
  titre: 'Documentation des Composants',
  description: 'Explorez et expérimentez avec notre bibliothèque de composants d\'interface.',
  icon: 'pi pi-palette',
  showBack: true,
  backUrl: ''
});

const headerCode = computed(() => {
  const backUrlStr = headerProps.value.backUrl ? `\n  back-url="${headerProps.value.backUrl}"` : '';
  const showBackStr = !headerProps.value.showBack ? `\n  :show-back="false"` : '';
  return `<HeaderComponent
  icon="${headerProps.value.icon}"
  titre="${headerProps.value.titre}"
  description="${headerProps.value.description}"${backUrlStr}${showBackStr}
/>`;
});

// 2. Card
const cardProps = ref({
  title: 'Statistiques Hebdomadaires',
  subtitle: 'Données mises à jour en temps réel',
  icon: 'pi pi-chart-bar',
  color: 'blue',
  badge: 'Actif',
  badgeSeverity: 'success',
  bodyClass: 'p-6',
  content: 'Contenu principal de la carte. Vous pouvez insérer n\'importe quel élément ici.',
  useHeaderSlot: false
});

const cardCode = computed(() => {
  const bodyClassStr = cardProps.value.bodyClass ? ` body-class="${cardProps.value.bodyClass}"` : '';
  if (cardProps.value.useHeaderSlot) {
    return `<Card${bodyClassStr}>
  <template #header>
    <div class="flex items-center justify-between w-full">
      <div class="flex items-center gap-3">
        <i class="${cardProps.value.icon} text-primary-500 text-lg" />
        <div>
          <h3 class="text-sm font-bold text-slate-900 dark:text-white leading-snug">${cardProps.value.title}</h3>
          <p class="text-[11px] text-slate-400 mt-0.5">${cardProps.value.subtitle}</p>
        </div>
      </div>
      <div class="flex items-center gap-2">
        <Button icon="pi pi-refresh" severity="secondary" rounded text size="small" />
        <Button icon="pi pi-ellipsis-v" severity="secondary" rounded text size="small" />
      </div>
    </div>
  </template>
  <p>${cardProps.value.content}</p>
</Card>`;
  }

  const subStr = cardProps.value.subtitle ? `\n  subtitle="${cardProps.value.subtitle}"` : '';
  const iconStr = cardProps.value.icon ? `\n  icon="${cardProps.value.icon}"` : '';
  const colorStr = cardProps.value.color ? `\n  color="${cardProps.value.color}"` : '';
  const badgeStr = cardProps.value.badge ? `\n  badge="${cardProps.value.badge}"\n  badge-severity="${cardProps.value.badgeSeverity}"` : '';

  return `<Card
  title="${cardProps.value.title}"${subStr}${iconStr}${colorStr}${badgeStr}${bodyClassStr}
>
  <p>${cardProps.value.content}</p>
</Card>`;
});

// 3. Kpi
const kpiProps = ref({
  label: 'Évaluations Actives',
  value: '14',
  color: 'emerald',
  description: 'En hausse de 12% ce mois-ci'
});

const kpiCode = computed(() => {
  const descStr = kpiProps.value.description ? `\n  description="${kpiProps.value.description}"` : '';
  return `<Kpi
  label="${kpiProps.value.label}"
  :value="${kpiProps.value.value}"
  :icon="RocketLaunchIcon"
  color="${kpiProps.value.color}"${descStr}
/>`;
});

// 4. QuickActionCard
const qaProps = ref({
  title: 'Nouveau Questionnaire',
  description: 'Créer un questionnaire de zéro',
  color: 'blue',
  buttonLabel: 'Créer',
  to: '/auth/configuration/styleguide'
});

const qaCode = computed(() => {
  const toStr = qaProps.value.to ? `\n  :to="{ name: 'styleguide' }"` : '';
  return `<QuickActionCard
  title="${qaProps.value.title}"
  description="${qaProps.value.description}"
  :icon="PlusIcon"
  color="${qaProps.value.color}"
  button-label="${qaProps.value.buttonLabel}"${toStr}
/>`;
});

// 5. ActionButtonVertical
const abvProps = ref({
  label: 'Exporter Excel',
  severity: 'primary' as 'primary' | 'secondary' | 'success' | 'info' | 'warning' | 'help' | 'danger',
  disabled: false
});

const abvCode = computed(() => {
  const disabledStr = abvProps.value.disabled ? `\n  :disabled="true"` : '';
  return `<ActionButtonVertical
  label="${abvProps.value.label}"
  :icon="DocumentTextIcon"
  severity="${abvProps.value.severity}"${disabledStr}
/>`;
});

// 6. Alert
const alertProps = ref({
  severity: 'info' as 'info' | 'success' | 'warning' | 'error',
  message: 'Une mise à jour importante de la plateforme est planifiée ce soir.',
  closable: true
});

const alertCode = computed(() => {
  const closableStr = !alertProps.value.closable ? `\n  :closable="false"` : '';
  return `<Alert
  severity="${alertProps.value.severity}"
  message="${alertProps.value.message}"${closableStr}
/>`;
});

// 6b. EmptyState
const emptyStateProps = ref({
  title: 'Pas de données disponibles',
  description: 'Aucun élément n\'a été trouvé pour le moment dans cette section.',
  icon: 'pi pi-inbox',
  color: 'gray',
  compact: false,
  actionLabel: 'Créer un élément',
  actionIcon: 'pi pi-plus'
});

const emptyStateCode = computed(() => {
  const compactStr = emptyStateProps.value.compact ? '\n  compact' : '';
  const colorStr = emptyStateProps.value.color !== 'gray' ? `\n  color="${emptyStateProps.value.color}"` : '';
  const actionLabelStr = emptyStateProps.value.actionLabel ? `\n  action-label="${emptyStateProps.value.actionLabel}"` : '';
  const actionIconStr = emptyStateProps.value.actionIcon ? `\n  action-icon="${emptyStateProps.value.actionIcon}"` : '';

  return `<EmptyState
  title="${emptyStateProps.value.title}"
  description="${emptyStateProps.value.description}"
  icon="${emptyStateProps.value.icon}"${colorStr}${compactStr}${actionLabelStr}${actionIconStr}
  @action="onActionClick"
/>`;
});

// 6c. Loaders & Skeletons
const loaderType = ref<'list' | 'simple' | 'global'>('list');
const skeletonWidth = ref('100%');

const loaderCode = computed(() => {
  if (loaderType.value === 'list') {
    const widthStr = skeletonWidth.value !== '100%' ? ` width="${skeletonWidth.value}"` : '';
    return `<!-- Chargement de données structurées (listes, tableaux, cartes) -->
<ListSkeleton${widthStr} />`;
  }
  if (loaderType.value === 'simple') {
    const widthStr = skeletonWidth.value !== '100%' ? ` width="${skeletonWidth.value}"` : '';
    return `<!-- Chargement d'un élément textuel ou sélecteur inline -->
<SimpleSkeleton${widthStr} />`;
  }
  return `<!-- Opération bloquante / traitement global (synchro Apogée, exports lourds) -->
<GlobalLoader />`;
});

// 7. Buttons (Confirmation & Action buttons)
const buttonTooltip = ref('Action du bouton');
const buttonLabel = ref('Supprimer');
const lastActionLog = ref('');

function logButtonAction(actionName: string) {
  lastActionLog.value = `Événement capturé : "${actionName}" déclenché à ${new Date().toLocaleTimeString()}`;
}

const buttonsCode = computed(() => {
  return `<!-- Bouton Supprimer (avec dialogue de confirmation) -->
<ButtonDelete
  tooltip="${buttonTooltip.value}"
  label="${buttonLabel.value}"
  @confirm-delete="onDelete"
/>

<!-- Bouton Modifier -->
<ButtonEdit tooltip="Modifier l'élément" />

<!-- Bouton Enregistrer (avec dialogue de confirmation) -->
<ButtonSave tooltip="Enregistrer les modifications" @confirm-save="onSave" />

<!-- Bouton Info -->
<ButtonInfo tooltip="Plus d'informations" />

<!-- Bouton Dupliquer (avec dialogue de confirmation) -->
<ButtonDuplicate tooltip="Dupliquer l'élément" @confirm-duplicate="onDuplicate" />`;
});

// 8. Forms (ValidatedInputs)
const inputProps = ref({
  type: 'text',
  label: 'Prénom & Nom',
  placeholder: 'Ex: Jean Dupont',
  rules: 'required|min:3',
  value: ''
});

const inputOptions = [
  { label: 'Option A (Valeur 1)', value: '1' },
  { label: 'Option B (Valeur 2)', value: '2' },
  { label: 'Option C (Valeur 3)', value: '3' }
];

const formsCode = computed(() => {
  const optionsMarkup = (inputProps.value.type === 'select' || inputProps.value.type === 'multiselect')
    ? `\n  :options="[{ label: 'Option A (Valeur 1)', value: '1' }, ...]"`
    : '';
  return `<ValidatedInput
  type="${inputProps.value.type}"
  label="${inputProps.value.label}"
  placeholder="${inputProps.value.placeholder}"
  rules="${inputProps.value.rules}"
  v-model="valeur"${optionsMarkup}
/>`;
});

// 10. ApplicationBadge
const applicationBadgeProps = ref({
  app: 'intranet',
  size: 'sm' as 'xs' | 'sm' | 'md',
  showDot: true,
  showIcon: false,
  rounded: false,
});

const applicationBadgeCode = computed(() => {
  const dotStr = applicationBadgeProps.value.showDot ? ' show-dot' : '';
  const iconStr = applicationBadgeProps.value.showIcon ? ' show-icon' : '';
  const roundedStr = applicationBadgeProps.value.rounded ? ' rounded' : '';
  const sizeStr = applicationBadgeProps.value.size !== 'sm' ? ` size="${applicationBadgeProps.value.size}"` : '';
  return `<ApplicationBadge
  app="${applicationBadgeProps.value.app}"${sizeStr}${dotStr}${iconStr}${roundedStr}
/>`;
});

const availableAppsList = computed(() => Object.keys(APPLICATION_REGISTRY));

// 11. DepartementSelect
const demoDepartements = [
  { id: 1, libelle: 'Informatique', couleur: '#3b82f6' },
  { id: 2, libelle: 'MMI (Métiers du Multimédia et de l\'Internet)', couleur: '#ec4899' },
  { id: 3, libelle: 'GEA (Gestion des Entreprises)', couleur: '16a34a' },
  { id: 4, libelle: 'Techniques de Commercialisation', couleur: '#f59e0b' },
];

const deptSelectModel = ref<any>(1);
const deptSelectProps = ref({
  includeGlobal: true,
  includeAll: false,
  filter: false,
  showClear: false,
  disabled: false,
  size: undefined as 'small' | 'large' | undefined,
  optionValue: 'id' as 'id' | 'iri' | 'object',
  placeholder: 'Sélectionner un département',
});

const deptSelectCode = computed(() => {
  const attrs: string[] = ['v-model="departementId"'];
  if (deptSelectProps.value.optionValue !== 'id') {
    attrs.push(`option-value="${deptSelectProps.value.optionValue}"`);
  }
  if (deptSelectProps.value.includeGlobal) attrs.push('include-global');
  if (deptSelectProps.value.includeAll) attrs.push('include-all');
  if (deptSelectProps.value.filter) attrs.push('filter');
  if (deptSelectProps.value.showClear) attrs.push('show-clear');
  if (deptSelectProps.value.size) attrs.push(`size="${deptSelectProps.value.size}"`);
  if (deptSelectProps.value.disabled) attrs.push('disabled');
  if (deptSelectProps.value.placeholder !== 'Sélectionner un département') {
    attrs.push(`placeholder="${deptSelectProps.value.placeholder}"`);
  }
  attrs.push('class="w-full"');
  return `<DepartementSelect\n  ${attrs.join('\n  ')}\n/>`;
});
</script>

<template>
  <div class="flex flex-col xl:flex-row gap-8 min-h-screen">
    <!-- Navigation Sidebar -->
    <div class="w-full xl:w-64 shrink-0">
      <div class="card sticky top-4">
        <div class="card-header font-bold text-gray-900 dark:text-white text-sm uppercase tracking-wider">
          Composants
        </div>
        <div class="card-body p-2 flex flex-col gap-1">
          <router-link
            to="/configuration/styleguide/composants"
            class="w-full text-left px-4 py-2.5 rounded-xl text-sm font-semibold flex items-center gap-2 border border-primary-500/30 text-primary-600 dark:text-primary-400 hover:bg-slate-100 dark:hover:bg-slate-700/50"
          >
            <i class="pi pi-box text-sm" />
            Composants métier
          </router-link>
          <button
            @click="activeComponent = 'header'"
            :class="['w-full text-left px-4 py-2.5 rounded-xl text-sm font-semibold transition-all duration-200 flex items-center gap-2',
                     activeComponent === 'header' ? 'bg-primary-500 text-white shadow-md' : 'text-gray-700 dark:text-gray-300 hover:bg-slate-100 dark:hover:bg-slate-700/50']"
          >
            <i class="pi pi-window-maximize text-sm" />
            HeaderComponent
          </button>
          <button
            @click="activeComponent = 'card'"
            :class="['w-full text-left px-4 py-2.5 rounded-xl text-sm font-semibold transition-all duration-200 flex items-center gap-2',
                     activeComponent === 'card' ? 'bg-primary-500 text-white shadow-md' : 'text-gray-700 dark:text-gray-300 hover:bg-slate-100 dark:hover:bg-slate-700/50']"
          >
            <i class="pi pi-clone text-sm" />
            Card
          </button>
          <button
            @click="activeComponent = 'kpi'"
            :class="['w-full text-left px-4 py-2.5 rounded-xl text-sm font-semibold transition-all duration-200 flex items-center gap-2',
                     activeComponent === 'kpi' ? 'bg-primary-500 text-white shadow-md' : 'text-gray-700 dark:text-gray-300 hover:bg-slate-100 dark:hover:bg-slate-700/50']"
          >
            <i class="pi pi-percentage text-sm" />
            Kpi
          </button>
          <button
            @click="activeComponent = 'quick-action'"
            :class="['w-full text-left px-4 py-2.5 rounded-xl text-sm font-semibold transition-all duration-200 flex items-center gap-2',
                     activeComponent === 'quick-action' ? 'bg-primary-500 text-white shadow-md' : 'text-gray-700 dark:text-gray-300 hover:bg-slate-100 dark:hover:bg-slate-700/50']"
          >
            <i class="pi pi-directions text-sm" />
            QuickActionCard
          </button>
          <button
            @click="activeComponent = 'action-btn'"
            :class="['w-full text-left px-4 py-2.5 rounded-xl text-sm font-semibold transition-all duration-200 flex items-center gap-2',
                     activeComponent === 'action-btn' ? 'bg-primary-500 text-white shadow-md' : 'text-gray-700 dark:text-gray-300 hover:bg-slate-100 dark:hover:bg-slate-700/50']"
          >
            <i class="pi pi-box text-sm" />
            ActionButtonVertical
          </button>
          <button
            @click="activeComponent = 'alert'"
            :class="['w-full text-left px-4 py-2.5 rounded-xl text-sm font-semibold transition-all duration-200 flex items-center gap-2',
                     activeComponent === 'alert' ? 'bg-primary-500 text-white shadow-md' : 'text-gray-700 dark:text-gray-300 hover:bg-slate-100 dark:hover:bg-slate-700/50']"
          >
            <i class="pi pi-info-circle text-sm" />
            Alert
          </button>
          <button
            @click="activeComponent = 'empty-state'"
            :class="['w-full text-left px-4 py-2.5 rounded-xl text-sm font-semibold transition-all duration-200 flex items-center gap-2',
                     activeComponent === 'empty-state' ? 'bg-primary-500 text-white shadow-md' : 'text-gray-700 dark:text-gray-300 hover:bg-slate-100 dark:hover:bg-slate-700/50']"
          >
            <i class="pi pi-inbox text-sm" />
            EmptyState
          </button>
          <button
            @click="activeComponent = 'loaders'"
            :class="['w-full text-left px-4 py-2.5 rounded-xl text-sm font-semibold transition-all duration-200 flex items-center gap-2',
                     activeComponent === 'loaders' ? 'bg-primary-500 text-white shadow-md' : 'text-gray-700 dark:text-gray-300 hover:bg-slate-100 dark:hover:bg-slate-700/50']"
          >
            <i class="pi pi-spin pi-spinner text-sm" />
            Loaders & Squelettes
          </button>
          <div class="h-[1px] bg-slate-100 dark:bg-slate-700 my-2"></div>
          <button
            @click="activeComponent = 'buttons'"
            :class="['w-full text-left px-4 py-2.5 rounded-xl text-sm font-semibold transition-all duration-200 flex items-center gap-2',
                     activeComponent === 'buttons' ? 'bg-primary-500 text-white shadow-md' : 'text-gray-700 dark:text-gray-300 hover:bg-slate-100 dark:hover:bg-slate-700/50']"
          >
            <i class="pi pi-check-square text-sm" />
            Boutons Actions
          </button>
          <button
            @click="activeComponent = 'forms'"
            :class="['w-full text-left px-4 py-2.5 rounded-xl text-sm font-semibold transition-all duration-200 flex items-center gap-2',
                     activeComponent === 'forms' ? 'bg-primary-500 text-white shadow-md' : 'text-gray-700 dark:text-gray-300 hover:bg-slate-100 dark:hover:bg-slate-700/50']"
          >
            <i class="pi pi-pencil text-sm" />
            Formulaires & Validations
          </button>
          <div class="h-[1px] bg-slate-100 dark:bg-slate-700 my-2"></div>
          <button
            @click="activeComponent = 'application-badge'"
            :class="['w-full text-left px-4 py-2.5 rounded-xl text-sm font-semibold transition-all duration-200 flex items-center gap-2',
                     activeComponent === 'application-badge' ? 'bg-primary-500 text-white shadow-md' : 'text-gray-700 dark:text-gray-300 hover:bg-slate-100 dark:hover:bg-slate-700/50']"
          >
            <i class="pi pi-tag text-sm" />
            ApplicationBadge
          </button>
          <button
            @click="activeComponent = 'departement-select'"
            :class="['w-full text-left px-4 py-2.5 rounded-xl text-sm font-semibold transition-all duration-200 flex items-center gap-2',
                     activeComponent === 'departement-select' ? 'bg-primary-500 text-white shadow-md' : 'text-gray-700 dark:text-gray-300 hover:bg-slate-100 dark:hover:bg-slate-700/50']"
          >
            <i class="pi pi-building text-sm" />
            DepartementSelect
          </button>
        </div>
      </div>
    </div>

    <!-- Main Content Area -->
    <div class="flex-1 space-y-8">
      <!-- 1. HEADER COMPONENT DOCUMENTATION -->
      <div v-if="activeComponent === 'header'" class="space-y-6">
        <div class="card p-6 bg-gradient-to-br from-primary-500/5 to-transparent border border-primary-500/10 rounded-2xl">
          <h2 class="text-2xl font-bold text-gray-900 dark:text-white">HeaderComponent</h2>
          <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
            Gère l'affichage uniforme des en-têtes de page avec titre, description, icône et bouton de retour optionnel.
          </p>
        </div>

        <!-- Live Demo -->
        <Card title="Aperçu Interactif">
          <div class="bg-slate-50 dark:bg-slate-900/40 p-6 rounded-2xl border border-slate-100 dark:border-slate-800/80 mb-6">
            <HeaderComponent
              :icon="headerProps.icon"
              :titre="headerProps.titre"
              :description="headerProps.description"
              :show-back="headerProps.showBack"
              :back-url="headerProps.backUrl"
            />
          </div>

          <!-- Controls -->
          <div class="grid grid-cols-1 md:grid-cols-2 gap-6 bg-slate-50/50 dark:bg-slate-800/20 p-5 rounded-2xl border border-slate-100 dark:border-slate-800/40">
            <div class="space-y-4">
              <div>
                <label class="text-xs font-semibold text-gray-500 uppercase tracking-wider block mb-1">Titre</label>
                <input v-model="headerProps.titre" type="text" class="w-full p-2.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm" />
              </div>
              <div>
                <label class="text-xs font-semibold text-gray-500 uppercase tracking-wider block mb-1">Description</label>
                <textarea v-model="headerProps.description" rows="2" class="w-full p-2.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm"></textarea>
              </div>
            </div>
            <div class="space-y-4">
              <div>
                <label class="text-xs font-semibold text-gray-500 uppercase tracking-wider block mb-1">Icône (PrimeIcons)</label>
                <input v-model="headerProps.icon" type="text" class="w-full p-2.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm" />
              </div>
              <div class="flex items-center gap-4 pt-4">
                <label class="flex items-center gap-2 text-sm font-semibold text-gray-700 dark:text-gray-300 cursor-pointer">
                  <input v-model="headerProps.showBack" type="checkbox" class="w-4 h-4 rounded text-primary-500 focus:ring-primary-500" />
                  Afficher le bouton Retour
                </label>
              </div>
            </div>
          </div>
        </Card>

        <!-- Properties Table -->
        <Card title="Propriétés & Configuration">
          <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
              <thead>
                <tr class="border-b border-slate-200 dark:border-slate-700/80">
                  <th class="py-3 px-4 font-semibold text-slate-900 dark:text-white w-1/4">Propriété</th>
                  <th class="py-3 px-4 font-semibold text-slate-900 dark:text-white w-1/5">Type</th>
                  <th class="py-3 px-4 font-semibold text-slate-900 dark:text-white w-1/6">Défaut</th>
                  <th class="py-3 px-4 font-semibold text-slate-900 dark:text-white w-1/12">Requis</th>
                  <th class="py-3 px-4 font-semibold text-slate-900 dark:text-white">Description & Valeurs</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100 dark:divide-slate-800/60">
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">titre</td>
                  <td class="py-3 px-4 font-mono text-slate-600 dark:text-slate-400">String</td>
                  <td class="py-3 px-4 font-mono text-slate-500">—</td>
                  <td class="py-3 px-4 text-red-500 font-semibold">Oui</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Le titre principal affiché dans l'en-tête de la page.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">description</td>
                  <td class="py-3 px-4 font-mono text-slate-600 dark:text-slate-400">String</td>
                  <td class="py-3 px-4 font-mono text-slate-500">—</td>
                  <td class="py-3 px-4 text-red-500 font-semibold">Oui</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Le texte explicatif ou descriptif situé sous le titre.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">icon</td>
                  <td class="py-3 px-4 font-mono text-slate-600 dark:text-slate-400">String | Object | Function</td>
                  <td class="py-3 px-4 font-mono text-slate-500">null</td>
                  <td class="py-3 px-4 text-slate-500">Non</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Icône décorative. Peut être une chaîne (ex: classe PrimeIcons <code class="font-mono text-xs">pi pi-user</code>) ou un composant d'icône (ex: Heroicons).</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">backUrl</td>
                  <td class="py-3 px-4 font-mono text-slate-600 dark:text-slate-400">String | Object</td>
                  <td class="py-3 px-4 font-mono text-slate-500">null</td>
                  <td class="py-3 px-4 text-slate-500">Non</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">L'URL ou l'objet route pour le bouton de retour. Si non spécifié, utilise l'historique du navigateur (<code class="font-mono text-xs">router.go(-1)</code>).</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">showBack</td>
                  <td class="py-3 px-4 font-mono text-slate-600 dark:text-slate-400">Boolean</td>
                  <td class="py-3 px-4 font-mono text-slate-500">true</td>
                  <td class="py-3 px-4 text-slate-500">Non</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Indique si le bouton "Retour" doit être affiché.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">color</td>
                  <td class="py-3 px-4 font-mono text-slate-600 dark:text-slate-400">String</td>
                  <td class="py-3 px-4 font-mono text-slate-500">''</td>
                  <td class="py-3 px-4 text-slate-500">Non</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Clé de couleur thématique pour styliser le fond et le texte de l'icône (ex: <code class="font-mono text-xs">'blue'</code>, <code class="font-mono text-xs">'green'</code>, <code class="font-mono text-xs">'emerald'</code>, etc.).</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">iconClass</td>
                  <td class="py-3 px-4 font-mono text-slate-600 dark:text-slate-400">String</td>
                  <td class="py-3 px-4 font-mono text-slate-500">''</td>
                  <td class="py-3 px-4 text-slate-500">Non</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Classes CSS additionnelles appliquées directement à l'icône.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">iconBgClass</td>
                  <td class="py-3 px-4 font-mono text-slate-600 dark:text-slate-400">String</td>
                  <td class="py-3 px-4 font-mono text-slate-500">''</td>
                  <td class="py-3 px-4 text-slate-505">Non</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Classes CSS additionnelles appliquées au conteneur de l'icône.</td>
                </tr>
              </tbody>
            </table>
          </div>
          <div class="mt-4 pt-4 border-t border-slate-100 dark:border-slate-800/60 text-xs">
            <span class="font-semibold text-slate-800 dark:text-slate-200">Slots disponibles :</span>
            <ul class="list-disc list-inside mt-2 space-y-1 text-slate-600 dark:text-slate-400">
              <li><code class="font-mono text-primary-600 dark:text-primary-400 font-semibold">actions</code> : Permet d'insérer des boutons ou actions personnalisés à l'extrême droite du header.</li>
            </ul>
          </div>
        </Card>

        <!-- Code Snippet -->
        <Card title="Code d'intégration">
          <div class="relative">
            <pre class="bg-slate-950 text-slate-200 p-5 rounded-2xl overflow-x-auto text-xs leading-relaxed font-mono"><code>{{ headerCode }}</code></pre>
            <button
              @click="copyCode(headerCode)"
              class="absolute top-3 right-3 bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white p-2 rounded-xl text-xs flex items-center gap-1.5 transition-all duration-200 border border-slate-700/50"
            >
              <CheckIcon v-if="copiedText" class="w-4 h-4 text-green-400" />
              <ClipboardIcon v-else class="w-4 h-4" />
              {{ copiedText ? 'Copié !' : 'Copier' }}
            </button>
          </div>
        </Card>
      </div>

      <!-- 2. CARD COMPONENT DOCUMENTATION -->
      <div v-if="activeComponent === 'card'" class="space-y-6">
        <div class="card p-6 bg-gradient-to-br from-primary-500/5 to-transparent border border-primary-500/10 rounded-2xl">
          <h2 class="text-2xl font-bold text-gray-900 dark:text-white">Card</h2>
          <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
            Composant de boîte conteneur standardisé avec un en-tête structuré (titre ou slot header) et un corps à style personnalisable.
          </p>
        </div>

        <!-- Live Demo -->
        <Card title="Aperçu Interactif">
          <div class="bg-slate-50 dark:bg-slate-900/40 p-6 rounded-2xl border border-slate-100 dark:border-slate-800/80 mb-6">
            <Card
              v-if="!cardProps.useHeaderSlot"
              :title="cardProps.title"
              :subtitle="cardProps.subtitle"
              :icon="cardProps.icon"
              :color="cardProps.color"
              :badge="cardProps.badge"
              :badge-severity="cardProps.badgeSeverity"
              :body-class="cardProps.bodyClass"
            >
              <p class="text-sm text-gray-700 dark:text-gray-300">{{ cardProps.content }}</p>
            </Card>

            <Card
              v-else
              :body-class="cardProps.bodyClass"
            >
              <template #header>
                <div class="flex items-center justify-between w-full">
                  <div class="flex items-center gap-3">
                    <span v-if="cardProps.icon" class="flex-shrink-0 w-8 h-8 rounded-lg flex items-center justify-center border bg-blue-50 dark:bg-blue-950/20 text-blue-600 dark:text-blue-400 border-blue-100 dark:border-blue-900/30">
                      <i :class="[cardProps.icon, 'text-sm']" />
                    </span>
                    <div>
                      <h3 class="text-sm font-bold text-slate-900 dark:text-white leading-snug">{{ cardProps.title }}</h3>
                      <p v-if="cardProps.subtitle" class="text-[11px] text-slate-400 mt-0.5">{{ cardProps.subtitle }}</p>
                    </div>
                  </div>
                  <div class="flex items-center gap-2">
                    <Button icon="pi pi-refresh" severity="secondary" rounded text size="small" />
                    <Button icon="pi pi-ellipsis-v" severity="secondary" rounded text size="small" />
                  </div>
                </div>
              </template>
              <p class="text-sm text-gray-700 dark:text-gray-300">{{ cardProps.content }}</p>
            </Card>
          </div>

          <!-- Controls -->
          <div class="grid grid-cols-1 md:grid-cols-2 gap-6 bg-slate-50/50 dark:bg-slate-800/20 p-5 rounded-2xl border border-slate-100 dark:border-slate-800/40">
            <div class="col-span-1 md:col-span-2 flex items-center gap-4">
              <label class="flex items-center gap-2 text-sm font-semibold text-gray-700 dark:text-gray-300 cursor-pointer">
                <input v-model="cardProps.useHeaderSlot" type="checkbox" class="w-4 h-4 rounded text-primary-500 focus:ring-primary-500" />
                Utiliser le slot #header (démonstration avec boutons d'actions)
              </label>
            </div>
            <div>
              <label class="text-xs font-semibold text-gray-500 uppercase tracking-wider block mb-1">Titre de la carte</label>
              <input v-model="cardProps.title" type="text" class="w-full p-2.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm" />
            </div>
            <div>
              <label class="text-xs font-semibold text-gray-500 uppercase tracking-wider block mb-1">Sous-titre de la carte</label>
              <input v-model="cardProps.subtitle" type="text" class="w-full p-2.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm" />
            </div>
            <div>
              <label class="text-xs font-semibold text-gray-500 uppercase tracking-wider block mb-1">Icône (PrimeIcons)</label>
              <input v-model="cardProps.icon" type="text" class="w-full p-2.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm" />
            </div>
            <div v-if="!cardProps.useHeaderSlot">
              <label class="text-xs font-semibold text-gray-500 uppercase tracking-wider block mb-1">Thème de Couleur de l'icône</label>
              <select v-model="cardProps.color" class="w-full p-2.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm">
                <option value="">Aucun</option>
                <option value="blue">Blue</option>
                <option value="green">Green</option>
                <option value="emerald">Emerald</option>
                <option value="yellow">Yellow</option>
                <option value="purple">Purple</option>
                <option value="red">Red</option>
                <option value="orange">Orange</option>
              </select>
            </div>
            <div v-if="!cardProps.useHeaderSlot">
              <label class="text-xs font-semibold text-gray-500 uppercase tracking-wider block mb-1">Badge de statut</label>
              <input v-model="cardProps.badge" type="text" class="w-full p-2.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm" />
            </div>
            <div v-if="!cardProps.useHeaderSlot && cardProps.badge">
              <label class="text-xs font-semibold text-gray-500 uppercase tracking-wider block mb-1">Sévérité du badge</label>
              <select v-model="cardProps.badgeSeverity" class="w-full p-2.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm">
                <option value="secondary">Secondary (Gris)</option>
                <option value="primary">Primary (Orange)</option>
                <option value="success">Success (Vert)</option>
                <option value="info">Info (Bleu)</option>
                <option value="warning">Warning (Jaune)</option>
                <option value="danger">Danger (Rouge)</option>
              </select>
            </div>
            <div>
              <label class="text-xs font-semibold text-gray-500 uppercase tracking-wider block mb-1">Classes de corps (bodyClass)</label>
              <input v-model="cardProps.bodyClass" type="text" class="w-full p-2.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm" />
            </div>
            <div class="col-span-1 md:col-span-2">
              <label class="text-xs font-semibold text-gray-500 uppercase tracking-wider block mb-1">Contenu intérieur</label>
              <textarea v-model="cardProps.content" rows="2" class="w-full p-2.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm"></textarea>
            </div>
          </div>
        </Card>

        <!-- Properties Table -->
        <Card title="Propriétés & Configuration">
          <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
              <thead>
                <tr class="border-b border-slate-200 dark:border-slate-700/80">
                  <th class="py-3 px-4 font-semibold text-slate-900 dark:text-white w-1/4">Propriété</th>
                  <th class="py-3 px-4 font-semibold text-slate-900 dark:text-white w-1/5">Type</th>
                  <th class="py-3 px-4 font-semibold text-slate-900 dark:text-white w-1/6">Défaut</th>
                  <th class="py-3 px-4 font-semibold text-slate-900 dark:text-white w-1/12">Requis</th>
                  <th class="py-3 px-4 font-semibold text-slate-900 dark:text-white">Description & Valeurs</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100 dark:divide-slate-800/60">
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">title</td>
                  <td class="py-3 px-4 font-mono text-slate-600 dark:text-slate-400">String</td>
                  <td class="py-3 px-4 font-mono text-slate-500">''</td>
                  <td class="py-3 px-4 text-slate-500">Non</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Le titre principal affiché dans l'en-tête de la carte.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">subtitle</td>
                  <td class="py-3 px-4 font-mono text-slate-600 dark:text-slate-400">String</td>
                  <td class="py-3 px-4 font-mono text-slate-505">''</td>
                  <td class="py-3 px-4 text-slate-500">Non</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Sous-titre affiché sous le titre.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">icon</td>
                  <td class="py-3 px-4 font-mono text-slate-600 dark:text-slate-400">String | Object | Function</td>
                  <td class="py-3 px-4 font-mono text-slate-505">null</td>
                  <td class="py-3 px-4 text-slate-505">Non</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Icône de titre (PrimeIcons string ou composant Heroicons).</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">color</td>
                  <td class="py-3 px-4 font-mono text-slate-600 dark:text-slate-400">String</td>
                  <td class="py-3 px-4 font-mono text-slate-505">''</td>
                  <td class="py-3 px-4 text-slate-505">Non</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Clé de couleur thématique pour l'icône (ex: <code class="font-mono text-xs">'blue'</code>, <code class="font-mono text-xs">'green'</code>, etc.).</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">iconClass</td>
                  <td class="py-3 px-4 font-mono text-slate-600 dark:text-slate-400">String</td>
                  <td class="py-3 px-4 font-mono text-slate-505">''</td>
                  <td class="py-3 px-4 text-slate-505">Non</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Classes CSS additionnelles appliquées à l'icône.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">iconBgClass</td>
                  <td class="py-3 px-4 font-mono text-slate-600 dark:text-slate-400">String</td>
                  <td class="py-3 px-4 font-mono text-slate-505">''</td>
                  <td class="py-3 px-4 text-slate-505">Non</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Classes CSS additionnelles appliquées au badge conteneur de l'icône.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">badge</td>
                  <td class="py-3 px-4 font-mono text-slate-600 dark:text-slate-400">String</td>
                  <td class="py-3 px-4 font-mono text-slate-505">''</td>
                  <td class="py-3 px-4 text-slate-505">Non</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Texte d'un badge à afficher à l'extrémité droite de l'en-tête.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">badgeSeverity</td>
                  <td class="py-3 px-4 font-mono text-slate-600 dark:text-slate-400">String</td>
                  <td class="py-3 px-4 font-mono text-slate-505">'secondary'</td>
                  <td class="py-3 px-4 text-slate-505">Non</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Sévérité visuelle du badge (<code class="font-mono text-xs">'success'</code>, <code class="font-mono text-xs">'info'</code>, <code class="font-mono text-xs">'warning'</code>, <code class="font-mono text-xs">'danger'</code>, <code class="font-mono text-xs">'primary'</code>, <code class="font-mono text-xs">'secondary'</code>).</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">bodyClass</td>
                  <td class="py-3 px-4 font-mono text-slate-600 dark:text-slate-400">String</td>
                  <td class="py-3 px-4 font-mono text-slate-505">''</td>
                  <td class="py-3 px-4 text-slate-505">Non</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Classes CSS additionnelles appliquées au corps intérieur de la carte.</td>
                </tr>
              </tbody>
            </table>
          </div>
          <div class="mt-4 pt-4 border-t border-slate-100 dark:border-slate-800/60 text-xs">
            <span class="font-semibold text-slate-800 dark:text-slate-200">Slots disponibles :</span>
            <ul class="list-disc list-inside mt-2 space-y-1 text-slate-600 dark:text-slate-400">
              <li><code class="font-mono text-primary-600 dark:text-primary-400 font-semibold">header</code> : Permet de remplacer entièrement l'en-tête de la carte.</li>
              <li><code class="font-mono text-primary-600 dark:text-primary-400 font-semibold">header-actions</code> : Permet d'insérer des contrôles ou boutons d'actions à droite de l'en-tête sans écraser le titre et l'icône.</li>
              <li><code class="font-mono text-primary-600 dark:text-primary-400 font-semibold">default</code> : Slot principal pour y déposer le contenu interne de la carte.</li>
            </ul>
          </div>
        </Card>

        <!-- Code Snippet -->
        <Card title="Code d'intégration">
          <div class="relative">
            <pre class="bg-slate-950 text-slate-200 p-5 rounded-2xl overflow-x-auto text-xs leading-relaxed font-mono"><code>{{ cardCode }}</code></pre>
            <button
              @click="copyCode(cardCode)"
              class="absolute top-3 right-3 bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white p-2 rounded-xl text-xs flex items-center gap-1.5 transition-all duration-200 border border-slate-700/50"
            >
              <CheckIcon v-if="copiedText" class="w-4 h-4 text-green-400" />
              <ClipboardIcon v-else class="w-4 h-4" />
              {{ copiedText ? 'Copié !' : 'Copier' }}
            </button>
          </div>
        </Card>
      </div>

      <!-- 3. KPI COMPONENT DOCUMENTATION -->
      <div v-if="activeComponent === 'kpi'" class="space-y-6">
        <div class="card p-6 bg-gradient-to-br from-primary-500/5 to-transparent border border-primary-500/10 rounded-2xl">
          <h2 class="text-2xl font-bold text-gray-900 dark:text-white">Kpi</h2>
          <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
            Composant de boîte de statistique clé avec icône, dégradé dynamique basé sur le thème et description optionnelle.
          </p>
        </div>

        <!-- Live Demo -->
        <Card title="Aperçu Interactif">
          <div class="bg-slate-50 dark:bg-slate-900/40 p-6 rounded-2xl border border-slate-100 dark:border-slate-800/80 mb-6 max-w-sm mx-auto">
            <Kpi
              :label="kpiProps.label"
              :value="kpiProps.value"
              :icon="RocketLaunchIcon"
              :color="kpiProps.color"
              :description="kpiProps.description"
            />
          </div>

          <!-- Controls -->
          <div class="grid grid-cols-1 md:grid-cols-2 gap-6 bg-slate-50/50 dark:bg-slate-800/20 p-5 rounded-2xl border border-slate-100 dark:border-slate-800/40">
            <div class="space-y-4">
              <div>
                <label class="text-xs font-semibold text-gray-500 uppercase tracking-wider block mb-1">Libellé</label>
                <input v-model="kpiProps.label" type="text" class="w-full p-2.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm" />
              </div>
              <div>
                <label class="text-xs font-semibold text-gray-500 uppercase tracking-wider block mb-1">Valeur</label>
                <input v-model="kpiProps.value" type="text" class="w-full p-2.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm" />
              </div>
            </div>
            <div class="space-y-4">
              <div>
                <label class="text-xs font-semibold text-gray-500 uppercase tracking-wider block mb-1">Description explicative</label>
                <input v-model="kpiProps.description" type="text" class="w-full p-2.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm" />
              </div>
              <div>
                <label class="text-xs font-semibold text-gray-500 uppercase tracking-wider block mb-1">Thème de Couleur</label>
                <select v-model="kpiProps.color" class="w-full p-2.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm">
                  <option value="blue">Blue</option>
                  <option value="green">Green</option>
                  <option value="yellow">Yellow</option>
                  <option value="purple">Purple</option>
                  <option value="red">Red</option>
                  <option value="emerald">Emerald</option>
                  <option value="teal">Teal</option>
                  <option value="orange">Orange</option>
                  <option value="pink">Pink</option>
                  <option value="gray">Gray</option>
                </select>
              </div>
            </div>
          </div>
        </Card>

        <!-- Properties Table -->
        <Card title="Propriétés & Configuration">
          <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
              <thead>
                <tr class="border-b border-slate-200 dark:border-slate-700/80">
                  <th class="py-3 px-4 font-semibold text-slate-900 dark:text-white w-1/4">Propriété</th>
                  <th class="py-3 px-4 font-semibold text-slate-900 dark:text-white w-1/5">Type</th>
                  <th class="py-3 px-4 font-semibold text-slate-900 dark:text-white w-1/6">Défaut</th>
                  <th class="py-3 px-4 font-semibold text-slate-900 dark:text-white w-1/12">Requis</th>
                  <th class="py-3 px-4 font-semibold text-slate-900 dark:text-white">Description & Valeurs</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100 dark:divide-slate-800/60">
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">label</td>
                  <td class="py-3 px-4 font-mono text-slate-600 dark:text-slate-400">string</td>
                  <td class="py-3 px-4 font-mono text-slate-505">—</td>
                  <td class="py-3 px-4 text-red-500 font-semibold">Oui</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Le titre de la statistique (affiché en haut, en capitales).</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">value</td>
                  <td class="py-3 px-4 font-mono text-slate-650">string | number</td>
                  <td class="py-3 px-4 font-mono text-slate-505">—</td>
                  <td class="py-3 px-4 text-red-500 font-semibold">Oui</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">La valeur quantitative ou texte principale de la statistique.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">icon</td>
                  <td class="py-3 px-4 font-mono text-slate-650">any</td>
                  <td class="py-3 px-4 font-mono text-slate-505">—</td>
                  <td class="py-3 px-4 text-red-500 font-semibold">Oui</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Le composant d'icône Heroicons à afficher à droite.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">color</td>
                  <td class="py-3 px-4 font-mono text-slate-650">string</td>
                  <td class="py-3 px-4 font-mono text-slate-505">—</td>
                  <td class="py-3 px-4 text-red-500 font-semibold">Oui</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Identifiant de couleur thématique (ex: <code class="font-mono text-xs">blue, green, yellow, purple, red, indigo, gray, emerald, orange, teal, pink</code>).</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">description</td>
                  <td class="py-3 px-4 font-mono text-slate-600 dark:text-slate-400">string</td>
                  <td class="py-3 px-4 font-mono text-slate-500">undefined</td>
                  <td class="py-3 px-4 text-slate-500">Non</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Libellé informatif ou tendance affiché en dessous de la valeur.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">to</td>
                  <td class="py-3 px-4 font-mono text-slate-600 dark:text-slate-400">string | object</td>
                  <td class="py-3 px-4 font-mono text-slate-500">undefined</td>
                  <td class="py-3 px-4 text-slate-500">Non</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Lien Vue Router optionnel transformant le KPI en carte interactive cliquable avec micro-animations.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">loading</td>
                  <td class="py-3 px-4 font-mono text-slate-600 dark:text-slate-400">boolean</td>
                  <td class="py-3 px-4 font-mono text-slate-500">false</td>
                  <td class="py-3 px-4 text-slate-500">Non</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Indique si la valeur est en chargement et affiche un squelette de chargement (SimpleSkeleton).</td>
                </tr>
              </tbody>
            </table>
          </div>
        </Card>

        <!-- Code Snippet -->
        <Card title="Code d'intégration">
          <div class="relative">
            <pre class="bg-slate-950 text-slate-200 p-5 rounded-2xl overflow-x-auto text-xs leading-relaxed font-mono"><code>{{ kpiCode }}</code></pre>
            <button
              @click="copyCode(kpiCode)"
              class="absolute top-3 right-3 bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white p-2 rounded-xl text-xs flex items-center gap-1.5 transition-all duration-200 border border-slate-700/50"
            >
              <CheckIcon v-if="copiedText" class="w-4 h-4 text-green-400" />
              <ClipboardIcon v-else class="w-4 h-4" />
              {{ copiedText ? 'Copié !' : 'Copier' }}
            </button>
          </div>
        </Card>
      </div>

      <!-- 4. QUICK ACTION CARD COMPONENT DOCUMENTATION -->
      <div v-if="activeComponent === 'quick-action'" class="space-y-6">
        <div class="card p-6 bg-gradient-to-br from-primary-500/5 to-transparent border border-primary-500/10 rounded-2xl">
          <h2 class="text-2xl font-bold text-gray-900 dark:text-white">QuickActionCard</h2>
          <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
            Carte de raccourci d'action au design moderne. Toute la surface de la carte est cliquable et un bouton d'action thématique est affiché à droite.
          </p>
        </div>

        <!-- Live Demo -->
        <Card title="Aperçu Interactif">
          <div class="bg-slate-50 dark:bg-slate-900/40 p-6 rounded-2xl border border-slate-100 dark:border-slate-800/80 mb-6 max-w-md mx-auto">
            <QuickActionCard
              :title="qaProps.title"
              :description="qaProps.description"
              :icon="PlusIcon"
              :color="qaProps.color"
              :button-label="qaProps.buttonLabel"
              :to="qaProps.to"
              @action="triggerCopiedNotification"
            />
          </div>

          <!-- Controls -->
          <div class="grid grid-cols-1 md:grid-cols-2 gap-6 bg-slate-50/50 dark:bg-slate-800/20 p-5 rounded-2xl border border-slate-100 dark:border-slate-800/40">
            <div class="space-y-4">
              <div>
                <label class="text-xs font-semibold text-gray-500 uppercase tracking-wider block mb-1">Titre de l'action</label>
                <input v-model="qaProps.title" type="text" class="w-full p-2.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm" />
              </div>
              <div>
                <label class="text-xs font-semibold text-gray-500 uppercase tracking-wider block mb-1">Description</label>
                <input v-model="qaProps.description" type="text" class="w-full p-2.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm" />
              </div>
            </div>
            <div class="space-y-4">
              <div>
                <label class="text-xs font-semibold text-gray-500 uppercase tracking-wider block mb-1">Libellé du bouton</label>
                <input v-model="qaProps.buttonLabel" type="text" class="w-full p-2.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm" />
              </div>
              <div>
                <label class="text-xs font-semibold text-gray-500 uppercase tracking-wider block mb-1">Thème de Couleur</label>
                <select v-model="qaProps.color" class="w-full p-2.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm">
                  <option value="blue">Blue (Primary solid style)</option>
                  <option value="green">Green (Accent border style)</option>
                  <option value="purple">Purple (Accent border style)</option>
                </select>
              </div>
            </div>
          </div>
        </Card>

        <!-- Properties Table -->
        <Card title="Propriétés & Configuration">
          <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
              <thead>
                <tr class="border-b border-slate-200 dark:border-slate-700/80">
                  <th class="py-3 px-4 font-semibold text-slate-900 dark:text-white w-1/4">Propriété</th>
                  <th class="py-3 px-4 font-semibold text-slate-900 dark:text-white w-1/5">Type</th>
                  <th class="py-3 px-4 font-semibold text-slate-900 dark:text-white w-1/6">Défaut</th>
                  <th class="py-3 px-4 font-semibold text-slate-900 dark:text-white w-1/12">Requis</th>
                  <th class="py-3 px-4 font-semibold text-slate-900 dark:text-white">Description & Valeurs</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100 dark:divide-slate-800/60">
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">title</td>
                  <td class="py-3 px-4 font-mono text-slate-650">string</td>
                  <td class="py-3 px-4 font-mono text-slate-505">—</td>
                  <td class="py-3 px-4 text-red-500 font-semibold">Oui</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Le titre principal de la carte d'action.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">description</td>
                  <td class="py-3 px-4 font-mono text-slate-650">string</td>
                  <td class="py-3 px-4 font-mono text-slate-505">—</td>
                  <td class="py-3 px-4 text-red-500 font-semibold">Oui</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Courte description décrivant l'action.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">icon</td>
                  <td class="py-3 px-4 font-mono text-slate-650">any</td>
                  <td class="py-3 px-4 font-mono text-slate-505">—</td>
                  <td class="py-3 px-4 text-red-500 font-semibold">Oui</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Composant d'icône Heroicons affiché dans le badge de gauche.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">color</td>
                  <td class="py-3 px-4 font-mono text-slate-650">'blue' | 'green' | 'purple' | string</td>
                  <td class="py-3 px-4 font-mono text-slate-505">—</td>
                  <td class="py-3 px-4 text-red-500 font-semibold">Oui</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Choix de la couleur pour l'icône et le style du bouton (<code class="font-mono text-xs">'blue'</code>, <code class="font-mono text-xs">'green'</code>, <code class="font-mono text-xs">'purple'</code>).</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">buttonLabel</td>
                  <td class="py-3 px-4 font-mono text-slate-650">string</td>
                  <td class="py-3 px-4 font-mono text-slate-505">—</td>
                  <td class="py-3 px-4 text-red-500 font-semibold">Oui</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Le libellé affiché sur le bouton à droite.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">to</td>
                  <td class="py-3 px-4 font-mono text-slate-650">string | object</td>
                  <td class="py-3 px-4 font-mono text-slate-500">undefined</td>
                  <td class="py-3 px-4 text-slate-505">Non</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Route ou URL de redirection. Si présent, le composant utilise un <code class="font-mono text-xs">&lt;router-link&gt;</code>. Sinon, c'est une div cliquable émettant l'événement <code class="font-mono text-xs">action</code>.</td>
                </tr>
              </tbody>
            </table>
          </div>
          <div class="mt-4 pt-4 border-t border-slate-100 dark:border-slate-800/60 text-xs">
            <span class="font-semibold text-slate-800 dark:text-slate-200">Événements émis :</span>
            <ul class="list-disc list-inside mt-2 space-y-1 text-slate-600 dark:text-slate-400">
              <li><code class="font-mono text-primary-600 dark:text-primary-400 font-semibold">@action</code> : Déclenché lors du clic sur la carte, uniquement si la propriété <code class="font-mono text-xs">to</code> n'est pas fournie.</li>
            </ul>
          </div>
        </Card>

        <!-- Code Snippet -->
        <Card title="Code d'intégration">
          <div class="relative">
            <pre class="bg-slate-950 text-slate-200 p-5 rounded-2xl overflow-x-auto text-xs leading-relaxed font-mono"><code>{{ qaCode }}</code></pre>
            <button
              @click="copyCode(qaCode)"
              class="absolute top-3 right-3 bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white p-2 rounded-xl text-xs flex items-center gap-1.5 transition-all duration-200 border border-slate-700/50"
            >
              <CheckIcon v-if="copiedText" class="w-4 h-4 text-green-400" />
              <ClipboardIcon v-else class="w-4 h-4" />
              {{ copiedText ? 'Copié !' : 'Copier' }}
            </button>
          </div>
        </Card>
      </div>

      <!-- 5. ACTION BUTTON VERTICAL COMPONENT DOCUMENTATION -->
      <div v-if="activeComponent === 'action-btn'" class="space-y-6">
        <div class="card p-6 bg-gradient-to-br from-primary-500/5 to-transparent border border-primary-500/10 rounded-2xl">
          <h2 class="text-2xl font-bold text-gray-900 dark:text-white">ActionButtonVertical</h2>
          <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
            Bouton d'action vertical compact (icône en haut, label en bas) très utilisé dans les en-têtes de page ou les barres d'actions rapides.
          </p>
        </div>

        <!-- Live Demo -->
        <Card title="Aperçu Interactif">
          <div class="bg-slate-50 dark:bg-slate-900/40 p-6 rounded-2xl border border-slate-100 dark:border-slate-800/80 mb-6 flex justify-center">
            <ActionButtonVertical
              :label="abvProps.label"
              :icon="DocumentTextIcon"
              :severity="abvProps.severity"
              :disabled="abvProps.disabled"
              @click="triggerCopiedNotification"
            />
          </div>

          <!-- Controls -->
          <div class="grid grid-cols-1 md:grid-cols-2 gap-6 bg-slate-50/50 dark:bg-slate-800/20 p-5 rounded-2xl border border-slate-100 dark:border-slate-800/40">
            <div class="space-y-4">
              <div>
                <label class="text-xs font-semibold text-gray-500 uppercase tracking-wider block mb-1">Libellé</label>
                <input v-model="abvProps.label" type="text" class="w-full p-2.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm" />
              </div>
              <div class="flex items-center gap-4 pt-4">
                <label class="flex items-center gap-2 text-sm font-semibold text-gray-700 dark:text-gray-300 cursor-pointer">
                  <input v-model="abvProps.disabled" type="checkbox" class="w-4 h-4 rounded text-primary-500 focus:ring-primary-500" />
                  Désactivé (disabled)
                </label>
              </div>
            </div>
            <div>
              <label class="text-xs font-semibold text-gray-500 uppercase tracking-wider block mb-1">Sévérité (Style)</label>
              <select v-model="abvProps.severity" class="w-full p-2.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm">
                <option value="primary">Primary (Orange)</option>
                <option value="secondary">Secondary (Gray)</option>
                <option value="success">Success (Emerald)</option>
                <option value="info">Info (Blue)</option>
                <option value="warning">Warning (Amber)</option>
                <option value="help">Help (Purple)</option>
                <option value="danger">Danger (Red)</option>
              </select>
            </div>
          </div>
        </Card>

        <!-- Properties Table -->
        <Card title="Propriétés & Configuration">
          <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
              <thead>
                <tr class="border-b border-slate-200 dark:border-slate-700/80">
                  <th class="py-3 px-4 font-semibold text-slate-900 dark:text-white w-1/4">Propriété</th>
                  <th class="py-3 px-4 font-semibold text-slate-900 dark:text-white w-1/5">Type</th>
                  <th class="py-3 px-4 font-semibold text-slate-900 dark:text-white w-1/6">Défaut</th>
                  <th class="py-3 px-4 font-semibold text-slate-900 dark:text-white w-1/12">Requis</th>
                  <th class="py-3 px-4 font-semibold text-slate-900 dark:text-white">Description & Valeurs</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100 dark:divide-slate-800/60">
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">label</td>
                  <td class="py-3 px-4 font-mono text-slate-650">string</td>
                  <td class="py-3 px-4 font-mono text-slate-505">—</td>
                  <td class="py-3 px-4 text-red-500 font-semibold">Oui</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Le libellé de texte affiché sous l'icône.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">icon</td>
                  <td class="py-3 px-4 font-mono text-slate-650">any</td>
                  <td class="py-3 px-4 font-mono text-slate-505">—</td>
                  <td class="py-3 px-4 text-red-500 font-semibold">Oui</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Le composant d'icône Heroicons affiché en haut.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">to</td>
                  <td class="py-3 px-4 font-mono text-slate-650">string | object</td>
                  <td class="py-3 px-4 font-mono text-slate-500">undefined</td>
                  <td class="py-3 px-4 text-slate-505">Non</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Route ou URL de redirection. Si présent, le composant utilise un <code class="font-mono text-xs">&lt;router-link&gt;</code>, sinon un bouton standard.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">severity</td>
                  <td class="py-3 px-4 font-mono text-slate-650">'primary' | 'secondary' | 'success' | 'info' | 'warning' | 'help' | 'danger'</td>
                  <td class="py-3 px-4 font-mono text-slate-505">'secondary'</td>
                  <td class="py-3 px-4 text-slate-505">Non</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Style visuel et palette de couleur du bouton.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">disabled</td>
                  <td class="py-3 px-4 font-mono text-slate-650">boolean</td>
                  <td class="py-3 px-4 font-mono text-slate-500">false</td>
                  <td class="py-3 px-4 text-slate-505">Non</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Indique si le bouton doit être désactivé (bloque le clic et applique une transparence).</td>
                </tr>
              </tbody>
            </table>
          </div>
          <div class="mt-4 pt-4 border-t border-slate-100 dark:border-slate-800/60 text-xs">
            <span class="font-semibold text-slate-800 dark:text-slate-200">Événements émis :</span>
            <ul class="list-disc list-inside mt-2 space-y-1 text-slate-600 dark:text-slate-400">
              <li><code class="font-mono text-primary-600 dark:text-primary-400 font-semibold">@click</code> : Déclenché lors du clic sur le bouton, uniquement s'il n'est pas désactivé.</li>
            </ul>
          </div>
        </Card>

        <!-- Code Snippet -->
        <Card title="Code d'intégration">
          <div class="relative">
            <pre class="bg-slate-950 text-slate-200 p-5 rounded-2xl overflow-x-auto text-xs leading-relaxed font-mono"><code>{{ abvCode }}</code></pre>
            <button
              @click="copyCode(abvCode)"
              class="absolute top-3 right-3 bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white p-2 rounded-xl text-xs flex items-center gap-1.5 transition-all duration-200 border border-slate-700/50"
            >
              <CheckIcon v-if="copiedText" class="w-4 h-4 text-green-400" />
              <ClipboardIcon v-else class="w-4 h-4" />
              {{ copiedText ? 'Copié !' : 'Copier' }}
            </button>
          </div>
        </Card>
      </div>

      <!-- 6. ALERT COMPONENT DOCUMENTATION -->
      <div v-if="activeComponent === 'alert'" class="space-y-6">
        <div class="card p-6 bg-gradient-to-br from-primary-500/5 to-transparent border border-primary-500/10 rounded-2xl">
          <h2 class="text-2xl font-bold text-gray-900 dark:text-white">Alert</h2>
          <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
            Enveloppe d'alerte ou message d'information avec choix de sévérité, icônes automatiques et possibilité de fermeture.
          </p>
        </div>

        <!-- Live Demo -->
        <Card title="Aperçu Interactif">
          <div class="bg-slate-50 dark:bg-slate-900/40 p-6 rounded-2xl border border-slate-100 dark:border-slate-800/80 mb-6">
            <Alert
              :severity="alertProps.severity"
              :message="alertProps.message"
              :closable="alertProps.closable"
            />
          </div>

          <!-- Controls -->
          <div class="grid grid-cols-1 md:grid-cols-2 gap-6 bg-slate-50/50 dark:bg-slate-800/20 p-5 rounded-2xl border border-slate-100 dark:border-slate-800/40">
            <div class="space-y-4">
              <div>
                <label class="text-xs font-semibold text-gray-500 uppercase tracking-wider block mb-1">Message</label>
                <input v-model="alertProps.message" type="text" class="w-full p-2.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm" />
              </div>
              <div class="flex items-center gap-4 pt-4">
                <label class="flex items-center gap-2 text-sm font-semibold text-gray-700 dark:text-gray-300 cursor-pointer">
                  <input v-model="alertProps.closable" type="checkbox" class="w-4 h-4 rounded text-primary-500 focus:ring-primary-500" />
                  Fermable (closable)
                </label>
              </div>
            </div>
            <div>
              <label class="text-xs font-semibold text-gray-500 uppercase tracking-wider block mb-1">Sévérité</label>
              <select v-model="alertProps.severity" class="w-full p-2.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm">
                <option value="info">Info</option>
                <option value="success">Success</option>
                <option value="warning">Warning</option>
                <option value="error">Error</option>
              </select>
            </div>
          </div>
        </Card>

        <!-- Properties Table -->
        <Card title="Propriétés & Configuration">
          <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
              <thead>
                <tr class="border-b border-slate-200 dark:border-slate-700/80">
                  <th class="py-3 px-4 font-semibold text-slate-900 dark:text-white w-1/4">Propriété</th>
                  <th class="py-3 px-4 font-semibold text-slate-900 dark:text-white w-1/5">Type</th>
                  <th class="py-3 px-4 font-semibold text-slate-900 dark:text-white w-1/6">Défaut</th>
                  <th class="py-3 px-4 font-semibold text-slate-900 dark:text-white w-1/12">Requis</th>
                  <th class="py-3 px-4 font-semibold text-slate-900 dark:text-white">Description & Valeurs</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100 dark:divide-slate-800/60">
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">severity</td>
                  <td class="py-3 px-4 font-mono text-slate-650">String</td>
                  <td class="py-3 px-4 font-mono text-slate-505">'info'</td>
                  <td class="py-3 px-4 text-slate-505">Non</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Sévérité du message. Valeurs possibles: <code class="font-mono text-xs">'info'</code>, <code class="font-mono text-xs">'success'</code>, <code class="font-mono text-xs">'warning'</code>, <code class="font-mono text-xs">'error'</code>.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">icon</td>
                  <td class="py-3 px-4 font-mono text-slate-650">String</td>
                  <td class="py-3 px-4 font-mono text-slate-500">null</td>
                  <td class="py-3 px-4 text-slate-505">Non</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Classe PrimeIcons personnalisée (ex: <code class="font-mono text-xs">'pi pi-exclamation-circle'</code>) permettant d'écraser l'icône automatiquement calculée selon la sévérité.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">message</td>
                  <td class="py-3 px-4 font-mono text-slate-650">String</td>
                  <td class="py-3 px-4 font-mono text-slate-500">null</td>
                  <td class="py-3 px-4 text-slate-505">Non</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Le texte du message à afficher (ignoré si le slot par défaut est fourni).</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">closable</td>
                  <td class="py-3 px-4 font-mono text-slate-650">Boolean</td>
                  <td class="py-3 px-4 font-mono text-slate-505">true</td>
                  <td class="py-3 px-4 text-slate-505">Non</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Indique si le message peut être fermé à l'aide d'un bouton de fermeture.</td>
                </tr>
              </tbody>
            </table>
          </div>
          <div class="mt-4 pt-4 border-t border-slate-100 dark:border-slate-800/60 text-xs">
            <span class="font-semibold text-slate-800 dark:text-slate-200">Slots disponibles :</span>
            <ul class="list-disc list-inside mt-2 space-y-1 text-slate-600 dark:text-slate-400">
              <li><code class="font-mono text-primary-600 dark:text-primary-400 font-semibold">default</code> : Permet de définir un contenu HTML complexe à l'intérieur du message à la place de la prop <code class="font-mono text-xs">message</code>.</li>
            </ul>
          </div>
        </Card>

        <!-- Code Snippet -->
        <Card title="Code d'intégration">
          <div class="relative">
            <pre class="bg-slate-950 text-slate-200 p-5 rounded-2xl overflow-x-auto text-xs leading-relaxed font-mono"><code>{{ alertCode }}</code></pre>
            <button
              @click="copyCode(alertCode)"
              class="absolute top-3 right-3 bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white p-2 rounded-xl text-xs flex items-center gap-1.5 transition-all duration-200 border border-slate-700/50"
            >
              <CheckIcon v-if="copiedText" class="w-4 h-4 text-green-400" />
              <ClipboardIcon v-else class="w-4 h-4" />
              {{ copiedText ? 'Copié !' : 'Copier' }}
            </button>
          </div>
        </Card>
      </div>

      <!-- 6b. EMPTYSTATE DOCUMENTATION -->
      <div v-if="activeComponent === 'empty-state'" class="space-y-6">
        <div class="card p-6 bg-gradient-to-br from-primary-500/5 to-transparent border border-primary-500/10 rounded-2xl">
          <h2 class="text-2xl font-bold text-gray-900 dark:text-white">EmptyState</h2>
          <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
            Composant harmonisé pour signaler l'absence de données (périodes, offres, documents, résultats) avec icône centrée, typographie soignée et bouton d'action optionnel.
          </p>
        </div>

        <!-- Live Demo -->
        <Card title="Aperçu Interactif">
          <div class="bg-slate-50 dark:bg-slate-900/40 p-6 rounded-2xl border border-slate-100 dark:border-slate-800/80 mb-6">
            <EmptyState
              :title="emptyStateProps.title"
              :description="emptyStateProps.description"
              :icon="emptyStateProps.icon"
              :color="emptyStateProps.color"
              :compact="emptyStateProps.compact"
              :action-label="emptyStateProps.actionLabel"
              :action-icon="emptyStateProps.actionIcon"
              @action="logButtonAction('Clic sur le bouton d\'action EmptyState')"
            />
          </div>

          <!-- Controls -->
          <div class="grid grid-cols-1 md:grid-cols-2 gap-6 bg-slate-50/50 dark:bg-slate-800/20 p-5 rounded-2xl border border-slate-100 dark:border-slate-800/40 text-xs">
            <div class="space-y-4">
              <div>
                <label class="text-xs font-semibold text-gray-500 uppercase tracking-wider block mb-1">Titre (title)</label>
                <input v-model="emptyStateProps.title" type="text" class="w-full p-2.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm" />
              </div>
              <div>
                <label class="text-xs font-semibold text-gray-500 uppercase tracking-wider block mb-1">Description</label>
                <input v-model="emptyStateProps.description" type="text" class="w-full p-2.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm" />
              </div>
              <div>
                <label class="text-xs font-semibold text-gray-500 uppercase tracking-wider block mb-1">Icône (PrimeIcons)</label>
                <input v-model="emptyStateProps.icon" type="text" class="w-full p-2.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm font-mono" />
              </div>
            </div>

            <div class="space-y-4">
              <div>
                <label class="text-xs font-semibold text-gray-500 uppercase tracking-wider block mb-1">Thème Couleur (color)</label>
                <select v-model="emptyStateProps.color" class="w-full p-2.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm">
                  <option value="gray">Gray / Slate (Défaut)</option>
                  <option value="violet">Violet</option>
                  <option value="emerald">Emerald</option>
                  <option value="amber">Amber</option>
                  <option value="blue">Blue</option>
                  <option value="indigo">Indigo</option>
                  <option value="rose">Rose</option>
                </select>
              </div>

              <div>
                <label class="text-xs font-semibold text-gray-500 uppercase tracking-wider block mb-1">Texte du bouton d'action (actionLabel)</label>
                <input v-model="emptyStateProps.actionLabel" type="text" class="w-full p-2.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm" />
              </div>

              <div class="flex items-center gap-4 pt-2">
                <label class="flex items-center gap-2 text-sm font-semibold text-gray-700 dark:text-gray-300 cursor-pointer">
                  <input v-model="emptyStateProps.compact" type="checkbox" class="w-4 h-4 rounded text-primary-500 focus:ring-primary-500" />
                  Mode Compact (compact)
                </label>
              </div>
            </div>
          </div>
        </Card>

        <!-- Properties Table -->
        <Card title="Propriétés & Configuration">
          <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
              <thead>
                <tr class="border-b border-slate-200 dark:border-slate-700/80">
                  <th class="py-3 px-4 font-semibold text-slate-900 dark:text-white w-1/4">Propriété</th>
                  <th class="py-3 px-4 font-semibold text-slate-900 dark:text-white w-1/5">Type</th>
                  <th class="py-3 px-4 font-semibold text-slate-900 dark:text-white w-1/6">Défaut</th>
                  <th class="py-3 px-4 font-semibold text-slate-900 dark:text-white w-1/12">Requis</th>
                  <th class="py-3 px-4 font-semibold text-slate-900 dark:text-white">Description & Valeurs</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100 dark:divide-slate-800/60">
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">title</td>
                  <td class="py-3 px-4 font-mono text-slate-650">String</td>
                  <td class="py-3 px-4 font-mono text-slate-500">'Aucune donnée disponible'</td>
                  <td class="py-3 px-4 text-slate-505">Non</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Titre principal indiquant l'état vide.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">description</td>
                  <td class="py-3 px-4 font-mono text-slate-650">String</td>
                  <td class="py-3 px-4 font-mono text-slate-500">''</td>
                  <td class="py-3 px-4 text-slate-505">Non</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Explication complémentaire. Peut aussi être passée via le slot par défaut.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">icon</td>
                  <td class="py-3 px-4 font-mono text-slate-650">String | Component</td>
                  <td class="py-3 px-4 font-mono text-slate-500">'pi pi-inbox'</td>
                  <td class="py-3 px-4 text-slate-505">Non</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Icône PrimeVue (ex: <code class="font-mono text-xs">'pi pi-calendar-times'</code>) ou composant Heroicon.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">color</td>
                  <td class="py-3 px-4 font-mono text-slate-650">String</td>
                  <td class="py-3 px-4 font-mono text-slate-500">'gray'</td>
                  <td class="py-3 px-4 text-slate-505">Non</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Variante de couleur (<code class="font-mono text-xs">'gray'</code>, <code class="font-mono text-xs">'violet'</code>, <code class="font-mono text-xs">'emerald'</code>, <code class="font-mono text-xs">'amber'</code>, <code class="font-mono text-xs">'blue'</code>, <code class="font-mono text-xs">'indigo'</code>, <code class="font-mono text-xs">'rose'</code>).</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">compact</td>
                  <td class="py-3 px-4 font-mono text-slate-650">Boolean</td>
                  <td class="py-3 px-4 font-mono text-slate-500">false</td>
                  <td class="py-3 px-4 text-slate-505">Non</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Réduit le padding interne et les dimensions de l'icône pour s'intégrer dans des sous-cartes.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">actionLabel</td>
                  <td class="py-3 px-4 font-mono text-slate-650">String</td>
                  <td class="py-3 px-4 font-mono text-slate-500">''</td>
                  <td class="py-3 px-4 text-slate-505">Non</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Libellé du bouton d'action affiché. Émet un événement <code class="font-mono text-xs">@action</code>.</td>
                </tr>
              </tbody>
            </table>
          </div>
        </Card>

        <!-- Code Snippet -->
        <Card title="Code d'intégration">
          <div class="relative">
            <pre class="bg-slate-950 text-slate-200 p-5 rounded-2xl overflow-x-auto text-xs leading-relaxed font-mono"><code>{{ emptyStateCode }}</code></pre>
            <button
              @click="copyCode(emptyStateCode)"
              class="absolute top-3 right-3 bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white p-2 rounded-xl text-xs flex items-center gap-1.5 transition-all duration-200 border border-slate-700/50"
            >
              <CheckIcon v-if="copiedText" class="w-4 h-4 text-green-400" />
              <ClipboardIcon v-else class="w-4 h-4" />
              {{ copiedText ? 'Copié !' : 'Copier' }}
            </button>
          </div>
        </Card>
      </div>

      <!-- 6c. LOADERS & SKELETONS DOCUMENTATION -->
      <div v-if="activeComponent === 'loaders'" class="space-y-6">
        <div class="card p-6 bg-gradient-to-br from-primary-500/5 to-transparent border border-primary-500/10 rounded-2xl">
          <h2 class="text-2xl font-bold text-gray-900 dark:text-white">Loaders & Squelettes de Chargement</h2>
          <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
            Système normalisé pour gérer les temps d'attente utilisateur sans provoquer de décalage de mise en page (Cumulative Layout Shift) et avec une vitesse perçue optimale.
          </p>
        </div>

        <!-- Guide des règles -->
        <Card title="Règles d'Usage et Bonnes Pratiques">
          <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
            <div class="p-4 rounded-xl border border-blue-200 bg-blue-50/60 dark:bg-blue-900/20 dark:border-blue-800 space-y-2">
              <div class="font-bold text-blue-900 dark:text-blue-300 flex items-center gap-1.5 text-sm">
                <i class="pi pi-bars text-blue-600" />
                ListSkeleton & SimpleSkeleton
              </div>
              <p class="text-blue-800/80 dark:text-blue-300/80 leading-relaxed">
                <strong>Pour les données de consultation :</strong> listes, tableaux, grilles de cartes, fiches et sélecteurs.<br>
                Ils réservent l'empreinte visuelle exacte du contenu, évitent les sauts d'écran brutaux et diminuent le temps d'attente perçu de 25%.
              </p>
            </div>
            <div class="p-4 rounded-xl border border-purple-200 bg-purple-50/60 dark:bg-purple-900/20 dark:border-purple-800 space-y-2">
              <div class="font-bold text-purple-900 dark:text-purple-300 flex items-center gap-1.5 text-sm">
                <i class="pi pi-spin pi-spinner text-purple-600" />
                GlobalLoader
              </div>
              <p class="text-purple-800/80 dark:text-purple-300/80 leading-relaxed">
                <strong>Pour les opérations bloquantes :</strong> synchronisation Apogée, exports lourds PDF/Excel, initialisation pleine page ou session.<br>
                Fournit un feedback explicite centré avec indicateur d'action en cours.
              </p>
            </div>
          </div>
          <div class="mt-4 p-3 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800 rounded-xl text-xs text-amber-800 dark:text-amber-300 flex items-center gap-2">
            <i class="pi pi-exclamation-triangle flex-shrink-0" />
            <span><strong>Règle stricte :</strong> Ne jamais coder de spinner CSS personnalisé ad-hoc (<code class="font-mono bg-amber-100 dark:bg-amber-800/40 px-1 py-0.5 rounded">animate-spin</code>) dans les vues. Toujours exploiter les composants partagés.</span>
          </div>
        </Card>

        <!-- Live Demo -->
        <Card title="Aperçu Interactif">
          <!-- Switcher -->
          <div class="flex items-center gap-2 mb-6 p-1 bg-slate-100 dark:bg-slate-800 rounded-xl max-w-md">
            <button
              type="button"
              @click="loaderType = 'list'"
              :class="['flex-1 py-1.5 px-3 rounded-lg text-xs font-semibold transition-all cursor-pointer', loaderType === 'list' ? 'bg-white dark:bg-slate-700 text-primary-600 shadow-xs' : 'text-gray-600 dark:text-gray-400']"
            >
              ListSkeleton
            </button>
            <button
              type="button"
              @click="loaderType = 'simple'"
              :class="['flex-1 py-1.5 px-3 rounded-lg text-xs font-semibold transition-all cursor-pointer', loaderType === 'simple' ? 'bg-white dark:bg-slate-700 text-primary-600 shadow-xs' : 'text-gray-600 dark:text-gray-400']"
            >
              SimpleSkeleton
            </button>
            <button
              type="button"
              @click="loaderType = 'global'"
              :class="['flex-1 py-1.5 px-3 rounded-lg text-xs font-semibold transition-all cursor-pointer', loaderType === 'global' ? 'bg-white dark:bg-slate-700 text-primary-600 shadow-xs' : 'text-gray-600 dark:text-gray-400']"
            >
              GlobalLoader
            </button>
          </div>

          <div class="bg-slate-50 dark:bg-slate-900/40 p-6 rounded-2xl border border-slate-100 dark:border-slate-800/80 mb-6 min-h-[140px] flex items-center justify-center">
            <ListSkeleton v-if="loaderType === 'list'" :width="skeletonWidth" class="w-full" />
            <SimpleSkeleton v-else-if="loaderType === 'simple'" :width="skeletonWidth" class="w-full" />
            <div v-else class="h-32 flex items-center justify-center w-full">
              <GlobalLoader />
            </div>
          </div>

          <!-- Controls for Skeletons -->
          <div v-if="loaderType !== 'global'" class="bg-slate-50/50 dark:bg-slate-800/20 p-5 rounded-2xl border border-slate-100 dark:border-slate-800/40 text-xs">
            <div>
              <label class="text-xs font-semibold text-gray-500 uppercase tracking-wider block mb-1">Largeur (width)</label>
              <input v-model="skeletonWidth" type="text" class="w-full md:w-64 p-2.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm font-mono" placeholder="100%, 300px, 50%..." />
            </div>
          </div>
        </Card>

        <!-- Code Snippet -->
        <Card title="Code d'intégration">
          <div class="relative">
            <pre class="bg-slate-950 text-slate-200 p-5 rounded-2xl overflow-x-auto text-xs leading-relaxed font-mono"><code>{{ loaderCode }}</code></pre>
            <button
              @click="copyCode(loaderCode)"
              class="absolute top-3 right-3 bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white p-2 rounded-xl text-xs flex items-center gap-1.5 transition-all duration-200 border border-slate-700/50"
            >
              <CheckIcon v-if="copiedText" class="w-4 h-4 text-green-400" />
              <ClipboardIcon v-else class="w-4 h-4" />
              {{ copiedText ? 'Copié !' : 'Copier' }}
            </button>
          </div>
        </Card>
      </div>

      <!-- 7. BOUTONS ACTIONS DOCUMENTATION -->
      <div v-if="activeComponent === 'buttons'" class="space-y-6">
        <div class="card p-6 bg-gradient-to-br from-primary-500/5 to-transparent border border-primary-500/10 rounded-2xl">
          <h2 class="text-2xl font-bold text-gray-900 dark:text-white">Boutons d'Actions standards (CRUD)</h2>
          <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
            Une suite de boutons d'actions normalisés (Suppression, Édition, Enregistrement, Info, Duplication) avec infobulles, dialogues de confirmation intégrés et styles homogènes.
          </p>
        </div>

        <!-- Live Demo -->
        <Card title="Aperçu Interactif">
          <div class="bg-slate-50 dark:bg-slate-900/40 p-6 rounded-2xl border border-slate-100 dark:border-slate-800/80 mb-6 flex flex-wrap gap-4 items-center justify-center">
            <ButtonDelete
              :tooltip="buttonTooltip"
              :label="buttonLabel"
              @confirm-delete="logButtonAction('Suppression')"
            />
            <ButtonEdit
              :tooltip="'Modifier l\'élément'"
              @click="logButtonAction('Édition')"
            />
            <ButtonSave
              :tooltip="'Enregistrer les modifications'"
              @confirm-save="logButtonAction('Enregistrement')"
            />
            <ButtonInfo
              :tooltip="'Plus d\'informations'"
              @click="logButtonAction('Info')"
            />
            <ButtonDuplicate
              :tooltip="'Dupliquer l\'élément'"
              @confirm-duplicate="logButtonAction('Duplication')"
            />
          </div>

          <div v-if="lastActionLog" class="p-3 bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 rounded-xl text-xs text-center border border-slate-200/50 dark:border-slate-700/50 mb-6 font-mono">
            {{ lastActionLog }}
          </div>

          <!-- Controls -->
          <div class="grid grid-cols-1 md:grid-cols-2 gap-6 bg-slate-50/50 dark:bg-slate-800/20 p-5 rounded-2xl border border-slate-100 dark:border-slate-800/40">
            <div>
              <label class="text-xs font-semibold text-gray-500 uppercase tracking-wider block mb-1">Infobulle (Tooltip) du bouton Delete</label>
              <input v-model="buttonTooltip" type="text" class="w-full p-2.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm" />
            </div>
            <div>
              <label class="text-xs font-semibold text-gray-500 uppercase tracking-wider block mb-1">Libellé (Label) du bouton Delete</label>
              <input v-model="buttonLabel" type="text" class="w-full p-2.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm" />
            </div>
          </div>
        </Card>

        <!-- Properties Table -->
        <Card title="Propriétés des Boutons CRUD">
          <div class="space-y-6">
            <div>
              <h3 class="font-semibold text-slate-800 dark:text-slate-200 mb-2 font-mono text-xs">&lt;ButtonDelete&gt;</h3>
              <table class="w-full text-left border-collapse text-xs mb-2">
                <thead>
                  <tr class="border-b border-slate-200 dark:border-slate-700/80">
                    <th class="py-2 px-3 font-semibold text-slate-900 dark:text-white w-1/4">Propriété</th>
                    <th class="py-2 px-3 font-semibold text-slate-900 dark:text-white w-1/5">Type</th>
                    <th class="py-2 px-3 font-semibold text-slate-900 dark:text-white w-1/6">Défaut</th>
                    <th class="py-2 px-3 font-semibold text-slate-900 dark:text-white w-1/12">Requis</th>
                    <th class="py-2 px-3 font-semibold text-slate-900 dark:text-white">Description</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800/60">
                  <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                    <td class="py-2 px-3 font-mono text-primary-600 dark:text-primary-400 font-semibold">tooltip</td>
                    <td class="py-2 px-3 font-mono text-slate-655">String</td>
                    <td class="py-2 px-3 font-mono text-slate-500">—</td>
                    <td class="py-2 px-3 text-red-500 font-semibold">Oui</td>
                    <td class="py-2 px-3 text-slate-600 dark:text-slate-400">Texte de l'infobulle affiché au survol.</td>
                  </tr>
                  <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                    <td class="py-2 px-3 font-mono text-primary-600 dark:text-primary-400 font-semibold">label</td>
                    <td class="py-2 px-3 font-mono text-slate-655">String</td>
                    <td class="py-2 px-3 font-mono text-slate-500">''</td>
                    <td class="py-2 px-3 text-slate-505">Non</td>
                    <td class="py-2 px-3 text-slate-600 dark:text-slate-400">Libellé textuel optionnel affiché à côté de l'icône de corbeille.</td>
                  </tr>
                </tbody>
              </table>
              <p class="text-[10px] text-slate-500"><span class="font-semibold text-slate-700 dark:text-slate-350">Événement émis :</span> <code class="font-mono text-primary-600 dark:text-primary-400 font-semibold">@confirm-delete</code> déclenché après confirmation de la boîte de dialogue.</p>
            </div>

            <div class="border-t border-slate-100 dark:border-slate-800/60 pt-4">
              <h3 class="font-semibold text-slate-800 dark:text-slate-200 mb-2 font-mono text-xs">&lt;ButtonEdit&gt;</h3>
              <table class="w-full text-left border-collapse text-xs mb-2">
                <thead>
                  <tr class="border-b border-slate-200 dark:border-slate-700/80">
                    <th class="py-2 px-3 font-semibold text-slate-900 dark:text-white w-1/4">Propriété</th>
                    <th class="py-2 px-3 font-semibold text-slate-900 dark:text-white w-1/5">Type</th>
                    <th class="py-2 px-3 font-semibold text-slate-900 dark:text-white w-1/6">Défaut</th>
                    <th class="py-2 px-3 font-semibold text-slate-900 dark:text-white w-1/12">Requis</th>
                    <th class="py-2 px-3 font-semibold text-slate-900 dark:text-white">Description</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800/60">
                  <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                    <td class="py-2 px-3 font-mono text-primary-600 dark:text-primary-400 font-semibold">tooltip</td>
                    <td class="py-2 px-3 font-mono text-slate-655">String</td>
                    <td class="py-2 px-3 font-mono text-slate-500">—</td>
                    <td class="py-2 px-3 text-red-500 font-semibold">Oui</td>
                    <td class="py-2 px-3 text-slate-600 dark:text-slate-400">Texte de l'infobulle affiché au survol.</td>
                  </tr>
                </tbody>
              </table>
            </div>

            <div class="border-t border-slate-100 dark:border-slate-800/60 pt-4">
              <h3 class="font-semibold text-slate-800 dark:text-slate-200 mb-2 font-mono text-xs">&lt;ButtonSave&gt;</h3>
              <table class="w-full text-left border-collapse text-xs mb-2">
                <thead>
                  <tr class="border-b border-slate-200 dark:border-slate-700/80">
                    <th class="py-2 px-3 font-semibold text-slate-900 dark:text-white w-1/4">Propriété</th>
                    <th class="py-2 px-3 font-semibold text-slate-900 dark:text-white w-1/5">Type</th>
                    <th class="py-2 px-3 font-semibold text-slate-900 dark:text-white w-1/6">Défaut</th>
                    <th class="py-2 px-3 font-semibold text-slate-900 dark:text-white w-1/12">Requis</th>
                    <th class="py-2 px-3 font-semibold text-slate-900 dark:text-white">Description</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800/60">
                  <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                    <td class="py-2 px-3 font-mono text-primary-600 dark:text-primary-400 font-semibold">tooltip</td>
                    <td class="py-2 px-3 font-mono text-slate-655">String</td>
                    <td class="py-2 px-3 font-mono text-slate-500">—</td>
                    <td class="py-2 px-3 text-red-500 font-semibold">Oui</td>
                    <td class="py-2 px-3 text-slate-600 dark:text-slate-400">Texte de l'infobulle affiché au survol.</td>
                  </tr>
                </tbody>
              </table>
              <p class="text-[10px] text-slate-500"><span class="font-semibold text-slate-700 dark:text-slate-350">Événement émis :</span> <code class="font-mono text-primary-600 dark:text-primary-400 font-semibold">@confirm-save</code> déclenché après confirmation de la boîte de dialogue.</p>
            </div>

            <div class="border-t border-slate-100 dark:border-slate-800/60 pt-4">
              <h3 class="font-semibold text-slate-800 dark:text-slate-200 mb-2 font-mono text-xs">&lt;ButtonInfo&gt;</h3>
              <table class="w-full text-left border-collapse text-xs mb-2">
                <thead>
                  <tr class="border-b border-slate-200 dark:border-slate-700/80">
                    <th class="py-2 px-3 font-semibold text-slate-900 dark:text-white w-1/4">Propriété</th>
                    <th class="py-2 px-3 font-semibold text-slate-900 dark:text-white w-1/5">Type</th>
                    <th class="py-2 px-3 font-semibold text-slate-900 dark:text-white w-1/6">Défaut</th>
                    <th class="py-2 px-3 font-semibold text-slate-900 dark:text-white w-1/12">Requis</th>
                    <th class="py-2 px-3 font-semibold text-slate-900 dark:text-white">Description</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800/60">
                  <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                    <td class="py-2 px-3 font-mono text-primary-600 dark:text-primary-400 font-semibold">tooltip</td>
                    <td class="py-2 px-3 font-mono text-slate-655">String</td>
                    <td class="py-2 px-3 font-mono text-slate-500">—</td>
                    <td class="py-2 px-3 text-red-500 font-semibold">Oui</td>
                    <td class="py-2 px-3 text-slate-600 dark:text-slate-400">Texte de l'infobulle affiché au survol.</td>
                  </tr>
                  <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                    <td class="py-2 px-3 font-mono text-primary-600 dark:text-primary-400 font-semibold">icon</td>
                    <td class="py-2 px-3 font-mono text-slate-655">String</td>
                    <td class="py-2 px-3 font-mono text-slate-500">'pi pi-info'</td>
                    <td class="py-2 px-3 text-slate-550">Non</td>
                    <td class="py-2 px-3 text-slate-600 dark:text-slate-400">Icône PrimeIcons à afficher dans le bouton.</td>
                  </tr>
                </tbody>
              </table>
            </div>

            <div class="border-t border-slate-100 dark:border-slate-800/60 pt-4">
              <h3 class="font-semibold text-slate-800 dark:text-slate-200 mb-2 font-mono text-xs">&lt;ButtonDuplicate&gt;</h3>
              <table class="w-full text-left border-collapse text-xs mb-2">
                <thead>
                  <tr class="border-b border-slate-200 dark:border-slate-700/80">
                    <th class="py-2 px-3 font-semibold text-slate-900 dark:text-white w-1/4">Propriété</th>
                    <th class="py-2 px-3 font-semibold text-slate-900 dark:text-white w-1/5">Type</th>
                    <th class="py-2 px-3 font-semibold text-slate-900 dark:text-white w-1/6">Défaut</th>
                    <th class="py-2 px-3 font-semibold text-slate-900 dark:text-white w-1/12">Requis</th>
                    <th class="py-2 px-3 font-semibold text-slate-900 dark:text-white">Description</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800/60">
                  <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                    <td class="py-2 px-3 font-mono text-primary-600 dark:text-primary-400 font-semibold">tooltip</td>
                    <td class="py-2 px-3 font-mono text-slate-655">String</td>
                    <td class="py-2 px-3 font-mono text-slate-505">—</td>
                    <td class="py-2 px-3 text-red-500 font-semibold">Oui</td>
                    <td class="py-2 px-3 text-slate-600 dark:text-slate-400">Texte de l'infobulle affiché au survol.</td>
                  </tr>
                </tbody>
              </table>
              <p class="text-[10px] text-slate-500"><span class="font-semibold text-slate-700 dark:text-slate-350">Événement émis :</span> <code class="font-mono text-primary-600 dark:text-primary-400 font-semibold">@confirm-duplicate</code> déclenché après confirmation de la boîte de dialogue.</p>
            </div>
          </div>
        </Card>

        <!-- Code Snippet -->
        <Card title="Code d'intégration">
          <div class="relative">
            <pre class="bg-slate-950 text-slate-200 p-5 rounded-2xl overflow-x-auto text-xs leading-relaxed font-mono"><code>{{ buttonsCode }}</code></pre>
            <button
              @click="copyCode(buttonsCode)"
              class="absolute top-3 right-3 bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white p-2 rounded-xl text-xs flex items-center gap-1.5 transition-all duration-200 border border-slate-700/50"
            >
              <CheckIcon v-if="copiedText" class="w-4 h-4 text-green-400" />
              <ClipboardIcon v-else class="w-4 h-4" />
              {{ copiedText ? 'Copié !' : 'Copier' }}
            </button>
          </div>
        </Card>
      </div>

      <!-- 8. FORMULAIRES & VALIDATIONS -->
      <div v-if="activeComponent === 'forms'" class="space-y-6">
        <div class="card p-6 bg-gradient-to-br from-primary-500/5 to-transparent border border-primary-500/10 rounded-2xl">
          <h2 class="text-2xl font-bold text-gray-900 dark:text-white">Formulaires & Validations réactives</h2>
          <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
            Fournit des champs de saisie auto-validés (`ValidatedInput`) gérant de nombreux types (texte, nombre, mot de passe, listes, date) et intégrant le système de règles globales.
          </p>
        </div>

        <!-- Live Demo -->
        <Card title="Aperçu Interactif">
          <div class="bg-slate-50 dark:bg-slate-900/40 p-6 rounded-2xl border border-slate-100 dark:border-slate-800/80 mb-6 max-w-md mx-auto">
            <ValidatedInput
              :type="inputProps.type"
              :label="inputProps.label"
              :placeholder="inputProps.placeholder"
              :rules="inputProps.rules"
              v-model="inputProps.value"
              :options="inputOptions"
              name="styleguide-input"
            />
            <div class="mt-4 p-2.5 bg-slate-100 dark:bg-slate-800 rounded-lg text-xs font-mono text-slate-600 dark:text-slate-400">
              Valeur actuelle : "{{ inputProps.value }}"
            </div>
          </div>

          <!-- Controls -->
          <div class="grid grid-cols-1 md:grid-cols-2 gap-6 bg-slate-50/50 dark:bg-slate-800/20 p-5 rounded-2xl border border-slate-100 dark:border-slate-800/40">
            <div class="space-y-4">
              <div>
                <label class="text-xs font-semibold text-gray-500 uppercase tracking-wider block mb-1">Type de saisie (input)</label>
                <select v-model="inputProps.type" class="w-full p-2.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm">
                  <option value="text">Texte classique (text)</option>
                  <option value="number">Numérique (number)</option>
                  <option value="password">Mot de passe (password)</option>
                  <option value="textarea">Zone de texte (textarea)</option>
                  <option value="select">Liste déroulante (select)</option>
                  <option value="multiselect">Sélection multiple (multiselect)</option>
                  <option value="date">Date (date)</option>
                </select>
              </div>
              <div>
                <label class="text-xs font-semibold text-gray-500 uppercase tracking-wider block mb-1">Libellé (Label)</label>
                <input v-model="inputProps.label" type="text" class="w-full p-2.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm" />
              </div>
            </div>
            <div class="space-y-4">
              <div>
                <label class="text-xs font-semibold text-gray-500 uppercase tracking-wider block mb-1">Règles de validation (rules)</label>
                <input v-model="inputProps.rules" type="text" class="w-full p-2.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm" />
                <span class="text-[10px] text-gray-500 mt-1 block">Séparez avec un pipe (ex: "required|email" ou "required|min:3")</span>
              </div>
              <div>
                <label class="text-xs font-semibold text-gray-500 uppercase tracking-wider block mb-1">Texte d'aide (Placeholder)</label>
                <input v-model="inputProps.placeholder" type="text" class="w-full p-2.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm" />
              </div>
            </div>
          </div>
        </Card>

        <!-- Properties Table ValidatedInput -->
        <Card title="Propriétés de ValidatedInput">
          <div class="overflow-x-auto max-h-[350px] overflow-y-auto">
            <table class="w-full text-left border-collapse text-xs">
              <thead class="sticky top-0 bg-white dark:bg-slate-800 z-10 shadow-[0_1px_0_0_rgba(0,0,0,0.1)] dark:shadow-[0_1px_0_0_rgba(255,255,255,0.05)]">
                <tr>
                  <th class="py-2 px-3 font-semibold text-slate-900 dark:text-white bg-slate-50 dark:bg-slate-900 w-1/4">Propriété</th>
                  <th class="py-2 px-3 font-semibold text-slate-900 dark:text-white bg-slate-50 dark:bg-slate-900 w-1/5">Type</th>
                  <th class="py-2 px-3 font-semibold text-slate-900 dark:text-white bg-slate-50 dark:bg-slate-900 w-1/6">Défaut</th>
                  <th class="py-2 px-3 font-semibold text-slate-900 dark:text-white bg-slate-50 dark:bg-slate-900 w-1/12">Requis</th>
                  <th class="py-2 px-3 font-semibold text-slate-900 dark:text-white bg-slate-50 dark:bg-slate-900">Description</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100 dark:divide-slate-800/60">
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-2 px-3 font-mono text-primary-600 dark:text-primary-400 font-semibold">modelValue / v-model</td>
                  <td class="py-2 px-3 font-mono text-slate-655">any</td>
                  <td class="py-2 px-3 font-mono text-slate-500">null</td>
                  <td class="py-2 px-3 text-slate-505">Non</td>
                  <td class="py-2 px-3 text-slate-600 dark:text-slate-400">Liaison bidirectionnelle pour la valeur du champ.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-2 px-3 font-mono text-primary-600 dark:text-primary-400 font-semibold">type</td>
                  <td class="py-2 px-3 font-mono text-slate-655">String</td>
                  <td class="py-2 px-3 font-mono text-slate-505">'text'</td>
                  <td class="py-2 px-3 text-slate-505">Non</td>
                  <td class="py-2 px-3 text-slate-600 dark:text-slate-400">Type de saisie. Valeurs gérées : <code class="font-mono text-[10px]">'text', 'number', 'password', 'select', 'multiselect', 'date', 'textarea', 'radio', 'address', 'file'</code>.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-2 px-3 font-mono text-primary-600 dark:text-primary-400 font-semibold">rules</td>
                  <td class="py-2 px-3 font-mono text-slate-655">Array | Object | String</td>
                  <td class="py-2 px-3 font-mono text-slate-500">null</td>
                  <td class="py-2 px-3 text-slate-505">Non</td>
                  <td class="py-2 px-3 text-slate-600 dark:text-slate-400">Règles de validation (ex: <code class="font-mono text-[10px]">'required'</code>, <code class="font-mono text-[10px]">'required|email'</code>, etc.).</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-2 px-3 font-mono text-primary-600 dark:text-primary-400 font-semibold">name</td>
                  <td class="py-2 px-3 font-mono text-slate-655">String</td>
                  <td class="py-2 px-3 font-mono text-slate-505">''</td>
                  <td class="py-2 px-3 text-slate-505">Non</td>
                  <td class="py-2 px-3 text-slate-600 dark:text-slate-400">Identifiant et attribut <code class="font-mono text-xs">name</code> du champ.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-2 px-3 font-mono text-primary-600 dark:text-primary-400 font-semibold">label</td>
                  <td class="py-2 px-3 font-mono text-slate-655">String</td>
                  <td class="py-2 px-3 font-mono text-slate-505">''</td>
                  <td class="py-2 px-3 text-slate-505">Non</td>
                  <td class="py-2 px-3 text-slate-600 dark:text-slate-400">Libellé textuel. Affiche une astérisque rouge si la règle <code class="font-mono text-[10px]">required</code> est présente.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-2 px-3 font-mono text-primary-600 dark:text-primary-400 font-semibold">placeholder</td>
                  <td class="py-2 px-3 font-mono text-slate-655">String</td>
                  <td class="py-2 px-3 font-mono text-slate-505">''</td>
                  <td class="py-2 px-3 text-slate-505">Non</td>
                  <td class="py-2 px-3 text-slate-600 dark:text-slate-400">Texte d'aide interne.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-2 px-3 font-mono text-primary-600 dark:text-primary-400 font-semibold">helpText</td>
                  <td class="py-2 px-3 font-mono text-slate-655">String</td>
                  <td class="py-2 px-3 font-mono text-slate-505">''</td>
                  <td class="py-2 px-3 text-slate-505">Non</td>
                  <td class="py-2 px-3 text-slate-600 dark:text-slate-400">Texte informatif sous le champ (masqué si erreur).</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-2 px-3 font-mono text-primary-600 dark:text-primary-400 font-semibold">disabled</td>
                  <td class="py-2 px-3 font-mono text-slate-655">Boolean</td>
                  <td class="py-2 px-3 font-mono text-slate-505">false</td>
                  <td class="py-2 px-3 text-slate-505">Non</td>
                  <td class="py-2 px-3 text-slate-600 dark:text-slate-400">Désactive le composant de saisie.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-2 px-3 font-mono text-primary-600 dark:text-primary-400 font-semibold">options</td>
                  <td class="py-2 px-3 font-mono text-slate-655">Array</td>
                  <td class="py-2 px-3 font-mono text-slate-500">() => []</td>
                  <td class="py-2 px-3 text-slate-505">Non</td>
                  <td class="py-2 px-3 text-slate-600 dark:text-slate-400">Tableau d'options pour <code class="font-mono text-xs">select</code> / <code class="font-mono text-xs">multiselect</code> sous le format <code class="font-mono text-[10px]">{ label: string, value: any }</code>.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-2 px-3 font-mono text-primary-600 dark:text-primary-400 font-semibold">filter / showClear</td>
                  <td class="py-2 px-3 font-mono text-slate-655">Boolean</td>
                  <td class="py-2 px-3 font-mono text-slate-505">false</td>
                  <td class="py-2 px-3 text-slate-505">Non</td>
                  <td class="py-2 px-3 text-slate-600 dark:text-slate-400">Recherche active / croix de vidage sur le select/multiselect.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-2 px-3 font-mono text-primary-600 dark:text-primary-400 font-semibold">min / max</td>
                  <td class="py-2 px-3 font-mono text-slate-655">Number | String</td>
                  <td class="py-2 px-3 font-mono text-slate-500">null</td>
                  <td class="py-2 px-3 text-slate-505">Non</td>
                  <td class="py-2 px-3 text-slate-600 dark:text-slate-400">Bornes minimales/maximales pour le type <code class="font-mono text-xs">number</code>.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-2 px-3 font-mono text-primary-600 dark:text-primary-400 font-semibold">minfractiondigits / maxfractiondigits</td>
                  <td class="py-2 px-3 font-mono text-slate-655">Number</td>
                  <td class="py-2 px-3 font-mono text-slate-500">null</td>
                  <td class="py-2 px-3 text-slate-505">Non</td>
                  <td class="py-2 px-3 text-slate-600 dark:text-slate-400">Chiffres après la virgule pour le type <code class="font-mono text-xs">number</code>.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-2 px-3 font-mono text-primary-600 dark:text-primary-400 font-semibold">feedback / toggleMask</td>
                  <td class="py-2 px-3 font-mono text-slate-655">Boolean</td>
                  <td class="py-2 px-3 font-mono text-slate-500">false / true</td>
                  <td class="py-2 px-3 text-slate-505">Non</td>
                  <td class="py-2 px-3 text-slate-600 dark:text-slate-400">Options pour le type <code class="font-mono text-xs">password</code> (force du MDP / œil de masquage).</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-2 px-3 font-mono text-primary-600 dark:text-primary-400 font-semibold">selectionMode</td>
                  <td class="py-2 px-3 font-mono text-slate-655">String</td>
                  <td class="py-2 px-3 font-mono text-slate-505">'single'</td>
                  <td class="py-2 px-3 text-slate-505">Non</td>
                  <td class="py-2 px-3 text-slate-600 dark:text-slate-400">Mode de sélection de date (<code class="font-mono text-xs">'single' | 'range' | 'multiple'</code>).</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-2 px-3 font-mono text-primary-600 dark:text-primary-400 font-semibold">minDate / maxDate</td>
                  <td class="py-2 px-3 font-mono text-slate-655">Date</td>
                  <td class="py-2 px-3 font-mono text-slate-500">null</td>
                  <td class="py-2 px-3 text-slate-505">Non</td>
                  <td class="py-2 px-3 text-slate-600 dark:text-slate-400">Bornes de dates sélectionnables pour le type <code class="font-mono text-xs">date</code>.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-2 px-3 font-mono text-primary-600 dark:text-primary-400 font-semibold">multiple / accept / maxFileSize</td>
                  <td class="py-2 px-3 font-mono text-slate-655">Boolean / String / Number</td>
                  <td class="py-2 px-3 font-mono text-slate-500">false / '*' / null</td>
                  <td class="py-2 px-3 text-slate-505">Non</td>
                  <td class="py-2 px-3 text-slate-600 dark:text-slate-400">Options de chargement de fichiers pour le type <code class="font-mono text-xs">file</code>.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-2 px-3 font-mono text-primary-600 dark:text-primary-400 font-semibold">country</td>
                  <td class="py-2 px-3 font-mono text-slate-655">String</td>
                  <td class="py-2 px-3 font-mono text-slate-505">'fr'</td>
                  <td class="py-2 px-3 text-slate-505">Non</td>
                  <td class="py-2 px-3 text-slate-600 dark:text-slate-400">Code pays pour l'autocomplétion géographique (type <code class="font-mono text-xs">address</code>).</td>
                </tr>
              </tbody>
            </table>
          </div>
          <div class="mt-4 pt-4 border-t border-slate-100 dark:border-slate-800/60 text-xs">
            <span class="font-semibold text-slate-800 dark:text-slate-200">Événements émis :</span>
            <ul class="list-disc list-inside mt-2 space-y-1 text-slate-600 dark:text-slate-400">
              <li><code class="font-mono text-primary-600 dark:text-primary-400 font-semibold">@update:modelValue</code> : Déclenché lors de la modification de la valeur du champ.</li>
              <li><code class="font-mono text-primary-600 dark:text-primary-400 font-semibold">@blur</code> : Déclenché à la perte de focus.</li>
              <li><code class="font-mono text-primary-600 dark:text-primary-400 font-semibold">@validation</code> : Déclenché après chaque validation avec le statut <code class="font-mono text-xs">{ isValid: boolean, errorMessage: string }</code>.</li>
            </ul>
          </div>
        </Card>

        <!-- Properties Table FormValidator & AddressAutocomplete -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
          <Card title="Propriétés de AddressAutocomplete">
            <div class="overflow-x-auto">
              <table class="w-full text-left border-collapse text-xs">
                <thead>
                  <tr class="border-b border-slate-200 dark:border-slate-700/80">
                    <th class="py-2 px-3 font-semibold text-slate-900 dark:text-white">Propriété</th>
                    <th class="py-2 px-3 font-semibold text-slate-900 dark:text-white">Type</th>
                    <th class="py-2 px-3 font-semibold text-slate-900 dark:text-white">Défaut</th>
                    <th class="py-2 px-3 text-slate-900 dark:text-white">Description</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800/60">
                  <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                    <td class="py-2 px-3 font-mono text-primary-600 dark:text-primary-400 font-semibold">modelValue</td>
                    <td class="py-2 px-3 font-mono text-slate-655">Object</td>
                    <td class="py-2 px-3 font-mono text-slate-500">Structuré*</td>
                    <td class="py-2 px-3 text-slate-600 dark:text-slate-400">Objet : `{ adresse, complement1, complement2, ville, codePostal, pays: 'France' }`.</td>
                  </tr>
                  <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                    <td class="py-2 px-3 font-mono text-primary-600 dark:text-primary-400 font-semibold">placeholder</td>
                    <td class="py-2 px-3 font-mono text-slate-655">String</td>
                    <td class="py-2 px-3 font-mono text-slate-505">'Entrez une adresse...'</td>
                    <td class="py-2 px-3 text-slate-600 dark:text-slate-400">Texte d'aide interne.</td>
                  </tr>
                  <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                    <td class="py-2 px-3 font-mono text-primary-600 dark:text-primary-400 font-semibold">label</td>
                    <td class="py-2 px-3 font-mono text-slate-655">String</td>
                    <td class="py-2 px-3 font-mono text-slate-505">'Adresse'</td>
                    <td class="py-2 px-3 text-slate-600 dark:text-slate-400">Texte du libellé au-dessus.</td>
                  </tr>
                  <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                    <td class="py-2 px-3 font-mono text-primary-600 dark:text-primary-400 font-semibold">required / disabled</td>
                    <td class="py-2 px-3 font-mono text-slate-655">Boolean</td>
                    <td class="py-2 px-3 font-mono text-slate-500">false</td>
                    <td class="py-2 px-3 text-slate-600 dark:text-slate-400">Champs obligatoires ou désactivés.</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </Card>

          <Card title="Propriétés de FormValidator">
            <div class="overflow-x-auto">
              <table class="w-full text-left border-collapse text-xs">
                <thead>
                  <tr class="border-b border-slate-200 dark:border-slate-700/80">
                    <th class="py-2 px-3 font-semibold text-slate-900 dark:text-white">Propriété</th>
                    <th class="py-2 px-3 font-semibold text-slate-900 dark:text-white">Type</th>
                    <th class="py-2 px-3 font-semibold text-slate-900 dark:text-white">Défaut</th>
                    <th class="py-2 px-3 text-slate-900 dark:text-white">Description</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800/60">
                  <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                    <td class="py-2 px-3 font-mono text-primary-600 dark:text-primary-400 font-semibold">modelValue</td>
                    <td class="py-2 px-3 font-mono text-slate-655">any</td>
                    <td class="py-2 px-3 font-mono text-slate-500">null</td>
                    <td class="py-2 px-3 text-slate-600 dark:text-slate-400">Valeur à observer et valider.</td>
                  </tr>
                  <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                    <td class="py-2 px-3 font-mono text-primary-600 dark:text-primary-400 font-semibold">rules</td>
                    <td class="py-2 px-3 font-mono text-slate-655">Array | Object | String</td>
                    <td class="py-2 px-3 font-mono text-slate-505">null</td>
                    <td class="py-2 px-3 text-slate-600 dark:text-slate-400">Liste ou objet de règles à appliquer.</td>
                  </tr>
                  <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                    <td class="py-2 px-3 font-mono text-primary-600 dark:text-primary-400 font-semibold">validateOnInput</td>
                    <td class="py-2 px-3 font-mono text-slate-655">Boolean</td>
                    <td class="py-2 px-3 font-mono text-slate-505">false</td>
                    <td class="py-2 px-3 text-slate-600 dark:text-slate-400">Valide en temps réel pendant la saisie.</td>
                  </tr>
                  <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                    <td class="py-2 px-3 font-mono text-primary-600 dark:text-primary-400 font-semibold">validateOnBlur</td>
                    <td class="py-2 px-3 font-mono text-slate-655">Boolean</td>
                    <td class="py-2 px-3 font-mono text-slate-505">true</td>
                    <td class="py-2 px-3 text-slate-600 dark:text-slate-400">Valide lors de la perte de focus.</td>
                  </tr>
                </tbody>
              </table>
            </div>
            <div class="mt-3 pt-3 border-t border-slate-100 dark:border-slate-800/60 text-xs">
              <span class="font-semibold text-slate-800 dark:text-slate-200">Slot Props exposés :</span>
              <div class="font-mono text-[10px] text-slate-600 mt-1 space-y-0.5">
                <div>- <code class="text-primary-600 font-semibold">validate()</code> : Fonction de validation manuelle.</div>
                <div>- <code class="text-primary-600 font-semibold">isValid</code> : Boolean de validité.</div>
                <div>- <code class="text-primary-600 font-semibold">errorMessage</code> : Message d'erreur calculé.</div>
                <div>- <code class="text-primary-600 font-semibold">handleBlur</code> : Callback blur interne.</div>
                <div>- <code class="text-primary-600 font-semibold">showError</code> : Affichage de l'erreur.</div>
              </div>
            </div>
          </Card>
        </div>

        <!-- Code Snippet -->
        <Card title="Code d'intégration">
          <div class="relative">
            <pre class="bg-slate-950 text-slate-200 p-5 rounded-2xl overflow-x-auto text-xs leading-relaxed font-mono"><code>{{ formsCode }}</code></pre>
            <button
              @click="copyCode(formsCode)"
              class="absolute top-3 right-3 bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white p-2 rounded-xl text-xs flex items-center gap-1.5 transition-all duration-200 border border-slate-700/50"
            >
              <CheckIcon v-if="copiedText" class="w-4 h-4 text-green-400" />
              <ClipboardIcon v-else class="w-4 h-4" />
              {{ copiedText ? 'Copié !' : 'Copier' }}
            </button>
          </div>
        </Card>

        <!-- Additional components in forms -->
        <Card title="Autres composants de formulaire">
          <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div class="border border-slate-200/60 dark:border-slate-700/60 p-5 rounded-2xl bg-slate-50/20">
              <h3 class="font-bold text-gray-900 dark:text-white text-sm mb-1">AddressAutocomplete</h3>
              <p class="text-xs text-gray-500 mb-4">Champ d'autocomplétion géographique interfacé avec l'API Adresse.</p>
              <pre class="bg-slate-950 text-slate-200 p-3 rounded-xl overflow-x-auto text-[11px] font-mono leading-relaxed"><code>&lt;AddressAutocomplete
  v-model="adresse"
  country="fr"
/&gt;</code></pre>
            </div>
          </div>
        </Card>
      </div>

      <!-- 10. APPLICATION BADGE DOCUMENTATION -->
      <div v-if="activeComponent === 'application-badge'" class="space-y-6">
        <div class="card p-6 bg-gradient-to-br from-primary-500/5 to-transparent border border-primary-500/10 rounded-2xl">
          <h2 class="text-2xl font-bold text-gray-900 dark:text-white">ApplicationBadge</h2>
          <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
            Badge normalisé pour identifier visuellement chaque application d'UniServices. Respecte scrupuleusement la couleur primaire (<code class="text-xs font-mono">primaryColor</code>) définie dans le <code class="text-xs font-mono">manifest.ts</code> de chaque bundle.
          </p>
        </div>

        <!-- Live Demo -->
        <Card title="Aperçu Interactif">
          <div class="bg-slate-50 dark:bg-slate-900/40 p-8 rounded-2xl border border-slate-100 dark:border-slate-800/80 mb-6 flex flex-col items-center justify-center gap-4 min-h-[140px]">
            <ApplicationBadge
              :app="applicationBadgeProps.app"
              :size="applicationBadgeProps.size"
              :show-dot="applicationBadgeProps.showDot"
              :show-icon="applicationBadgeProps.showIcon"
              :rounded="applicationBadgeProps.rounded"
            />
            <span class="text-xs text-muted-color">
              Couleur manifest : <strong class="font-mono text-primary-500">{{ APPLICATION_REGISTRY[applicationBadgeProps.app]?.primaryColor || 'surface' }}</strong>
            </span>
          </div>

          <!-- Controls -->
          <div class="space-y-4 pt-4 border-t border-slate-100 dark:border-slate-800">
            <h4 class="text-xs font-bold uppercase tracking-wider text-slate-400">Contrôles du composant</h4>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div>
                <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1.5">Application ciblée</label>
                <select
                  v-model="applicationBadgeProps.app"
                  class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-sm text-slate-800 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-primary-500"
                >
                  <option v-for="appSlug in availableAppsList" :key="appSlug" :value="appSlug">
                    {{ APPLICATION_REGISTRY[appSlug].name }} ({{ APPLICATION_REGISTRY[appSlug].primaryColor }})
                  </option>
                </select>
              </div>

              <div>
                <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1.5">Taille (size)</label>
                <div class="flex gap-2">
                  <button
                    v-for="s in ['xs', 'sm', 'md']"
                    :key="s"
                    type="button"
                    @click="applicationBadgeProps.size = s"
                    :class="['px-3 py-1.5 rounded-lg text-xs font-bold transition-all', applicationBadgeProps.size === s ? 'bg-primary-500 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300']"
                  >
                    {{ s }}
                  </button>
                </div>
              </div>
            </div>

            <div class="flex flex-wrap items-center gap-6 pt-2">
              <label class="flex items-center gap-2 text-sm font-semibold text-gray-700 dark:text-gray-300 cursor-pointer">
                <input v-model="applicationBadgeProps.showDot" type="checkbox" class="w-4 h-4 rounded text-primary-500 focus:ring-primary-500" />
                Afficher la pastille couleur (show-dot)
              </label>

              <label class="flex items-center gap-2 text-sm font-semibold text-gray-700 dark:text-gray-300 cursor-pointer">
                <input v-model="applicationBadgeProps.showIcon" type="checkbox" class="w-4 h-4 rounded text-primary-500 focus:ring-primary-500" />
                Afficher l'icône de l'application (show-icon)
              </label>

              <label class="flex items-center gap-2 text-sm font-semibold text-gray-700 dark:text-gray-300 cursor-pointer">
                <input v-model="applicationBadgeProps.rounded" type="checkbox" class="w-4 h-4 rounded text-primary-500 focus:ring-primary-500" />
                Bords arrondis complets (rounded)
              </label>
            </div>
          </div>
        </Card>

        <!-- Gallery of all apps -->
        <Card title="Catalogue complet des applications et couleurs officielles">
          <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
            <div
              v-for="(meta, slug) in APPLICATION_REGISTRY"
              :key="slug"
              class="flex items-center justify-between p-3 rounded-xl border border-surface-200 dark:border-surface-800 bg-surface-50/50 dark:bg-surface-900/50"
            >
              <div class="flex items-center gap-2.5">
                <i :class="[meta.icon, 'text-muted-color text-sm']" />
                <span class="text-xs font-semibold text-surface-900 dark:text-surface-100">{{ meta.name }}</span>
              </div>
              <ApplicationBadge :app="slug" size="xs" show-dot />
            </div>
          </div>
        </Card>

        <!-- Properties Table -->
        <Card title="Propriétés & Configuration">
          <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
              <thead>
                <tr class="border-b border-slate-200 dark:border-slate-700/80">
                  <th class="py-3 px-4 font-semibold text-slate-900 dark:text-white w-1/4">Propriété</th>
                  <th class="py-3 px-4 font-semibold text-slate-900 dark:text-white w-1/5">Type</th>
                  <th class="py-3 px-4 font-semibold text-slate-900 dark:text-white w-1/6">Défaut</th>
                  <th class="py-3 px-4 font-semibold text-slate-900 dark:text-white w-1/12">Requis</th>
                  <th class="py-3 px-4 font-semibold text-slate-900 dark:text-white">Description & Valeurs</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100 dark:divide-slate-800/60">
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">app</td>
                  <td class="py-3 px-4 font-mono text-slate-650">String | Object</td>
                  <td class="py-3 px-4 font-mono text-slate-500">-</td>
                  <td class="py-3 px-4 text-emerald-600 font-bold">Oui</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Slug de l'application (ex: <code class="font-mono text-xs">'stage'</code>, <code class="font-mono text-xs">'intranet'</code>) ou objet contenant <code class="font-mono text-xs">slug / urlSlug / name</code>. Gère automatiquement les alias.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">size</td>
                  <td class="py-3 px-4 font-mono text-slate-650">'xs' | 'sm' | 'md'</td>
                  <td class="py-3 px-4 font-mono text-slate-500">'sm'</td>
                  <td class="py-3 px-4 text-slate-505">Non</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Taille du badge (<code class="font-mono text-xs">'xs'</code> pour tableaux denses et dialogues, <code class="font-mono text-xs">'sm'</code> par défaut, <code class="font-mono text-xs">'md'</code> pour en-têtes).</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">showDot</td>
                  <td class="py-3 px-4 font-mono text-slate-650">Boolean</td>
                  <td class="py-3 px-4 font-mono text-slate-500">false</td>
                  <td class="py-3 px-4 text-slate-505">Non</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Affiche une pastille colorée circulaire à gauche du libellé avec la teinte 500 de l'application.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">showIcon</td>
                  <td class="py-3 px-4 font-mono text-slate-650">Boolean</td>
                  <td class="py-3 px-4 font-mono text-slate-500">false</td>
                  <td class="py-3 px-4 text-slate-505">Non</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Affiche l'icône PrimeIcon associée à l'application dans le registre.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">rounded</td>
                  <td class="py-3 px-4 font-mono text-slate-650">Boolean</td>
                  <td class="py-3 px-4 font-mono text-slate-500">false</td>
                  <td class="py-3 px-4 text-slate-505">Non</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Passe en style pilule (<code class="font-mono text-xs">rounded-full</code>) au lieu du style standard (<code class="font-mono text-xs">rounded-md</code>).</td>
                </tr>
              </tbody>
            </table>
          </div>
        </Card>

        <!-- Code Snippet -->
        <Card title="Code d'intégration">
          <div class="relative">
            <pre class="bg-slate-950 text-slate-200 p-5 rounded-2xl overflow-x-auto text-xs leading-relaxed font-mono"><code>{{ applicationBadgeCode }}</code></pre>
            <button
              @click="copyCode(applicationBadgeCode)"
              class="absolute top-3 right-3 bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white p-2 rounded-xl text-xs flex items-center gap-1.5 transition-all duration-200 border border-slate-700/50"
            >
              <CheckIcon v-if="copiedText" class="w-4 h-4 text-green-400" />
              <ClipboardIcon v-else class="w-4 h-4" />
              {{ copiedText ? 'Copié !' : 'Copier' }}
            </button>
          </div>
        </Card>
      </div>

      <!-- 11. DEPARTEMENT SELECT DOCUMENTATION -->
      <div v-if="activeComponent === 'departement-select'" class="space-y-6">
        <div class="card p-6 bg-gradient-to-br from-primary-500/5 to-transparent border border-primary-500/10 rounded-2xl">
          <h2 class="text-2xl font-bold text-gray-900 dark:text-white">DepartementSelect</h2>
          <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
            Sélecteur PrimeVue normalisé pour les départements avec pastille de couleur (<code class="text-xs font-mono">couleur</code>). Charge automatiquement les départements si la prop <code class="text-xs font-mono">departements</code> est omise, et gère les portées spéciales (<code class="text-xs font-mono">include-global</code>, <code class="text-xs font-mono">include-all</code>).
          </p>
        </div>

        <Card title="DepartementBadge" subtitle="Afficher le département d'une ligne ou d'une fiche">
          <div class="flex flex-wrap gap-2">
            <DepartementBadge :departement="{ libelle: 'Informatique', couleur: '2563eb' }" />
            <DepartementBadge :departement="{ libelle: 'GEA', couleur: '#16a34a' }" />
            <DepartementBadge />
          </div>
        </Card>

        <!-- Live Demo -->
        <Card title="Aperçu Interactif">
          <div class="bg-slate-50 dark:bg-slate-900/40 p-8 rounded-2xl border border-slate-100 dark:border-slate-800/80 mb-6 flex flex-col items-center justify-center gap-4 min-h-[140px]">
            <div class="w-full max-w-md">
              <DepartementSelect
                v-model="deptSelectModel"
                :departements="demoDepartements"
                :include-global="deptSelectProps.includeGlobal"
                :include-all="deptSelectProps.includeAll"
                :filter="deptSelectProps.filter"
                :show-clear="deptSelectProps.showClear"
                :disabled="deptSelectProps.disabled"
                :size="deptSelectProps.size"
                :option-value="deptSelectProps.optionValue"
                :placeholder="deptSelectProps.placeholder"
                class="w-full"
              />
            </div>
            <span class="text-xs text-muted-color">
              Valeur liée (<code class="font-mono">v-model</code>) : <strong class="font-mono text-primary-500">{{ JSON.stringify(deptSelectModel) }}</strong>
            </span>
          </div>

          <!-- Controls -->
          <div class="space-y-4 pt-4 border-t border-slate-100 dark:border-slate-800">
            <h4 class="text-xs font-bold uppercase tracking-wider text-slate-400">Contrôles du composant</h4>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
              <div>
                <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1.5">Format de valeur (option-value)</label>
                <div class="flex gap-2">
                  <button
                    v-for="mode in (['id', 'iri', 'object'] as const)"
                    :key="mode"
                    type="button"
                    @click="deptSelectProps.optionValue = mode; deptSelectModel = deptSelectProps.includeGlobal ? null : 1"
                    :class="['px-3 py-1.5 rounded-lg text-xs font-bold transition-all', deptSelectProps.optionValue === mode ? 'bg-primary-500 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300']"
                  >
                    {{ mode }}
                  </button>
                </div>
              </div>

              <div>
                <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1.5">Taille (size)</label>
                <div class="flex gap-2">
                  <button
                    v-for="s in ([undefined, 'small', 'large'] as const)"
                    :key="s || 'default'"
                    type="button"
                    @click="deptSelectProps.size = s"
                    :class="['px-3 py-1.5 rounded-lg text-xs font-bold transition-all', deptSelectProps.size === s ? 'bg-primary-500 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300']"
                  >
                    {{ s || 'défaut' }}
                  </button>
                </div>
              </div>

              <div>
                <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300 mb-1.5">Placeholder</label>
                <input
                  v-model="deptSelectProps.placeholder"
                  type="text"
                  class="w-full p-2 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-sm"
                />
              </div>
            </div>

            <div class="flex flex-wrap items-center gap-6 pt-2">
              <label class="flex items-center gap-2 text-sm font-semibold text-gray-700 dark:text-gray-300 cursor-pointer">
                <input v-model="deptSelectProps.includeGlobal" type="checkbox" class="w-4 h-4 rounded text-primary-500 focus:ring-primary-500" />
                Portée établissement (include-global)
              </label>

              <label class="flex items-center gap-2 text-sm font-semibold text-gray-700 dark:text-gray-300 cursor-pointer">
                <input v-model="deptSelectProps.includeAll" type="checkbox" class="w-4 h-4 rounded text-primary-500 focus:ring-primary-500" />
                Tous les départements (include-all)
              </label>

              <label class="flex items-center gap-2 text-sm font-semibold text-gray-700 dark:text-gray-300 cursor-pointer">
                <input v-model="deptSelectProps.filter" type="checkbox" class="w-4 h-4 rounded text-primary-500 focus:ring-primary-500" />
                Recherche (filter)
              </label>

              <label class="flex items-center gap-2 text-sm font-semibold text-gray-700 dark:text-gray-300 cursor-pointer">
                <input v-model="deptSelectProps.showClear" type="checkbox" class="w-4 h-4 rounded text-primary-500 focus:ring-primary-500" />
                Effaçable (show-clear)
              </label>

              <label class="flex items-center gap-2 text-sm font-semibold text-gray-700 dark:text-gray-300 cursor-pointer">
                <input v-model="deptSelectProps.disabled" type="checkbox" class="w-4 h-4 rounded text-primary-500 focus:ring-primary-500" />
                Désactivé (disabled)
              </label>
            </div>
          </div>
        </Card>

        <!-- Properties Table -->
        <Card title="Propriétés & Configuration">
          <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
              <thead>
                <tr class="border-b border-slate-200 dark:border-slate-700/80">
                  <th class="py-3 px-4 font-semibold text-slate-900 dark:text-white w-1/4">Propriété</th>
                  <th class="py-3 px-4 font-semibold text-slate-900 dark:text-white w-1/5">Type</th>
                  <th class="py-3 px-4 font-semibold text-slate-900 dark:text-white w-1/6">Défaut</th>
                  <th class="py-3 px-4 font-semibold text-slate-900 dark:text-white">Description & Valeurs</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100 dark:divide-slate-800/60">
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">modelValue</td>
                  <td class="py-3 px-4 font-mono text-slate-650">Number | String | Object | null</td>
                  <td class="py-3 px-4 font-mono text-slate-500">null</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Valeur liée via <code class="font-mono text-xs">v-model</code> selon <code class="font-mono text-xs">optionValue</code>.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">departements</td>
                  <td class="py-3 px-4 font-mono text-slate-650">Array | null</td>
                  <td class="py-3 px-4 font-mono text-slate-500">null</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Liste fournie par le parent (<code class="font-mono text-xs">{ id, libelle, couleur }</code>). Si <code class="font-mono text-xs">null</code>, charge automatiquement selon <code class="font-mono text-xs">source</code>.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">source</td>
                  <td class="py-3 px-4 font-mono text-slate-650">'all' | 'user' | 'administration'</td>
                  <td class="py-3 px-4 font-mono text-slate-500">'all'</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Source utilisée lors du chargement automatique (<code class="font-mono text-xs">getAllDepartementsService</code> avec repli sur <code class="font-mono text-xs">useUsersStore</code>, ou uniquement <code class="font-mono text-xs">useUsersStore</code> avec <code class="font-mono text-xs">'user'</code>).</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">optionValue</td>
                  <td class="py-3 px-4 font-mono text-slate-650">'id' | 'iri' | 'object'</td>
                  <td class="py-3 px-4 font-mono text-slate-500">'id'</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Format émis pour chaque département : identifiant numérique, IRI API Platform ou objet complet.</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">includeGlobal / globalLabel / globalValue</td>
                  <td class="py-3 px-4 font-mono text-slate-650">Boolean / String / Any</td>
                  <td class="py-3 px-4 font-mono text-slate-500">false / auto / null</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Ajoute l'option globale d'établissement (libellé déduit de <code class="font-mono text-xs">useEtablissementStore</code> si omis).</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">includeAll / allLabel / allValue</td>
                  <td class="py-3 px-4 font-mono text-slate-650">Boolean / String / String</td>
                  <td class="py-3 px-4 font-mono text-slate-500">false / 'Tous...' / 'all'</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Ajoute une option « Tous les départements » (idéale pour les filtres de liste).</td>
                </tr>
                <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/10">
                  <td class="py-3 px-4 font-mono text-primary-600 dark:text-primary-400 font-semibold">filter / showClear / size / invalid / disabled</td>
                  <td class="py-3 px-4 font-mono text-slate-650">Props PrimeVue Select</td>
                  <td class="py-3 px-4 font-mono text-slate-500">false / -</td>
                  <td class="py-3 px-4 text-slate-600 dark:text-slate-400">Options standards de <code class="font-mono text-xs">Select</code> relayées directement ; émet aussi <code class="font-mono text-xs">@change</code>, <code class="font-mono text-xs">@blur</code> et <code class="font-mono text-xs">@loaded</code>.</td>
                </tr>
              </tbody>
            </table>
          </div>
        </Card>

        <!-- Code Snippet -->
        <Card title="Code d'intégration">
          <div class="relative">
            <pre class="bg-slate-950 text-slate-200 p-5 rounded-2xl overflow-x-auto text-xs leading-relaxed font-mono"><code>{{ deptSelectCode }}</code></pre>
            <button
              @click="copyCode(deptSelectCode)"
              class="absolute top-3 right-3 bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white p-2 rounded-xl text-xs flex items-center gap-1.5 transition-all duration-200 border border-slate-700/50"
            >
              <CheckIcon v-if="copiedText" class="w-4 h-4 text-green-400" />
              <ClipboardIcon v-else class="w-4 h-4" />
              {{ copiedText ? 'Copié !' : 'Copier' }}
            </button>
          </div>
        </Card>
      </div>

    </div>
  </div>
</template>

<style scoped>
pre {
  white-space: pre-wrap;
  word-wrap: break-word;
}
</style>
