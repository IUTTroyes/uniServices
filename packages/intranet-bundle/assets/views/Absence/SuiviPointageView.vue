<script setup>
import ContexteSelection from '@components/components/Structure/ContexteSelection.vue';
import {computed, onMounted, onUnmounted, ref, watch} from "vue";
import { EmptyState, ErrorState, SimpleSkeleton, HeaderComponent, Kpi, ListSkeleton} from "@components";
import {useAnneeStore, useEtablissementStore, useUsersStore} from "@stores";
import { getAnneeService } from "@requests";
import { getEdtEventsService } from "@/service/edtEventService.js";
import { formatDateCourt, heuresMinutesDate } from "@helpers/date";

import {useRoute, useRouter} from "vue-router";
import {FilterMatchMode} from "@primevue/core/api";

const route = useRoute();
const router = useRouter();
const hasError = ref(false);
const anneeUniv = localStorage.getItem('selectedAnneeUniv') ? JSON.parse(localStorage.getItem('selectedAnneeUniv')) : { id: null };
const usersStore = useUsersStore();
const departementId = usersStore.departementDefaut.id;
const anneeStore = useAnneeStore();
const etablissementStore = useEtablissementStore();
const annees = ref([]);
const annee = ref({});
const etablissement = ref(null);
const isLoadingAnnee = ref(true);
const isLoadingAnnees = ref(false);
const isLoadingEtablissement = ref(true);
const events = ref([]);
const totalEvents = ref(0);
const isLoadingEvents = ref(false);
const page = ref(0);
const rowOptions = [10, 20, 50];
const limit = ref(rowOptions[0]);
const offset = computed(() => limit.value * page.value);
const filters = ref({
  'enseignement.display': {value: null, matchMode: FilterMatchMode.CONTAINS},
});
const FILTERS_DEBOUNCE_MS = 250;
let filtersDebounceTimeout = null;

const edusignScopeMessage = computed(() => {
  const edusignSettings = etablissement.value?.settings?.integrations?.edusign;
  const isEnabled = !!edusignSettings?.enabled;

  if (!isEnabled) {
    return null;
  }

  const rawScope = edusignSettings?.scope;
  const normalizedScope = Array.isArray(rawScope)
      ? rawScope.filter(item => ['FI', 'FC'].includes(item))
      : [];

  if (normalizedScope.length !== 1) {
    return null;
  }

  const [scope] = normalizedScope;
  return `Edusign est activé pour la ${scope} qui n'est donc pas disponible pour le suivi du pointage des présences.`;
});

onMounted(async () => {
  await getAnnees();
  await getAnnee();
  await getEtablissement();
});

const getEtablissement = async () => {
  try {
    isLoadingEtablissement.value = true;
    await etablissementStore.getEtablissement();
    etablissement.value = etablissementStore.etablissement;
  } catch (error) {
    console.error("Erreur lors de la récupération de l'établissement :", error);
  } finally {
    isLoadingEtablissement.value = false;
  }
};

const getAnnees = async () => {
  if (anneeStore.annees && Array.isArray(anneeStore.annees) && anneeStore.annees.length > 0) {
    annees.value = anneeStore.annees;
    return;
  }
  try {
    isLoadingAnnees.value = true;
    const params = {
      departement: departementId,
      actif: true,
    };
    await anneeStore.getAnneesDepartement(params);
    annees.value = Array.isArray(anneeStore.annees) ? anneeStore.annees : [];
  } catch (error) {
    console.error("Erreur lors de la récupération des années :", error);
    hasError.value = true;
  } finally {
    isLoadingAnnees.value = false;
  }
};

const getAnnee = async () => {
  isLoadingAnnee.value = true;
  hasError.value = false;
  // Récupération de l'id de l'année via l'URL
  try {
    const anneeId = Number.parseInt(String(route.params.anneeId), 10);
    if (!Number.isNaN(anneeId)) {
      annee.value = annees.value.find((item) => item.id === anneeId) || annees.value[0] || {};
    } else {
      annee.value = annees.value[0] || {};
    }
    await anneeStore.setSelectedAnnee(annee.value);
  } catch (error) {
    hasError.value = true;
    console.error("Erreur lors de la récupération de l'année :", error);
  } finally {
    isLoadingAnnee.value = false;
  }
};

watch(annee, async (newAnnee, oldAnnee) => {
  if (newAnnee?.id === oldAnnee?.id) return;

  if (newAnnee?.id && String(route.params.anneeId) !== String(newAnnee.id)) {
    await router.replace({
      name: route.name,
      params: {
        ...route.params,
        anneeId: String(newAnnee.id),
      },
      query: route.query,
    });
  }

  await anneeStore.setSelectedAnnee(newAnnee);
  page.value = 0;

  // ICI: appeler les requêtes qui récupères les datas
  await getEdtEvents();
});

onUnmounted(() => {
  if (filtersDebounceTimeout) {
    clearTimeout(filtersDebounceTimeout);
  }
});

