<script setup>
import { onMounted, ref } from 'vue';
import DataTable from 'primevue/datatable';
import Column from 'primevue/column';
import Message from 'primevue/message';
import api from '@helpers/axios';
import OrganisationAcces from '../OrganisationAcces.vue';

/** Personnels rattachés et habilitations au niveau de l'établissement (ou de l'instance pour la configuration commune). */
const props = defineProps({
  organisation: { type: Object, required: true },
  etablissement: { type: Object, default: null },
});
const rattaches = ref([]), chargement = ref(false), erreur = ref('');
const charger = async () => {
  if (!props.etablissement) return;
  chargement.value = true; erreur.value = '';
  try { rattaches.value = (await api.get(`/api/organisation/etablissements/${props.etablissement.id}/personnels`)).data; }
  catch (e) { erreur.value = e.response?.data?.detail || 'Chargement des personnels impossible.'; }
  finally { chargement.value = false; }
};
onMounted(charger);
</script>

<template>
  <div class="flex flex-col gap-4">
    <template v-if="etablissement">
      <Message v-if="erreur" severity="error" :closable="false">{{ erreur }}</Message>
      <DataTable :value="rattaches" :loading="chargement" data-key="id" size="small" striped-rows paginator :rows="20">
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
</template>
