<script setup>
import { computed, onMounted } from 'vue';
import Select from 'primevue/select';
import { useSecurity } from '@stores';
const security = useSecurity();
const selection = computed(() => security.currentDepartment?.id ?? null);
const choisir = (id) => {
  sessionStorage.setItem('uniservices.departement', String(id));
  window.location.reload();
};
onMounted(() => {
  if (!security.currentDepartment && security.departments.length > 0) choisir(security.departments[0].id);
});
</script>

<template>
  <div v-if="security.departments.length" class="layout-context-department">
    <span class="layout-context-label">Département actif</span>
    <!-- Sélecteur de contexte : Select PrimeVue, hors ValidatedInput comme les filtres. -->
    <Select v-if="security.departments.length > 1" :model-value="selection" :options="security.departments"
      option-label="libelle" option-value="id" aria-label="Département actif" @change="choisir($event.value)" />
    <span v-else>{{ security.departments[0].libelle }}</span>
  </div>
</template>