watch(filters, () => {
  page.value = 0;
  if (filtersDebounceTimeout) {
    clearTimeout(filtersDebounceTimeout);
  }
  filtersDebounceTimeout = setTimeout(() => {
    getEdtEvents();
  }, FILTERS_DEBOUNCE_MS);
}, {deep: true});

const getEdtEvents = async () => {
  try {
    const params = {
      annee: annee.value.id,
      anneeUniversitaire: anneeUniv.id,
      pagination: true,
      itemsPerPage: limit.value,
      page: page.value + 1,
      filters: filters.value,
    };

    events.value = await getEdtEventsService(params, '/pointage');
    totalEvents.value = events.value?.totalItems || 0;
  } catch (error) {
    console.error("Erreur lors de la récupération des événements :", error);
    hasError.value = true;
  } finally {
    isLoadingEvents.value = false;
  }
};

const onPageChange = async event => {
  limit.value = event.rows;
  page.value = event.page;
  await getEdtEvents();
};

const pointageStats = computed(() => {
  const list = Array.isArray(events.value) ? events.value : [];
  const total = totalEvents.value || list.length;
  const faits = list.filter(e => e.appel).length;
  const nonFaits = list.filter(e => !e.appel).length;
  return [
    { title: 'Total cours', value: total, color: 'blue', icon: 'pi pi-calendar' },
    { title: 'Appels réalisés', value: faits, color: 'green', icon: 'pi pi-check' },
    { title: 'Appels non réalisés', value: nonFaits, color: 'red', icon: 'pi pi-times' },
  ];
});
</script>

<template>
  <ContexteSelection titre="Année de travail" :valeur="[annee?.libelle].filter(Boolean).join(' · ')">
    <div class="flex flex-col gap-2"><label for="contexte-annee" class="text-sm font-semibold text-muted-color">Année de formation</label>
      <Select :loading="isLoadingAnnees" :disabled="isLoadingAnnees" input-id="contexte-annee" class="w-full sm:w-60" v-model="annee" option-label="libelle" :options="annees" placeholder="Changer d'année"/>
    </div>
  </ContexteSelection>

  <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
    <Kpi
      v-for="stat in pointageStats"
      :key="stat.title"
      :label="stat.title"
      :value="stat.value"
      :icon="stat.icon"
      :color="stat.color"
      :loading="isLoadingEvents"
    />
  </div>

  <div class="flex flex-col gap-6">
    <div class="card">
      <div class="flex flex-col md:flex-row justify-between items-start w-full card-header">
        <div>
          <p class="top-card-header">
            Contrôle de l'appel
          </p>
          <div class="flex flex-col items-start">
            <p class="uppercase text-xs font-bold mb-0! text-muted-color">
              {{ annee?.libelle }}
            </p>
            <h2 class="mt-0!">
              Suivi du pointage des présences
            </h2>
          </div>
        </div>

      </div>
      <div class="card-body">
        <ListSkeleton v-if="isLoadingEtablissement"/>
        <div v-else class="">
          <Message v-if="edusignScopeMessage" icon="pi pi-info-circle" severity="warn" class="mx-auto w-1/2 mb-12 mt-12">
            {{ edusignScopeMessage }}
          </Message>
          <Divider></Divider>
        </div>

        <Message severity="info" :closable="false" icon="pi pi-info-circle" class="mb-2">
          Maintenez Ctrl ou Cmd et cliquez sur plusieurs colonnes pour trier par plusieurs champs à la fois.
        </Message>
        <ErrorState v-if="hasError" compact />
        <EmptyState class="w-full flex justify-center" v-else-if="!isLoadingEvents && (!events || events.length === 0)" compact title="Aucun événement trouvé pour cette année." />
        <DataTable
            v-else
            :value="events"
            v-model:filters="filters"
            lazy
            striped-rows
            class="w-full"
            paginator
            removableSort
            sortMode="multiple"
            :first="offset"
            :rows="limit"
            :rowsPerPageOptions="rowOptions"
            :totalRecords="totalEvents"
            @page="onPageChange($event)"
            @update:rows="limit = $event"
        >
          <Column field="date" header="Date" sortable>
            <template #body="slotProps">
              {{ formatDateCourt(slotProps.data.date) }} <br /> {{ heuresMinutesDate(slotProps.data.debut) }} - {{ heuresMinutesDate(slotProps.data.fin) }}
            </template>
          </Column>
          <Column field="enseignement.display" header="Enseignement" sortable/>
          <Column field="groupe.libelle" header="Groupe" sortable/>
          <Column field="personnel.display" header="Enseignant" sortable/>
          <Column field="appel.etat" header="État" sortable>
            <template #body="slotProps">
              <Tag :severity="slotProps.data.appel ? 'success' : !slotProps.data.appel ? 'danger' : 'secondary'" :icon="slotProps.data.appel ? 'pi pi-check' : !slotProps.data.appel ? 'pi pi-times' : 'pi pi-question'">
                {{ slotProps.data.appel ? 'Appel fait' : !slotProps.data.appel ? 'Appel non fait' : 'Inconnu' }}
              </Tag>
            </template>
          </Column>
        </DataTable>
      </div>
    </div>

  </div>
</template>

<style scoped>

</style>
