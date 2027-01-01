<script setup>
import { computed, ref, watch } from 'vue';
import DataTable from 'primevue/datatable';
import Column from 'primevue/column';
import InputText from 'primevue/inputtext';
import IconField from 'primevue/iconfield';
import InputIcon from 'primevue/inputicon';
import { Card, EmptyState, ErrorState, HeaderComponent, Kpi, ListSkeleton } from '@components';
import { useUsersStore } from '@stores';
import { getSuivisEnseignantsService } from '../../service/stage_suivis';

const userStore = useUsersStore();

const isLoading = ref(true);
const hasError = ref(false);
const synthese = ref(null);
const recherche = ref('');
const lignesOuvertes = ref({});

const enseignants = computed(() => {
  const texte = recherche.value.trim().toLocaleLowerCase('fr');
  const liste = synthese.value?.enseignants ?? [];
  return texte ? liste.filter(e => `${e.prenom} ${e.nom}`.toLocaleLowerCase('fr').includes(texte)) : liste;
});
const totalSuivis = computed(() => (synthese.value?.enseignants ?? []).reduce((total, e) => total + e.total, 0));

// Le département est celui choisi dans le bandeau de l'application.
watch(() => userStore.departementDefaut?.id, async (id) => {
  if (!id) return;
  isLoading.value = true;
  hasError.value = false;
  lignesOuvertes.value = {};
  try {
    const reponse = await getSuivisEnseignantsService(id);
    // Une réponse tardive pour un département quitté entre-temps est ignorée.
    if (id === userStore.departementDefaut?.id) synthese.value = reponse;
  } catch {
    hasError.value = true;
  } finally {
    isLoading.value = false;
  }
}, { immediate: true });
</script>

<template>
  <div class="space-y-6">
    <HeaderComponent
      titre="Suivis par enseignant"
      description="Étudiants suivis par chaque tuteur universitaire, toutes périodes confondues, pour l'année sélectionnée"
      icon="pi pi-users"
      back-url="/stage/responsable"
    />

    <ListSkeleton v-if="isLoading" />
    <ErrorState v-else-if="hasError" message="Impossible de charger les suivis de ce département. Ils sont réservés aux gestionnaires de ses stages." />

    <template v-else>
      <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <Kpi label="Enseignants tuteurs" :value="synthese.enseignants.length" icon="pi pi-users" color="blue" />
        <Kpi label="Étudiants suivis" :value="totalSuivis" icon="pi pi-user" color="teal" />
        <Kpi label="Sans tuteur" :value="synthese.sansTuteur" icon="pi pi-user-plus" color="amber" description="Demandes déposées ou validées" />
      </div>

      <Card title="Répartition des suivis" icon="pi pi-list" color="indigo">
        <DataTable
          v-model:expanded-rows="lignesOuvertes"
          :value="enseignants"
          data-key="id"
          paginator
          :rows="30"
          :always-show-paginator="false"
        >
          <template #header>
            <IconField class="max-w-sm">
              <InputIcon class="pi pi-search" />
              <InputText v-model="recherche" placeholder="Rechercher un enseignant" aria-label="Rechercher un enseignant" class="w-full" />
            </IconField>
          </template>
          <template #empty>
            <EmptyState compact title="Aucun suivi" description="Aucun tuteur affecté pour ce département cette année." icon="pi pi-users" />
          </template>
          <Column expander style="width: 4rem" />
          <Column field="nom" header="Enseignant" sortable>
            <template #body="{ data }">{{ data.nom }} {{ data.prenom }}</template>
          </Column>
          <Column field="total" header="Étudiants suivis" sortable style="width: 14rem" />
          <template #expansion="{ data }">
            <ul class="m-0 pl-16 flex flex-col gap-1">
              <li v-for="periode in data.periodes" :key="periode.id">
                {{ periode.libelle }} : <strong>{{ periode.nombre }}</strong>
              </li>
            </ul>
          </template>
        </DataTable>
      </Card>
    </template>
  </div>
</template>
