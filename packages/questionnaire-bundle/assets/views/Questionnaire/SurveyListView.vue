<script setup lang="ts">
import { useEtablissement } from '@/composables/useEtablissement';
import { computed, onMounted, ref, watch } from 'vue';
import { FilterMatchMode } from '@primevue/core/api';
import {
  PlusIcon,
  DocumentTextIcon,
  RocketLaunchIcon,
  PencilIcon,
  ExclamationCircleIcon,
  CalendarIcon
} from '@heroicons/vue/24/outline';
import { getQuestionnairesService } from '@/service/questionnaire_service';
import SurveyActions from '@/components/Questionnaire/SurveyActions.vue';
import { formatDate } from '@/utils/date';
import { Card, DepartementSelect, EmptyState, ErrorState, HeaderComponent, Kpi, ListSkeleton, PermissionGuard } from '@components';
import ActionButtonVertical from '@components/components/ActionButtonVertical.vue';
const { libelleGlobal } = useEtablissement();


const statuts = [
  { label: 'Publié', value: 'published', severity: 'success' },
  { label: 'Brouillon', value: 'draft', severity: 'warn' },
  { label: 'Fermé', value: 'closed', severity: 'danger' },
];

const questionnaires = ref<any[]>([]);
const nbQuestionnaires = ref(0);
const loading = ref(true);
const hasError = ref(false);
const page = ref(0);
const rowOptions = [30, 60, 120];

const limit = ref(rowOptions[0]);
const offset = computed(() => Number(limit.value * page.value));

const filters = ref({
  global: { value: null, matchMode: FilterMatchMode.CONTAINS },
  titre: { value: null, matchMode: FilterMatchMode.CONTAINS },
  statut: { value: null, matchMode: FilterMatchMode.EQUALS },
  departement: { value: null, matchMode: FilterMatchMode.EQUALS }
});

const fetchQuestionnaires = async () => {
  loading.value = true;
  hasError.value = false;
  try {
    // Les modèles ont leur propre page (bibliothèque).
    const apiParams: Record<string, any> = { estModele: false };

    const searchTitle = filters.value.titre?.value || filters.value.global?.value;
    if (searchTitle && String(searchTitle).trim()) {
      apiParams.title = String(searchTitle).trim();
    }

    if (filters.value.statut?.value) {
      const sVal = typeof filters.value.statut.value === 'object' ? filters.value.statut.value : filters.value.statut.value;
      if (sVal) apiParams.status = sVal;
    }

    const deptVal = typeof filters.value.departement?.value === 'object' ? filters.value.departement.value : filters.value.departement?.value;
    if (deptVal !== undefined && deptVal !== null && deptVal !== 'all') {
      if (deptVal === 'global') {
        apiParams['exists[departement]'] = 'false';
      } else {
        apiParams.departement = `/api/structure_departements/${deptVal}`;
      }
    }

    const data = await getQuestionnairesService(page.value + 1, apiParams);
    nbQuestionnaires.value = data['totalItems'];
    questionnaires.value = data['member'];
  } catch (error) {
    console.error('Erreur lors du chargement des questionnaires:', error);
    hasError.value = true;
  } finally {
    loading.value = false;
  }
};

onMounted(async () => {
  await fetchQuestionnaires();
});

async function onPageChange(event: any) {
  page.value = event.page;
  await fetchQuestionnaires();
}

watch(filters, async () => {
  page.value = 0;
  await fetchQuestionnaires();
}, { deep: true });

const getStatusLabel = (status: string) => {
  const labels: Record<string, string> = {
    published: 'Publié',
    draft: 'Brouillon',
    closed: 'Fermé'
  };
  return labels[status] || status;
};

const getStatusSeverity = (status: string) => {
  const severities: Record<string, 'success' | 'warn' | 'danger' | 'info' | undefined> = {
    published: 'success',
    draft: 'warn',
    closed: 'danger'
  };
  return severities[status] || 'info';
};

const countByStatus = (status: string) => {
  if (!questionnaires.value) return 0;
  return questionnaires.value.filter((q: any) => q.status === status).length;
};

