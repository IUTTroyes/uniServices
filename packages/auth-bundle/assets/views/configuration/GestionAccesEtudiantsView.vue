<script setup>
import { ref, computed, watch } from 'vue';
import {
  HeaderComponent,
  PhotoUser,
  ApplicationBadge,
  EtudiantApplicationsDialog,
  EmptyState,
  ErrorState,
  DepartementSelect
} from '@components';
import {
  getEtudiantsScolariteService,
  getAnneesService
} from '@requests';
import { useAnneeUnivStore, useUsersStore } from '@stores';
import { useToast } from 'primevue/usetoast';

const toast = useToast();
const userStore = useUsersStore();
const anneeUnivStore = useAnneeUnivStore();

const selectedAnneeUniversitaireId = computed(() => anneeUnivStore.selectedAnneeUniv?.id ?? null);

// Département sélectionné (chargé via DepartementSelect)
const selectedDepartementId = ref(null);

// Années / Cohortes
const anneesList = ref([]);
const selectedAnneeId = ref(null);
const isLoadingAnnees = ref(false);

// Étudiants
const etudiants = ref([]);
const totalEtudiants = ref(0);
const selectedScolarites = ref([]);
const isLoadingEtudiants = ref(false);
const hasError = ref(false);

// Pagination & Filtres
const page = ref(0);
const rowsPerPage = ref(30);
const rowsPerPageOptions = [30, 60, 100];
const searchQuery = ref('');

// Dialog d'affectation des applications
const showApplicationsDialog = ref(false);
const dialogEtudiants = ref([]);
const dialogInitialMode = ref('selection');

let searchDebounceTimer = null;

const selectedAnneeObj = computed(() => {
  return anneesList.value.find((a) => a.id === selectedAnneeId.value) || null;
});

const formatAnnee = (data) => {
  if (Array.isArray(data?.annee) && data.annee.length > 0) {
    return data.annee.map((a) => a.libelle).filter(Boolean).join(', ');
  }
  return data?.annee?.libelle || data?.semestre?.libelle || '-';
};

// Sélectionner par défaut le département de l'utilisateur connecté, sinon le premier après chargement par DepartementSelect
const onDepartementsLoaded = (list) => {
  if (!selectedDepartementId.value && Array.isArray(list) && list.length > 0) {
    const userDeptId = userStore.departementDefaut?.id;
    const match = list.find((d) => d.id === userDeptId);
    selectedDepartementId.value = match ? match.id : list[0].id;
  }
};

// Charger les années du département sélectionné
const loadAnnees = async () => {
  if (!selectedDepartementId.value) {
    anneesList.value = [];
    selectedAnneeId.value = null;
    return;
  }

  isLoadingAnnees.value = true;
  try {
    const res = await getAnneesService({
      departement: selectedDepartementId.value,
      actif: true,
    });
    anneesList.value = Array.isArray(res) ? res : [];
    selectedAnneeId.value = null; // Par défaut : toutes les promotions
  } catch (error) {
    console.error('Erreur lors du chargement des années :', error);
    anneesList.value = [];
  } finally {
    isLoadingAnnees.value = false;
  }
};

// Charger la liste paginée des étudiants
const loadEtudiants = async () => {
  if (!selectedDepartementId.value) {
    etudiants.value = [];
    totalEtudiants.value = 0;
    return;
  }

  isLoadingEtudiants.value = true;
  hasError.value = false;
  try {
    const params = {
      departement: selectedDepartementId.value,
      itemsPerPage: rowsPerPage.value,
      page: page.value + 1,
    };

    if (selectedAnneeUniversitaireId.value) {
      params.anneeUniversitaire = selectedAnneeUniversitaireId.value;
    }

    if (selectedAnneeId.value) {
      params.annee = selectedAnneeId.value;
    }

    const q = searchQuery.value.trim();
    if (q) {
      params.search = q;
    }

    const data = await getEtudiantsScolariteService(params, '/liste');
    const items = Array.isArray(data) ? data : [];
    etudiants.value = items;
    totalEtudiants.value = data?.totalRecords ?? data?.totalItems ?? (items.length >= rowsPerPage.value ? (page.value + 2) * rowsPerPage.value : (page.value * rowsPerPage.value + items.length));
  } catch (error) {
    console.error('Erreur lors du chargement des étudiants :', error);
    hasError.value = true;
    etudiants.value = [];
    totalEtudiants.value = 0;
  } finally {
    isLoadingEtudiants.value = false;
  }
};

// Changement d'année universitaire -> recharger les étudiants
watch(selectedAnneeUniversitaireId, async () => {
  page.value = 0;
  selectedScolarites.value = [];
  await loadEtudiants();
});

// Changement de département -> recharger les années puis les étudiants
watch(selectedDepartementId, async () => {
  page.value = 0;
  selectedScolarites.value = [];
  await loadAnnees();
  await loadEtudiants();
});

