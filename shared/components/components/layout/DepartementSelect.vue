<script setup>
import { computed, onMounted } from 'vue';
import Select from 'primevue/select';
import { useSecurity, useUsersStore } from '@stores';
import { etablissementSelectionne } from '@helpers/contexteEtablissement';
const security = useSecurity();
const userStore = useUsersStore();
const departements = computed(() => userStore.departements.filter(departement => departement.actif === true));
const selection = computed(() => departements.value.find(departement =>
  String(departement.id) === String(security.currentDepartment?.id)
)?.id ?? null);
const choisir = (id) => {
  sessionStorage.setItem('uniservices.departement', String(id));
  window.location.reload();
};
onMounted(() => {
  if (selection.value !== null || departements.value.length === 0) return;
  // X-Departement n'est transmis qu'avec un établissement enregistré : attendre qu'EtablissementSelect l'ait fait,
  // sinon le département choisi est ignoré par le serveur et la page se recharge sans fin.
  if (!etablissementSelectionne()) return;
  const id = String(departements.value[0].id);
  // Département déjà transmis mais non retenu par le serveur : ne pas recharger une nouvelle fois.
  if (sessionStorage.getItem('uniservices.departement') === id) return;
  choisir(id);
});
</script>

<template>
  <div v-if="departements.length" class="layout-context-department">
    <span class="layout-context-label">Département</span>
    <!-- Sélecteur de contexte : Select PrimeVue, hors ValidatedInput comme les filtres. -->
    <Select v-if="departements.length > 1" :model-value="selection" :options="departements"
      option-label="libelle" option-value="id" aria-label="Département actif" @change="choisir($event.value)" />
    <span v-else>{{ departements[0].libelle }}</span>
  </div>
</template>
