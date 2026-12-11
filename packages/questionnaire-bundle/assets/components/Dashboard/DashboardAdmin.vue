<script setup lang="ts">
import { useConfirmation } from '@composables/useConfirmation';
import { showDanger, showSuccess } from '@helpers/toast.js';
import { useEtablissement } from '@/composables/useEtablissement';
import { ref, computed, onMounted } from 'vue';
import { useRouter } from 'vue-router';
import { 
  DocumentTextIcon,
  PlusIcon,
  ListBulletIcon,
  ArrowTrendingUpIcon,
  ChatBubbleLeftRightIcon,
  RocketLaunchIcon,
  DocumentDuplicateIcon,
  BuildingOfficeIcon,
  ChartBarIcon,
  PencilIcon,
  TrashIcon,
  EllipsisVerticalIcon
} from '@heroicons/vue/24/outline';
import { Menu, MenuButton, MenuItems, MenuItem } from '@headlessui/vue';
import Tag from 'primevue/tag';
import { useSurveyStore } from '@/stores/survey';
import { useResponseStore } from '@/stores/responses';
import { useUsersStore } from '@stores';
import { hasPermission } from '@utils/permissions';
import { formatDate } from '@/utils/date';
import { Card, DepartementSelect, EmptyState, ErrorState, Kpi, ListSkeleton, QuickActionCard } from '@components';
import DuplicateSurveyModal from '@/components/Questionnaire/DuplicateSurveyModal.vue';
import type { Survey } from '@types';
const { libelle: libelleEtablissement, libelleGlobal } = useEtablissement();

const router = useRouter();
const surveyStore = useSurveyStore();
const responseStore = useResponseStore();
const userStore = useUsersStore();

const showDuplicateModal = ref(false);
const selectedSurveyToDuplicate = ref<Survey | null>(null);

// Scope management
const isGlobalQuality = computed(() => hasPermission('canViewAllQuestionnaires'));

const currentDepartmentName = computed(() => {
  return userStore?.departementDefaut?.libelle || 
         userStore?.departementDefaut?.sigle || 
         (userStore?.departements?.[0]?.libelle ?? 'Mon Département');
});

const selectedDepartement = ref<string | number>('all');

onMounted(async () => {
  if (!surveyStore.surveys || surveyStore.surveys.length === 0) {
    await surveyStore.loadQuestionnaires();
  }
});

function normalizeDeptColor(color?: string | null, fallback = '#16a34a'): string {
  if (!color || typeof color !== 'string') return fallback;
  const trimmed = color.trim();
  if (!trimmed) return fallback;
  return /^[0-9a-fA-F]{3,8}$/.test(trimmed) ? `#${trimmed}` : trimmed;
}

// Scoped Surveys
const scopedSurveys = computed<Survey[]>(() => {
  if (!surveyStore.surveys || surveyStore.surveys.length === 0) return [];
  if (isGlobalQuality.value && selectedDepartement.value === 'all') {
    return surveyStore.surveys;
  }
  if (selectedDepartement.value === 'global') {
    return surveyStore.surveys.filter(s => !s.departement && !(s as any).departementId);
  }
  if (selectedDepartement.value !== 'all') {
    return surveyStore.surveys.filter(s => {
      const sDept = (s as any).departementId || s.departement?.id;
      return !sDept || String(sDept) === String(selectedDepartement.value);
    });
  }
  return surveyStore.surveys;
});

const scopedPublishedSurveys = computed(() => 
  scopedSurveys.value.filter(s => s.status === 'published')
);

const scopedTotalResponses = computed(() => {
  return scopedSurveys.value.reduce((sum, s) => {
    const stats = getSurveyStats(s.uuid);
    return sum + stats.responded;
  }, 0);
});

const scopedAverageRate = computed(() => {
  if (scopedPublishedSurveys.value.length === 0) return 0;
  const rates = scopedPublishedSurveys.value.map(s => getSurveyStats(s.uuid).rate);
  return Math.round(rates.reduce((sum, r) => sum + r, 0) / rates.length);
});

