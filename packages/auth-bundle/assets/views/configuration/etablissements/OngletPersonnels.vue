<script setup>
import { onMounted, ref } from 'vue';
import DataTable from 'primevue/datatable';
import Column from 'primevue/column';
import { ErrorState, ListSkeleton } from '@components';
import { getEtablissementPersonnelsService } from '@requests';
import OrganisationAcces from '../OrganisationAcces.vue';

/** Personnels rattachés et habilitations au niveau de l'établissement (ou de l'instance pour la configuration commune). */
const props = defineProps({
  organisation: { type: Object, required: true },
  etablissement: { type: Object, default: null },
});
const rattaches = ref([]), chargement = ref(false), hasError = ref(false);
const charger = async () => {
  if (!props.etablissement) return;
  chargement.value = true; hasError.value = false;
  try { rattaches.value = await getEtablissementPersonnelsService(props.etablissement.id); }
  catch (error) { console.error('Erreur lors du chargement des personnels :', error); hasError.value = true; }
  finally { chargement.value = false; }
};
onMounted(charger);
</script>

<template>
  <div class="card">
    <div class="card-header">
      <div>
        <p class="top-card-header">Gestion des accès</p>
        <div class="flex flex-col items-start">
          <p class="uppercase text-xs font-bold mb-0! text-muted-color">{{ etablissement?.libelle ?? 'Configuration commune' }}</p>
          <h2 class="mt-0!">Personnels et habilitations</h2>
        </div>
      </div>
    </div>
    <div class="card-body flex flex-col gap-4">
      <template v-if="etablissement">
        <ListSkeleton v-if="chargement" />
        <ErrorState v-else-if="hasError" compact :show-navigation="false" message="Impossible de charger les personnels rattachés." />
        <DataTable v-else :value="rattaches" data-key="id" size="small" striped-rows paginator :rows="20">
          <template #empty>Aucun personnel rattaché.</template>
          <Column field="libelle" header="Personnel" sortable />
          <Column header="Habilitations d’établissement">
            <template #body="{ data }">{{ data.permissions.join(', ') || '—' }}</template>
          </Column>
          <Column header="Applications">
            <template #body="{ data }">{{ data.packages.join(', ') || '—' }}</template>
          </Column>
        </DataTable>
        <p class="m-0">Les affectations aux départements et services se gèrent dans l’onglet Structures.</p>
      </template>
      <p v-else class="m-0">Habilitations d’instance : réservées aux gestionnaires transversaux (finances, parc automobile…).</p>
      <OrganisationAcces :organisation="organisation" :etablissement-fixe="etablissement ? etablissement.id : 'instance'" @saved="charger" />
    </div>
  </div>
</template>
