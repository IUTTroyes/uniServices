<script setup>
import { computed, onMounted } from 'vue';
import Select from 'primevue/select';
import { useUsersStore } from '@stores';
const userStore = useUsersStore();
const selection = computed(() => userStore.departementDefaut?.id ?? null);
const choisir = (id) => {
  sessionStorage.setItem('uniservices.departement', String(id));
  window.location.reload();
};
onMounted(() => {
  if (!userStore.departementDefaut?.id && userStore.departements.length > 0) choisir(userStore.departements[0].id);
});
</script>

<template>
  <div v-if="userStore.departements.length" class="layout-context-department">
    <span class="layout-context-label">Département</span>
    <!-- Sélecteur de contexte : Select PrimeVue, hors ValidatedInput comme les filtres. -->
    <Select v-if="userStore.departements.length > 1" :model-value="selection" :options="userStore.departements"
      option-label="libelle" option-value="id" aria-label="Département actif" @change="choisir($event.value)" />
    <span v-else>{{ userStore.departements[0].libelle }}</span>
  </div>
</template>