const lastPublishedSurvey = computed<Survey | null>(() => {
  if (!scopedPublishedSurveys.value || scopedPublishedSurveys.value.length === 0) return null;
  return [...scopedPublishedSurveys.value].sort((a, b) => {
    const dateA = new Date(a.publishedAt || a.updatedAt || a.createdAt || 0).getTime();
    const dateB = new Date(b.publishedAt || b.updatedAt || b.createdAt || 0).getTime();
    return dateB - dateA;
  })[0];
});

const getSurveyDateValue = (date?: Date | string | number | null): number => {
  if (!date) return 0;
  const t = new Date(date).getTime();
  return Number.isNaN(t) ? 0 : t;
};

const completedSurveys = computed<Survey[]>(() => {
  if (!scopedSurveys.value || scopedSurveys.value.length === 0) return [];

  return scopedSurveys.value
    .filter(survey => {
      if (survey.status === 'closed') return true;
      const stats = getSurveyStats(survey.uuid);
      return survey.status === 'published' && stats.invited > 0 && stats.responded >= stats.invited;
    })
    .sort((a, b) => {
      const dateA = getSurveyDateValue((a as any).clotureLe || a.closingDate || a.updatedAt || a.publishedAt || a.createdAt);
      const dateB = getSurveyDateValue((b as any).clotureLe || b.closingDate || b.updatedAt || b.publishedAt || b.createdAt);
      return dateB - dateA;
    });
});

function openDuplicateModal(survey: Survey) {
  selectedSurveyToDuplicate.value = survey;
  showDuplicateModal.value = true;
}

async function confirmDuplicateSurvey(payload: { newTitle: string }) {
  if (!selectedSurveyToDuplicate.value) return;

  try {
    const duplicate = await surveyStore.duplicateSurvey(
      selectedSurveyToDuplicate.value.uuid,
      payload.newTitle
    );
    showDuplicateModal.value = false;
    selectedSurveyToDuplicate.value = null;
    if (duplicate) {
      showSuccess(`"${duplicate.title}" et ses paramètres ont été dupliqués.`, 'Questionnaire dupliqué');
    }
  } catch (error) {
    console.error('Failed to duplicate survey:', error);
    showDanger('Une erreur est survenue lors de la duplication.', 'Erreur');
  }
}

const { confirmer } = useConfirmation();

async function deleteSurvey(survey: Survey) {
  const ok = await confirmer({
    titre: 'Supprimer le questionnaire',
    message: `Supprimer définitivement « ${survey.title} » et toutes ses réponses ?`,
    libelle: 'Supprimer',
    danger: true,
  });
  if (!ok) return;
  try {
    await surveyStore.deleteSurvey(survey.uuid);
  } catch (e) {
    // apiCall a déjà affiché l'erreur du serveur.
  }
}


function getSurveyStats(surveyUuid: string) {
  const survey = surveyStore.surveys?.find(s => s.uuid === surveyUuid);
  const invited = (survey as any)?.totalInvited ?? responseStore.responsesBySurvey(surveyUuid).length;
  const responded = (survey as any)?.totalResponses ?? responseStore.completedResponses(surveyUuid).length;
  const rate = invited > 0 ? Math.round((responded / invited) * 100) : 0;
  return { 
    responded: Math.min(invited, responded), 
    invited, 
    rate: Math.min(100, rate) 
  };
}
</script>