// Changement d'année -> recharger les étudiants
watch(selectedAnneeId, async () => {
  page.value = 0;
  selectedScolarites.value = [];
  await loadEtudiants();
});

// Recherche texte avec debounce
watch(searchQuery, () => {
  clearTimeout(searchDebounceTimer);
  searchDebounceTimer = setTimeout(() => {
    page.value = 0;
    loadEtudiants();
  }, 400);
});

// Pagination
const onPageChange = (event) => {
  page.value = event.page;
  rowsPerPage.value = event.rows;
  loadEtudiants();
};

// Actions de gestion des applications
const openStudentApplications = (scolarite) => {
  dialogEtudiants.value = [scolarite];
  dialogInitialMode.value = 'selection';
  showApplicationsDialog.value = true;
};

const openBulkApplications = () => {
  if (selectedScolarites.value.length === 0) return;
  dialogEtudiants.value = selectedScolarites.value;
  dialogInitialMode.value = 'selection';
  showApplicationsDialog.value = true;
};

const openPromoApplications = () => {
  dialogEtudiants.value = [];
  dialogInitialMode.value = 'promo';
  showApplicationsDialog.value = true;
};

const onApplicationsSaved = async () => {
  toast.add({
    severity: 'success',
    summary: 'Succès',
    detail: 'Les accès aux applications ont été mis à jour.',
    life: 4000,
  });
  selectedScolarites.value = [];
  await loadEtudiants();
};

const copier = (valeur, summary) => {
  if (!valeur) return;
  navigator.clipboard.writeText(valeur);
  toast.add({
    severity: 'info',
    summary,
    detail: valeur,
    life: 2500,
  });
};
</script>

