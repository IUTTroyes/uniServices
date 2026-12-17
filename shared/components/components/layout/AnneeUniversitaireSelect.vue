<script setup>
import { computed, onMounted, watch } from 'vue';
import Select from 'primevue/select';
import { useAnneeUnivStore, useUsersStore } from '@stores';
import { getSelectedAnneeUniversitaireId } from '@helpers/contexteAnnuel.js';

const anneeUnivStore = useAnneeUnivStore();
const userStore = useUsersStore();

// Années les plus récentes en premier.
const annees = computed(() => (Array.isArray(anneeUnivStore.anneesUniv) ? anneeUnivStore.anneesUniv : [])
  .map(annee => ({ id: annee.id, libelle: annee.libelle ?? '', actif: annee.actif }))
  .sort((a, b) => b.libelle.localeCompare(a.libelle)));

const selection = computed(() => {
  const id = getSelectedAnneeUniversitaireId() ?? anneeUnivStore.selectedAnneeUniv?.id;
  return annees.value.find(annee => String(annee.id) === String(id))?.id ?? null;
});

const anneeSelectionnee = computed(() => annees.value.find(annee => annee.id === selection.value) ?? null);

const charger = async () => {
  // initializeAppData charge normalement les années : repli si la liste est encore vide.
  if (annees.value.length === 0) await anneeUnivStore.getAllAnneesUniv();
  if (selection.value === null && !anneeUnivStore.selectedAnneeUniv && annees.value.length > 0) {
    anneeUnivStore.setSelectedAnneeUniv(annees.value[0]);
  }
};

const choisir = (id) => {
  const annee = annees.value.find(item => item.id === id);
  if (!annee) return;
  anneeUnivStore.setSelectedAnneeUniv(annee);
  // Recréer stores, menus et requêtes dans le contexte de la nouvelle année.
  window.location.reload();
};

onMounted(charger);
watch(() => userStore.user, charger);
</script>

<template>
  <div v-if="annees.length" class="layout-context-annee">
    <span class="layout-context-label">Année universitaire</span>
    <!-- Sélecteur de contexte : Select PrimeVue, hors ValidatedInput comme les filtres. -->
    <Select
      v-if="annees.length > 1"
      :model-value="selection"
      :options="annees"
      option-label="libelle"
      option-value="id"
      :filter="annees.length > 6"
      placeholder="Sélectionner une année"
      aria-label="Année universitaire active"
      @change="choisir($event.value)"
    >
      <template #value="{ placeholder }">
        <span v-if="anneeSelectionnee" class="inline-flex items-center gap-2 text-sm font-semibold">
          <i class="pi pi-calendar text-primary" aria-hidden="true"></i>
          <span>{{ anneeSelectionnee.libelle }}</span>
        </span>
        <span v-else class="text-sm text-surface-500 dark:text-surface-400">{{ placeholder }}</span>
      </template>
      <template #option="{ option }">
        <span class="inline-flex items-center gap-2 text-sm">
          <span class="font-semibold">{{ option.libelle }}</span>
          <span v-if="option.actif" class="text-xs text-muted-color">en cours</span>
        </span>
      </template>
    </Select>
    <span v-else class="inline-flex items-center gap-2 font-semibold text-sm">
      <i class="pi pi-calendar text-primary" aria-hidden="true"></i>
      <span>{{ annees[0].libelle }}</span>
    </span>
  </div>
</template>