<template>
  <div class="space-y-8">
    <!-- Scope / Périmètre de Pilotage Bar -->
    <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-2xl p-4.5 shadow-sm flex flex-col md:flex-row md:items-center justify-between gap-4">
      <div class="flex items-center gap-3.5">
        <div class="w-11 h-11 rounded-xl bg-blue-50 dark:bg-blue-950/50 border border-blue-200 dark:border-blue-800 flex items-center justify-center text-blue-600 dark:text-blue-400 shrink-0">
          <BuildingOfficeIcon class="w-6 h-6" />
        </div>
        <div>
          <div class="text-sm font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider">
            Périmètre de pilotage qualité
          </div>
          <div class="text-base font-bold text-gray-900 dark:text-white flex items-center gap-2 mt-0.5">
            <span v-if="isGlobalQuality">Démarche qualité — {{ libelleEtablissement }}</span>
            <span v-else>Département {{ currentDepartmentName }}</span>
            <Tag 
              :value="isGlobalQuality ? 'Tous départements' : 'Département'" 
              :severity="isGlobalQuality ? 'info' : 'secondary'"
              class="text-sm font-semibold"
            />
          </div>
        </div>
      </div>

      <!-- Scope Selector for Global Quality Managers -->
      <div v-if="isGlobalQuality" class="flex flex-col sm:flex-row sm:items-center gap-2.5">
        <label for="dept-scope-select" class="text-sm font-semibold text-gray-600 dark:text-gray-300 whitespace-nowrap">
          Filtrer par département :
        </label>
        <DepartementSelect
          input-id="dept-scope-select"
          v-model="selectedDepartement"
          include-all
          :all-label="`Tous les départements (${libelleEtablissement})`"
          include-global
          :global-label="`Uniquement ${libelleGlobal}`"
          global-value="global"
          filter
          class="w-full sm:w-72"
        />
      </div>
      <div v-else class="text-sm text-gray-500 dark:text-gray-400 italic">
        Vue restreinte aux enquêtes et formations de votre département
      </div>
    </div>

    <!-- Base Quality Metrics Banner -->
    <section aria-label="Statistiques clés" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
      <Kpi label="Campagnes dans le périmètre" :value="scopedSurveys.length" :icon="DocumentTextIcon" color="blue" />
      <Kpi label="Enquêtes publiées" :value="scopedPublishedSurveys.length" :icon="RocketLaunchIcon" color="green" />
      <Kpi label="Réponses collectées" :value="scopedTotalResponses" :icon="ChatBubbleLeftRightIcon" color="teal" />
      <Kpi label="Taux moyen de retour" :value="scopedAverageRate + '%'" :icon="ArrowTrendingUpIcon" color="orange" />
    </section>

    <!-- Quick Actions Row -->
    <section aria-label="Actions rapides" class="grid grid-cols-1 lg:grid-cols-3 gap-6">
      <QuickActionCard
        title="Créer une enquête"
        description="Concevoir un nouveau questionnaire d'évaluation"
        :icon="PlusIcon"
        color="blue"
        button-label="Créer"
        :to="{ name: 'questionnaire_builder', params: { id: 'new' } }"
      />

      <QuickActionCard
        title="Modèles"
        description="Créer un questionnaire depuis la bibliothèque de modèles"
        :icon="DocumentDuplicateIcon"
        color="green"
        button-label="Parcourir les modèles"
        @action="router.push({ name: 'questionnaire_modeles' })"
      />

      <QuickActionCard
        title="Tous les questionnaires"
        description="Consulter et administrer la liste exhaustive"
        :icon="ListBulletIcon"
        color="purple"
        button-label="Voir la liste"
        :to="{ name: 'questionnaire_enquetes-liste' }"
      />
    </section>

    <!-- Dynamic Content Section -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
      <!-- Left: Quality Campaigns Synthesis Table (2/3 width) -->
      <section aria-labelledby="campaigns-synthesis-title" class="lg:col-span-2 space-y-4">
        <Card 
          title="Campagnes d'Évaluation Qualité" 
          subtitle="Suivi de la participation et accès direct au suivi détaillé sans ressaisie" 
          icon="pi pi-chart-bar" 
          color="blue"
        >
          <template #header-actions>
            <router-link 
              :to="{ name: 'questionnaire_enquetes-liste' }" 
              class="text-sm font-semibold text-primary-600 hover:text-primary-700 dark:text-primary-400 flex items-center gap-1.5 focus:outline-none focus:ring-2 focus:ring-primary-500 rounded px-1.5 py-0.5"
            >
              <span>Voir toute la liste</span>
              <i class="pi pi-arrow-right text-sm" aria-hidden="true"></i>
            </router-link>
          </template>

          <ErrorState v-if="surveyStore.hasLoadError" compact />
          <ListSkeleton v-else-if="surveyStore.isLoadingSurveys" />
          <div v-else-if="scopedSurveys.length > 0" class="overflow-x-auto -mx-5 -mb-5">
            <table class="w-full text-left text-sm border-collapse">
              <thead>
                <tr class="border-b border-gray-200 dark:border-gray-700 text-sm font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider bg-gray-50/70 dark:bg-gray-800/40">
                  <th scope="col" class="py-3 px-5">Enquête / Campagne</th>
                  <th scope="col" class="py-3 px-4">Portée</th>
                  <th scope="col" class="py-3 px-4">Statut</th>
                  <th scope="col" class="py-3 px-4">Participation</th>
                  <th scope="col" class="py-3 px-4">Période</th>
                  <th scope="col" class="py-3 px-5 text-right">Actions</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-gray-150 dark:divide-gray-800 bg-white dark:bg-gray-850">
                <tr 
                  v-for="survey in scopedSurveys" 
                  :key="survey.uuid" 
                  class="hover:bg-gray-50/80 dark:hover:bg-gray-800/50 transition-colors"
                >
                  <td class="py-3.5 px-5">
                    <div class="font-bold text-gray-900 dark:text-white">{{ survey.title }}</div>
                    <div v-if="survey.description" class="text-sm text-gray-500 dark:text-gray-400 truncate max-w-xs mt-0.5">
                      {{ survey.description }}
                    </div>
                  </td>
                  <td class="py-3.5 px-4 whitespace-nowrap">
                    <span
                      v-if="survey.departement"
                      class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-sm font-semibold border shadow-2xs"
                      :style="{
                        backgroundColor: `${normalizeDeptColor(survey.departement.couleur)}15`,
                        color: normalizeDeptColor(survey.departement.couleur),
                        borderColor: `${normalizeDeptColor(survey.departement.couleur)}40`
                      }"
                    >
                      <span
                        class="w-1.5 h-1.5 rounded-full shrink-0"
                        :style="{ backgroundColor: normalizeDeptColor(survey.departement.couleur) }"
                      ></span>
                      <span>{{ survey.departement.libelle || `Dpt ${survey.departement.id}` }}</span>
                    </span>
                    <span
                      v-else
                      class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-sm font-medium text-slate-600 dark:text-slate-400 bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700"
                    >
                      <span>{{ libelleGlobal }}</span>
                    </span>
                  </td>
                  <td class="py-3.5 px-4 whitespace-nowrap">
                    <Tag 
                      :value="survey.status === 'published' ? 'Publiée' : survey.status === 'closed' ? 'Clôturée' : 'Brouillon'"
                      :severity="survey.status === 'published' ? 'success' : survey.status === 'closed' ? 'secondary' : 'warn'"
                      class="text-sm font-semibold"
                    />
                  </td>
                  <td class="py-3.5 px-4 min-w-[170px]">
                    <div class="flex items-center justify-between text-sm mb-1">
                      <span class="text-gray-600 dark:text-gray-300 font-medium">
                        {{ getSurveyStats(survey.uuid).responded }} / {{ getSurveyStats(survey.uuid).invited }}
                      </span>
                      <span class="font-bold text-gray-900 dark:text-white">
                        {{ getSurveyStats(survey.uuid).rate }}%
                      </span>
                    </div>
                    <div 
                      class="w-full bg-gray-200 dark:bg-gray-700 rounded-full h-1.5 overflow-hidden"
                      role="progressbar"
                      :aria-valuenow="getSurveyStats(survey.uuid).rate"
                      aria-valuemin="0"
                      aria-valuemax="100"
                    >
                      <div 
                        class="h-1.5 rounded-full transition-all duration-500"
                        :class="[
                          getSurveyStats(survey.uuid).rate >= 60 ? 'bg-emerald-500' :
                          getSurveyStats(survey.uuid).rate >= 30 ? 'bg-amber-500' : 'bg-primary-500'
                        ]"
                        :style="{ width: `${getSurveyStats(survey.uuid).rate}%` }"
                      ></div>
                    </div>
                  </td>
                  <td class="py-3.5 px-4 text-sm text-gray-600 dark:text-gray-400 whitespace-nowrap">
                    <span v-if="survey.closingDate">Jusqu'au {{ formatDate(survey.closingDate) }}</span>
                    <span v-else-if="survey.publishedAt">Publiée le {{ formatDate(survey.publishedAt) }}</span>
                    <span v-else>Créée le {{ formatDate(survey.createdAt) }}</span>
                  </td>
                  <td class="py-3.5 px-5 text-right whitespace-nowrap">
                    <div class="inline-flex items-center gap-1.5">
                      <!-- Direct Link to existing Responses & Reminders (No duplication!) -->
                      <router-link 
                        v-if="survey.status === 'published'"
                        :to="{ name: 'questionnaire_responses', params: { id: survey.uuid } }"
                        v-tooltip.top="'Suivi des répondants & Relances'"
                        class="inline-flex items-center gap-1 px-2.5 py-1 text-sm font-semibold rounded-lg text-emerald-700 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-950/40 hover:bg-emerald-100 dark:hover:bg-emerald-900/60 border border-emerald-300 dark:border-emerald-800 transition-colors focus:outline-none focus:ring-2 focus:ring-emerald-500"
                      >
                        <i class="pi pi-users text-sm" aria-hidden="true"></i>
                        <span class="hidden sm:inline">Suivi & Relances</span>
                      </router-link>

                      <!-- Direct Link to Analytics -->
                      <router-link 
                        v-if="survey.status === 'published'"
                        :to="{ name: 'questionnaire_analytics', params: { id: survey.uuid } }"
                        v-tooltip.top="'Synthèse des résultats'"
                        class="inline-flex items-center gap-1 px-2.5 py-1 text-sm font-semibold rounded-lg text-purple-700 dark:text-purple-300 bg-purple-50 dark:bg-purple-950/40 hover:bg-purple-100 dark:hover:bg-purple-900/60 border border-purple-300 dark:border-purple-800 transition-colors focus:outline-none focus:ring-2 focus:ring-purple-500"
                      >
                        <i class="pi pi-chart-pie text-sm" aria-hidden="true"></i>
                        <span class="hidden sm:inline">Résultats</span>
                      </router-link>

                      <!-- Edit Builder -->
                      <router-link 
                        :to="{ name: 'questionnaire_builder', params: { id: survey.uuid } }"
                        v-tooltip.top="'Modifier le questionnaire'"
                        class="p-1.5 text-orange-700 dark:text-orange-300 bg-orange-50 dark:bg-orange-950/40 hover:bg-orange-100 dark:hover:bg-orange-900/60 border border-orange-200 dark:border-orange-800 rounded-lg transition-colors focus:outline-none focus:ring-2 focus:ring-orange-500"
                      >
                        <PencilIcon class="w-4 h-4" aria-hidden="true" />
                      </router-link>

                      <!-- Dropdown menu for duplicate / delete -->
                      <Menu as="div" class="relative inline-block text-left">
                        <MenuButton 
                          v-tooltip.top="'Plus d\'options'"
                          class="p-1.5 text-gray-600 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white hover:bg-gray-100 dark:hover:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-lg transition-colors cursor-pointer focus:outline-none focus:ring-2 focus:ring-primary-500"
                        >
                          <EllipsisVerticalIcon class="w-4 h-4" aria-hidden="true" />
                        </MenuButton>
                        <MenuItems class="survey-menu">
                          <MenuItem v-slot="{ active }">
                            <button 
                              @click="openDuplicateModal(survey)"
                              :class="[active ? 'bg-gray-100 dark:bg-gray-700' : '', 'menu-item w-full']"
                              role="menuitem"
                            >
                              <DocumentDuplicateIcon class="w-4 h-4 text-gray-700 dark:text-gray-300" aria-hidden="true" />
                              <span>Dupliquer</span>
                            </button>
                          </MenuItem>
                          <MenuItem v-slot="{ active }">
                            <button 
                              @click="deleteSurvey(survey)"
                              :class="[active ? 'bg-red-50 dark:bg-red-950/40' : '', 'menu-item w-full text-red-700 dark:text-red-400 font-medium']"
                              role="menuitem"
                            >
                              <TrashIcon class="w-4 h-4 text-red-700 dark:text-red-400" aria-hidden="true" />
                              <span>Supprimer</span>
                            </button>
                          </MenuItem>
                        </MenuItems>
                      </Menu>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <!-- Empty State -->
          <EmptyState 
            v-else
            title="Aucune campagne d'enquête pour ce périmètre"
            description="Créez votre première enquête ou utilisez un modèle pour débuter."
            icon="pi pi-chart-bar"
            color="blue"
            action-label="Créer une enquête"
            action-icon="pi pi-plus"
            @action="router.push({ name: 'questionnaire_builder', params: { id: 'new' } })"
          />
        </Card>
      </section>

      <!-- Right: Summary Configuration & Completed Surveys (1/3 width) -->
      <aside aria-label="Synthèses et questionnaires complétés" class="space-y-6">
        <!-- Published Feedback Stats Manager Card -->
        <Card title="Synthèse étudiants" subtitle="Configuration des synthèses de résultats" icon="pi pi-chart-pie" color="blue">
          <p class="text-gray-700 dark:text-gray-300 text-sm mb-4 leading-relaxed">
            Configurez les synthèses de résultats publiées et visibles par les étudiants.
          </p>
          <div v-if="lastPublishedSurvey" class="p-4 rounded-xl bg-gray-50 dark:bg-gray-900/60 border border-gray-200 dark:border-gray-700 text-center space-y-1">
            <p class="text-sm text-gray-600 dark:text-gray-400 font-semibold uppercase tracking-wider">Dernière publication</p>
            <p class="font-bold text-gray-900 dark:text-white text-sm">{{ lastPublishedSurvey.title }}</p>
            <p class="text-sm text-gray-600 dark:text-gray-300">
              Publié le {{ formatDate(lastPublishedSurvey.publishedAt || lastPublishedSurvey.updatedAt) }}
            </p>
            <div class="pt-2">
              <router-link 
                :to="{ name: 'questionnaire_analytics', params: { id: lastPublishedSurvey.uuid } }" 
                class="inline-flex items-center gap-1.5 text-sm bg-primary-100 dark:bg-primary-950 text-primary-800 dark:text-primary-200 hover:bg-primary-200 dark:hover:bg-primary-900 border border-primary-300 dark:border-primary-800 px-3 py-1.5 rounded-lg font-semibold transition-colors focus:outline-none focus:ring-2 focus:ring-primary-500"
              >
                <ChartBarIcon class="w-3.5 h-3.5" aria-hidden="true" />
                Voir les résultats
              </router-link>
            </div>
          </div>
          <EmptyState v-else compact icon="pi pi-send" title="Aucun questionnaire publié pour le moment" />
        </Card>

        <!-- Completed Surveys Card -->
        <Card
          title="Questionnaires complétés"
          subtitle="Enquêtes clôturées ou à 100 % de participation"
          icon="pi pi-check-circle"
          color="emerald"
        >
          <template #header-actions>
            <Tag :value="String(completedSurveys.length)" severity="success" class="text-sm font-bold" />
          </template>

          <ErrorState v-if="surveyStore.hasLoadError" compact />
          <ListSkeleton v-else-if="surveyStore.isLoadingSurveys" />
          <div v-else-if="completedSurveys.length > 0" class="space-y-3 max-h-[400px] overflow-y-auto pr-1">
            <div
              v-for="survey in completedSurveys"
              :key="survey.uuid"
              class="p-3.5 rounded-xl bg-gray-50 dark:bg-gray-900/50 border border-gray-200/80 dark:border-gray-700/80 hover:border-emerald-300 dark:hover:border-emerald-700 transition-colors space-y-2"
            >
              <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                  <h3 class="font-bold text-sm text-gray-900 dark:text-white leading-snug truncate">
                    {{ survey.title || 'Sans titre' }}
                  </h3>
                  <div class="flex items-center gap-1.5 mt-1 text-sm text-gray-600 dark:text-gray-400">
                    <span
                      class="w-2 h-2 rounded-full shrink-0"
                      :style="{ backgroundColor: survey.departement ? normalizeDeptColor(survey.departement.couleur) : '#64748b' }"
                    />
                    <span class="truncate">
                      {{ survey.departement ? (survey.departement.libelle || `Dpt ${survey.departement.id}`) : libelleGlobal }}
                    </span>
                  </div>
                </div>
                <Tag
                  :value="survey.status === 'closed'
                    ? ((survey as any).resultatsPubliesLe ? 'Résultats publiés' : 'Clôturée')
                    : '100 % répondu'"
                  :severity="survey.status === 'closed'
                    ? ((survey as any).resultatsPubliesLe ? 'success' : 'secondary')
                    : 'success'"
                  class="text-sm font-semibold shrink-0"
                />
              </div>

              <div class="flex items-center justify-between gap-2 pt-1 text-sm text-gray-600 dark:text-gray-400">
                <div class="flex items-center gap-2 min-w-0 truncate">
                  <span class="font-semibold text-gray-800 dark:text-gray-200">
                    {{ getSurveyStats(survey.uuid).responded }} / {{ getSurveyStats(survey.uuid).invited }}
                    ({{ getSurveyStats(survey.uuid).rate }}%)
                  </span>
                  <span aria-hidden="true">·</span>
                  <span class="truncate">
                    <template v-if="survey.status === 'closed'">
                      Clôturée le {{ formatDate((survey as any).clotureLe || survey.closingDate || survey.updatedAt) }}
                    </template>
                    <template v-else>
                      Complétée le {{ formatDate(survey.updatedAt || survey.publishedAt) }}
                    </template>
                  </span>
                </div>

                <router-link
                  :to="{ name: 'questionnaire_analytics', params: { id: survey.uuid } }"
                  class="inline-flex items-center gap-1 text-sm font-semibold text-emerald-700 dark:text-emerald-300 hover:underline shrink-0 focus:outline-none focus:ring-2 focus:ring-emerald-500 rounded px-1"
                >
                  <ChartBarIcon class="w-3.5 h-3.5" aria-hidden="true" />
                  Résultats
                </router-link>
              </div>
            </div>
          </div>

          <EmptyState
            v-else
            compact
            icon="pi pi-check-circle"
            color="emerald"
            title="Aucun questionnaire complété"
            description="Les enquêtes clôturées ou ayant atteint 100 % de participation apparaîtront ici."
          />
        </Card>
      </aside>
    </div>


    <!-- Duplicate Survey Modal -->
    <DuplicateSurveyModal
      v-if="showDuplicateModal && selectedSurveyToDuplicate"
      :survey="selectedSurveyToDuplicate"
      @close="showDuplicateModal = false; selectedSurveyToDuplicate = null"
      @confirm="confirmDuplicateSurvey"
    />
  </div>
</template>

<style scoped>
@reference "../../assets/tailwind.css";

.card {
  @apply transition-all duration-200;
}

.survey-menu {
  @apply absolute right-0 mt-2 w-48 bg-white dark:bg-gray-800 rounded-lg shadow-lg border border-gray-200 dark:border-gray-700 z-50 py-1;
}

.menu-item {
  @apply flex items-center space-x-2 px-3 py-2 text-sm text-gray-800 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors border-0 bg-transparent text-left cursor-pointer;
}
</style>