/** Participation réelle, fournie par l'API (totalInvited / totalResponses du questionnaire). */
const getSurveyStats = (surveyUuid: string) => {
  const survey = questionnaires.value.find((q: any) => q.uuid === surveyUuid);
  const invited = Number(survey?.totalInvited ?? 0);
  const responded = Number(survey?.totalResponses ?? 0);
  return {
    responded,
    invited,
    // Arrondi inférieur : 100 % n'apparaît que lorsque toutes les personnes invitées ont répondu.
    rate: invited > 0 ? Math.floor((responded / invited) * 100) : 0,
    complet: invited > 0 && responded >= invited,
  };
};

</script>

<template>
  <div class="space-y-6">
    <HeaderComponent icon="pi pi-list" titre="Liste des questionnaires"
      description="Gérez l'ensemble des enquêtes, consultez les taux de réponse et exportez les rapports">
      <template #actions>
        <PermissionGuard permission="canManageQuestionnaires">
          <ActionButtonVertical :to="{ name: 'questionnaire_builder', params: { id: 'new' } }" :icon="PlusIcon"
            label="Créer un questionnaire" severity="primary" />
        </PermissionGuard>
      </template>
    </HeaderComponent>

    <!-- Summary KPI cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4 mb-8">
      <Kpi label="Total" :value="nbQuestionnaires || 0" :icon="DocumentTextIcon" color="blue" />
      <Kpi label="Publiés" :value="countByStatus('published')" :icon="RocketLaunchIcon" color="green" />
      <Kpi label="Brouillons" :value="countByStatus('draft')" :icon="PencilIcon" color="yellow" />
      <Kpi label="Fermés" :value="countByStatus('closed')" :icon="ExclamationCircleIcon" color="red" />
    </div>

    <!-- Main List Card -->
    <Card body-class="overflow-hidden">
      <ErrorState v-if="hasError" compact />
      <DataTable v-else v-model:filters="filters" :value="questionnaires" lazy stripedRows paginator :first="offset"
        :rows="limit" :rowsPerPageOptions="rowOptions" :totalRecords="nbQuestionnaires" dataKey="id" filterDisplay="row"
        :loading="loading" @page="onPageChange($event)" @update:rows="limit = $event" :globalFilterFields="['titre']"
        class="p-datatable-responsive ui-table-compact">
        <template #header>
          <div class="flex flex-col sm:flex-row justify-between items-center gap-4 mb-4">
            <h3 class="text-lg font-bold text-gray-800 dark:text-white">Registre des Enquêtes</h3>
            <IconField>
              <InputIcon>
                <i class="pi pi-search" />
              </InputIcon>
              <InputText v-model="filters['global'].value" aria-label="Rechercher un questionnaire" placeholder="Rechercher un titre..."
                class="py-2 px-3 rounded-lg shadow-sm border border-gray-300 dark:border-gray-700" />
            </IconField>
          </div>
        </template>

        <template #empty>
          <EmptyState title="Aucun questionnaire trouvé" description="Modifiez vos filtres ou créez un questionnaire." icon="pi pi-search" compact />
        </template>

        <template #loading>
          <ListSkeleton />
        </template>

        <!-- Titre -->
        <Column field="titre" :showFilterMenu="false" header="Titre" style="min-width: 15rem">
          <template #body="{ data }">
            <span class="font-bold text-gray-900 dark:text-white block">{{ data.title }}</span>
            <span v-if="data.description"
              class="text-sm text-gray-500 dark:text-gray-400 mt-0.5 line-clamp-1 max-w-xs">{{ data.description
              }}</span>
          </template>
          <template #filter="{ filterModel, filterCallback }">
            <InputText v-model="filterModel.value" type="text" @input="filterCallback()" aria-label="Filtrer par titre" placeholder="Filtrer par titre"
              class="w-full text-sm border border-gray-300 dark:border-gray-700 rounded p-1 px-2 focus:ring-1 focus:ring-primary-500" />
          </template>
        </Column>

        <!-- Statut -->
        <Column field="statut" header="Statut" :showFilterMenu="false" style="min-width: 10rem">
          <template #body="{ data }">
            <Tag :value="getStatusLabel(data.status)" :severity="getStatusSeverity(data.status)" />
          </template>
          <template #filter="{ filterModel, filterCallback }">
            <Select v-model="filterModel.value" @change="filterCallback()" :options="statuts" aria-label="Filtrer par statut" placeholder="Filtrer"
              style="min-width: 10rem" :showClear="true" class="border border-gray-300 dark:border-gray-700">
              <template #value="slotProps">
                <div v-if="slotProps.value" class="flex items-center">
                  <Tag :value="slotProps.value.label" :severity="slotProps.value.severity" />
                </div>
                <span v-else class="text-gray-500 text-sm">Choisir</span>
              </template>
              <template #option="slotProps">
                <Tag :value="slotProps.option.label" :severity="slotProps.option.severity" />
              </template>
            </Select>
          </template>
        </Column>

        <!-- Département / Portée -->
        <Column field="departement" header="Département" :showFilterMenu="false" style="min-width: 12rem">
          <template #body="{ data }">
            <span
              v-if="data.departement"
              class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-sm font-semibold shadow-2xs border"
              :style="{
                backgroundColor: data.departement.couleur ? `${data.departement.couleur}15` : '#f0fdf4',
                color: data.departement.couleur || '#16a34a',
                borderColor: data.departement.couleur ? `${data.departement.couleur}40` : '#bbf7d0'
              }"
            >
              <span
                class="w-2 h-2 rounded-full shrink-0"
                :style="{ backgroundColor: data.departement.couleur || '#16a34a' }"
              ></span>
              <span class="truncate max-w-[130px]">{{ data.departement.libelle || `Dpt ${data.departement.id}` }}</span>
            </span>
            <span
              v-else
              class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-sm font-medium text-slate-700 dark:text-slate-300 bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 shadow-2xs"
            >
              <span class="w-2 h-2 rounded-full bg-slate-400 shrink-0"></span>
              <span>{{ libelleGlobal }}</span>
            </span>
          </template>
          <template #filter="{ filterModel, filterCallback }">
            <DepartementSelect
              v-model="filterModel.value"
              include-all
              include-global
              global-value="global"
              :global-label="libelleGlobal"
              placeholder="Tous"
              :show-clear="true"
              style="min-width: 11rem"
              class="border border-gray-300 dark:border-gray-700 text-sm"
              @change="filterCallback()"
            />
          </template>
        </Column>

        <!-- Date de création -->
        <Column header="Date de création" style="min-width: 10rem">
          <template #body="{ data }">
            <div class="flex items-center gap-1.5 text-sm text-gray-700 dark:text-gray-300">
              <CalendarIcon class="w-4 h-4 text-gray-400 shrink-0" />
              {{ formatDate(data.createdAt || data.created) }}
            </div>
          </template>
        </Column>

        <!-- Participation -->
        <Column header="Participation" style="min-width: 14rem">
          <template #body="{ data }">
            <div v-if="data.status !== 'draft'" class="space-y-1">
              <div class="flex justify-between text-sm font-semibold">
                <span class="text-gray-500 dark:text-gray-400">
                  {{ getSurveyStats(data.uuid).responded }} / {{ getSurveyStats(data.uuid).invited }}
                </span>
                <Tag v-if="getSurveyStats(data.uuid).complet" value="Complet" severity="success" icon="pi pi-check-circle" />
                <span v-else class="text-gray-900 dark:text-white">{{ getSurveyStats(data.uuid).rate }}%</span>
              </div>
              <div class="w-full bg-gray-200 dark:bg-gray-700 rounded-full h-1.5">
                <div
                  class="h-1.5 rounded-full transition-all duration-500"
                  :class="getSurveyStats(data.uuid).complet ? 'bg-emerald-500' : 'bg-gradient-to-r from-primary-500 to-primary-600'"
                  :style="{ width: `${getSurveyStats(data.uuid).rate}%` }"></div>
              </div>
            </div>
            <span v-else class="text-sm text-gray-500 dark:text-gray-400 italic">
              Non publié (Brouillon)
            </span>
          </template>
        </Column>

        <!-- Actions -->
        <Column :showFilterMenu="false" header="Actions" style="min-width: 20rem" headerClass="text-right"
          bodyClass="text-right">
          <template #body="{ data }">
            <SurveyActions :survey="data" @changed="fetchQuestionnaires" />
          </template>
        </Column>

        <template #footer>
          <div class="text-sm font-semibold text-gray-700 dark:text-gray-300">
            {{ nbQuestionnaires }} résultat(s).
          </div>
        </template>
      </DataTable>
    </Card>
  </div>
</template>
