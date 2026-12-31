<script setup lang="ts">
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
} from '@heroicons/vue/24/outline';
import Tag from 'primevue/tag';
import Tabs from 'primevue/tabs';
import TabList from 'primevue/tablist';
import Tab from 'primevue/tab';
import TabPanels from 'primevue/tabpanels';
import TabPanel from 'primevue/tabpanel';
import { useSurveyStore } from '@/stores/survey';
import { useResponseStore } from '@/stores/responses';
import { useUsersStore } from '@stores';
import { hasPermission } from '@utils/permissions';
import { formatDate } from '@/utils/date';
import { Card, DepartementSelect, EmptyState, ErrorState, Kpi, ListSkeleton, QuickActionCard } from '@components';
import SurveyActions from '@/components/Questionnaire/SurveyActions.vue';
import DiffusionTab from '@/components/Dashboard/DiffusionTab.vue';
import RestitutionTab from '@/components/Dashboard/RestitutionTab.vue';
import type { Survey } from '@types';
const { libelle: libelleEtablissement, libelleGlobal } = useEtablissement();

const router = useRouter();
const surveyStore = useSurveyStore();
const responseStore = useResponseStore();
const userStore = useUsersStore();

const activeTab = ref('campagnes');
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

const closedSurveys = computed(() => scopedSurveys.value.filter(s => s.status === 'closed'));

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

    <!-- Campagnes, diffusion, retour aux répondants et questionnaires complétés en onglets -->
    <Card bare tag="section" class="overflow-hidden">
      <Tabs v-model:value="activeTab">
        <TabList>
          <Tab value="campagnes">
            <span class="inline-flex items-center gap-2">
              <i class="pi pi-chart-bar" aria-hidden="true"></i>
              Campagnes d'Évaluation Qualité
            </span>
          </Tab>
          <Tab value="diffusion">
            <span class="inline-flex items-center gap-2">
              <i class="pi pi-share-alt" aria-hidden="true"></i>
              Diffusion des résultats
            </span>
          </Tab>
          <Tab value="restitution">
            <span class="inline-flex items-center gap-2">
              <i class="pi pi-comments" aria-hidden="true"></i>
              Vous avez dit, nous avons fait
            </span>
          </Tab>
          <Tab value="completes">
            <span class="inline-flex items-center gap-2">
              <i class="pi pi-check-circle" aria-hidden="true"></i>
              Questionnaires complétés
              <Tag :value="String(completedSurveys.length)" severity="success" class="text-sm font-bold" />
            </span>
          </Tab>
        </TabList>
        <TabPanels>
          <TabPanel value="campagnes">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
              <p class="text-sm text-gray-600 dark:text-gray-400">
                Suivi de la participation et accès direct au suivi détaillé sans ressaisie
              </p>
              <router-link 
                :to="{ name: 'questionnaire_enquetes-liste' }" 
                class="text-sm font-semibold text-primary-600 hover:text-primary-700 dark:text-primary-400 flex items-center gap-1.5 focus:outline-none focus:ring-2 focus:ring-primary-500 rounded px-1.5 py-0.5"
              >
                <span>Voir toute la liste</span>
                <i class="pi pi-arrow-right text-sm" aria-hidden="true"></i>
              </router-link>
            </div>

            <ErrorState v-if="surveyStore.hasLoadError" compact />
            <ListSkeleton v-else-if="surveyStore.isLoadingSurveys" />
            <div v-else-if="scopedSurveys.length > 0" class="overflow-x-auto">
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
                      <SurveyActions :survey="survey" />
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
          </TabPanel>

          <TabPanel value="diffusion">
            <DiffusionTab :surveys="closedSurveys" :is-loading="surveyStore.isLoadingSurveys" :has-error="surveyStore.hasLoadError" />
          </TabPanel>

          <TabPanel value="restitution">
            <RestitutionTab :surveys="closedSurveys" :is-loading="surveyStore.isLoadingSurveys" :has-error="surveyStore.hasLoadError" />
          </TabPanel>

          <TabPanel value="completes">
            <p class="text-sm text-gray-600 dark:text-gray-400 mb-4">
              Enquêtes clôturées ou à 100 % de participation
            </p>

            <ErrorState v-if="surveyStore.hasLoadError" compact />
            <ListSkeleton v-else-if="surveyStore.isLoadingSurveys" />
            <div v-else-if="completedSurveys.length > 0" class="grid grid-cols-1 lg:grid-cols-2 gap-3 max-h-[400px] overflow-y-auto pr-1">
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
          </TabPanel>
        </TabPanels>
      </Tabs>
    </Card>
  </div>
</template>

<style scoped>
@reference "../../assets/tailwind.css";

.card {
  @apply transition-all duration-200;
}
</style>

