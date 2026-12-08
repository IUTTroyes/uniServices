<script setup>
import { computed, onMounted, ref } from 'vue';
import { HeaderComponent, ListSkeleton, EmptyState, ErrorState, ValidatedInput } from '@components';
import { getMesStructuresService } from '@requests';
import MembresStructure from './MembresStructure.vue';

/** Direction d'un département ou d'un service : gestion des membres de sa structure. */
const structures = ref([]), choix = ref(null), chargement = ref(true), hasError = ref(false);
const libelle = (s) => `${s.type === 'services' ? 'Service' : 'Département'} ${s.libelle} (${s.etablissement.libelle})`;
const options = computed(() => structures.value.map(s => ({ ...s, cle: `${s.type}-${s.id}`, nom: libelle(s) })));
const optionsSelect = computed(() => options.value.map(s => ({ label: s.nom, value: s.cle })));
const selection = computed(() => options.value.find(s => s.cle === choix.value) ?? null);
onMounted(async () => {
  try {
    structures.value = await getMesStructuresService();
    choix.value = options.value[0]?.cle ?? null;
  } catch (error) { console.error('Erreur lors du chargement de vos structures :', error); hasError.value = true; }
  finally { chargement.value = false; }
});
</script>

<template>
  <HeaderComponent titre="Ma structure" description="Membres, rôles et applications de la structure que vous dirigez" icon="pi pi-sitemap" color="blue" />
  <ListSkeleton v-if="chargement" />
  <div v-else class="card">
    <div v-if="selection && !hasError" class="card-header">
      <h2 class="m-0!">{{ selection.nom }}</h2>
    </div>
    <div class="card-body flex flex-col gap-4">
      <ErrorState v-if="hasError" message="Impossible de charger vos structures." />
      <EmptyState v-else-if="!options.length" title="Aucune structure" description="Vous n’êtes désigné à la direction d’aucun département ou service actif." />
      <template v-else>
        <ValidatedInput v-if="options.length > 1" v-model="choix" type="select" name="ma-structure" label="Structure" :options="optionsSelect"
          input-class="w-full md:w-1/2" />
        <MembresStructure v-if="selection" :key="selection.cle" :type="selection.type" :structure-id="selection.id" />
      </template>
    </div>
  </div>
</template>
