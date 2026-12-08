<script setup>
import { computed, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import Select from 'primevue/select';
import { getContexteOrganisationService } from '@requests/organisationService.js';
import { enregistrerEtablissement, etablissementSelectionne } from '@helpers/contexteEtablissement';

const etablissements = ref([]);
const globaux = ref({});
const route = useRoute();
const options = computed(() => route.path.includes('/parcauto') && globaux.value.parcauto
  ? [{ id: 'instance', libelle: 'Parc automobile — vue globale' }, ...etablissements.value] : etablissements.value);
const selection = ref(null);
const erreur = ref('');
onMounted(async () => {
  try {
    const data = await getContexteOrganisationService();
    etablissements.value = data.etablissements;
    globaux.value = data.globaux || {};
    const saved = Number(etablissementSelectionne());
    selection.value = data.etablissements.some(e => e.id === saved) ? saved : data.courant;
    if (selection.value !== null && String(selection.value) !== etablissementSelectionne()) {
      enregistrerEtablissement(selection.value);
      window.location.reload();
    }
    if (route.path.includes('/parcauto') && globaux.value.parcauto && sessionStorage.getItem('uniservices.parcauto.global') === 'true') selection.value = 'instance';
  } catch { erreur.value = 'Impossible de charger les établissements.'; }
});
const changer = (id) => {
  if (id === 'instance') sessionStorage.setItem('uniservices.parcauto.global', 'true');
  else { sessionStorage.removeItem('uniservices.parcauto.global'); enregistrerEtablissement(id); }
  // Recréer tous les stores, menus, widgets et requêtes après une bascule.
  window.location.reload();
};
</script>

<template>
  <!-- Sélecteur de contexte : Select PrimeVue, hors ValidatedInput comme les filtres. -->
  <Select v-if="options.length > 1" v-model="selection" :options="options"
    option-label="libelle" option-value="id" aria-label="Établissement actif" @change="changer($event.value)" />
  <span v-if="erreur" role="alert">{{ erreur }}</span>
</template>