<template>
  <div class="space-y-6">
    <!-- Header -->
    <HeaderComponent
      titre="Gestion des applications étudiants"
      description="Gérez et affectez les droits d'accès aux applications pour l'ensemble des étudiants, par sélection groupée ou par cohorte."
      icon="pi pi-graduation-cap"
      color="purple"
      :show-back="true"
      back-url="/configuration"
    >
      <template #actions>
        <div class="flex items-center gap-2">
          <Button
            label="Affecter par promotion"
            icon="pi pi-graduation-cap"
            severity="secondary"
            size="small"
            @click="openPromoApplications"
          />
          <Button
            v-if="selectedScolarites.length > 0"
            :label="`Gérer la sélection (${selectedScolarites.length})`"
            icon="pi pi-th-large"
            severity="primary"
            size="small"
            @click="openBulkApplications"
          />
        </div>
      </template>
    </HeaderComponent>

    <!-- Filtres & Sélecteurs -->
    <div class="card p-4 bg-surface-0 dark:bg-surface-900 border border-surface-200 dark:border-surface-800 rounded-2xl shadow-xs">
      <div class="flex flex-col lg:flex-row items-stretch lg:items-center justify-between gap-4">
        <div class="flex flex-wrap items-center gap-3">
          <!-- Sélecteur Département -->
          <div class="flex items-center gap-2">
            <label for="acces-etudiants-departement" class="text-xs font-bold uppercase tracking-wider text-muted-color">Département :</label>
            <DepartementSelect
              v-model="selectedDepartementId"
              input-id="acces-etudiants-departement"
              placeholder="Sélectionnez un département"
              filter
              class="w-64"
              @loaded="onDepartementsLoaded"
            />
          </div>

          <!-- Sélecteur Année / Promo -->
          <div class="flex items-center gap-2">
            <span class="text-xs font-bold uppercase tracking-wider text-muted-color">Promotion :</span>
            <!-- Sélecteur de contexte : Select PrimeVue, hors ValidatedInput comme les filtres. -->
            <Select
              v-model="selectedAnneeId"
              :options="anneesList"
              optionLabel="libelle"
              optionValue="id"
              showClear
              placeholder="Toutes les promotions"
              class="w-56"
              :loading="isLoadingAnnees"
            />
          </div>
        </div>

        <!-- Recherche rapide -->
        <div class="w-full lg:w-80">
          <IconField>
            <InputIcon class="pi pi-search" />
            <InputText
              v-model="searchQuery"
              aria-label="Rechercher par nom, prénom, email" placeholder="Rechercher par nom, prénom, email..."
              class="w-full"
            />
            <InputIcon
              v-if="searchQuery"
              class="pi pi-times cursor-pointer hover:text-primary transition-colors"
              @click="searchQuery = ''"
            />
          </IconField>
        </div>
      </div>
    </div>

    <!-- Tableau des étudiants -->
    <div class="card overflow-hidden">
      <ErrorState v-if="hasError" compact />
      <DataTable
        v-else
        v-model:selection="selectedScolarites"
        :value="etudiants"
        :loading="isLoadingEtudiants"
        dataKey="id"
        lazy
        paginator
        :rows="rowsPerPage"
        :first="page * rowsPerPage"
        :totalRecords="totalEtudiants"
        :rowsPerPageOptions="rowsPerPageOptions"
        @page="onPageChange"
        stripedRows
        responsiveLayout="scroll"
        class="w-full"
      >
        <template #empty>
          <div class="py-12">
            <EmptyState
              title="Aucun étudiant trouvé"
              description="Aucun étudiant ne correspond aux critères de recherche pour ce département."
              icon="pi pi-users"
            />
          </div>
        </template>

        <!-- Sélection checkbox -->
        <Column selectionMode="multiple" headerStyle="width: 3rem" />

        <!-- Photo -->
        <Column header="" style="width: 4rem">
          <template #body="{ data }">
            <PhotoUser
              :user-photo="data.etudiant?.photoName"
              class="rounded-full w-10 h-10 border border-surface-200 dark:border-surface-700 object-cover mx-auto"
            />
          </template>
        </Column>

        <!-- Identité -->
        <Column header="Étudiant" style="min-width: 14rem">
          <template #body="{ data }">
            <div class="flex flex-col">
              <span class="font-bold text-surface-900 dark:text-surface-100">
                {{ data.etudiant?.prenom }} {{ data.etudiant?.nom }}
              </span>
              <span class="text-xs text-muted-color font-mono">
                N° {{ data.etudiant?.numEtudiant || data.etudiant?.num_etudiant || data.etudiant?.username || '-' }}
              </span>
            </div>
          </template>
        </Column>

        <!-- Email et login -->
        <Column header="Email universitaire / Login" style="min-width: 15rem">
          <template #body="{ data }">
            <div class="flex flex-col items-start gap-1">
              <button
                v-if="data.etudiant?.mailUniv"
                type="button"
                class="inline-flex items-center gap-1.5 text-left text-xs text-surface-700 dark:text-surface-300 hover:text-primary cursor-pointer transition-colors"
                title="Copier l'email"
                :aria-label="`Copier l'email ${data.etudiant.mailUniv}`"
                @click="copier(data.etudiant.mailUniv, 'Email copié')"
              >
                <span>{{ data.etudiant.mailUniv }}</span>
                <i class="pi pi-copy text-[11px] text-muted-color" aria-hidden="true" />
              </button>
              <span v-else class="text-xs text-muted-color">-</span>
              <button
                v-if="data.etudiant?.username"
                type="button"
                class="inline-flex items-center gap-1.5 text-left text-xs text-surface-700 dark:text-surface-300 hover:text-primary cursor-pointer transition-colors"
                :class="'font-mono'"
                title="Copier le login"
                :aria-label="`Copier le login ${data.etudiant.username}`"
                @click="copier(data.etudiant.username, 'Login copié')"
              >
                <span>{{ data.etudiant.username }}</span>
                <i class="pi pi-copy text-[11px] text-muted-color" aria-hidden="true" />
              </button>
            </div>
          </template>
        </Column>

        <!-- Promotion / Année -->
        <Column header="Formation / Année" style="min-width: 12rem">
          <template #body="{ data }">
            <div class="flex flex-col">
              <span class="text-xs font-semibold text-surface-900 dark:text-surface-100">
                {{ formatAnnee(data) }}
              </span>
              <span v-if="data.diplome" class="text-[11px] text-muted-color truncate max-w-[200px]">
                {{ data.diplome.libelle }}
              </span>
            </div>
          </template>
        </Column>

        <!-- Applications autorisées avec les couleurs officielles -->
        <Column header="Applications autorisées" style="min-width: 18rem">
          <template #body="{ data }">
            <div class="flex flex-wrap gap-1.5 items-center">
              <ApplicationBadge
                v-for="app in (data.etudiant?.applications?.length ? data.etudiant.applications : ['intranet'])"
                :key="app"
                :app="app"
                size="sm"
                show-dot
              />
            </div>
          </template>
        </Column>

        <!-- Action individuelle -->
        <Column header="Actions" style="width: 6rem; text-align: right">
          <template #body="{ data }">
            <Button
              icon="pi pi-th-large"
              text
              rounded
              size="small"
              severity="help"
              title="Modifier les applications"
              @click="openStudentApplications(data)"
            />
          </template>
        </Column>
      </DataTable>
    </div>

    <!-- Dialogue d'affectation partagé -->
    <EtudiantApplicationsDialog
      :isVisible="showApplicationsDialog"
      :etudiants="dialogEtudiants"
      :annee="selectedAnneeObj"
      :anneesList="anneesList"
      :departementId="selectedDepartementId"
      :anneeUniversitaireId="selectedAnneeUniversitaireId"
      :initialMode="dialogInitialMode"
      @update:isVisible="showApplicationsDialog = $event"
      @saved="onApplicationsSaved"
    />
  </div>
</template>

<style scoped>
</style>
