<script setup>
import { computed, onMounted, ref } from 'vue';
import { HeaderComponent, ListSkeleton, EmptyState } from '@components';
import Select from 'primevue/select';
import Message from 'primevue/message';
import api from '@helpers/axios';
import MembresStructure from './MembresStructure.vue';

/** Direction d'un département ou d'un service : gestion des membres de sa structure. */
const structures = ref([]), choix = ref(null), chargement = ref(true), erreur = ref('');
const libelle = (s) => `${s.type === 'services' ? 'Service' : 'Département'} ${s.libelle} (${s.etablissement.libelle})`;
const options = computed(() => structures.value.map(s => ({ ...s, cle: `${s.type}-${s.id}`, nom: libelle(s) })));
const selection = computed(() => options.value.find(s => s.cle === choix.value) ?? null);
onMounted(async () => {
  try {
    structures.value = (await api.get('/api/organisation/mes-structures')).data;
    choix.value = options.value[0]?.cle ?? null;
  } catch (e) { erreur.value = e.response?.data?.detail || 'Chargement impossible.'; }
  finally { chargement.value = false; }
});
</script>

<template>
  <HeaderComponent titre="Ma structure" description="Membres, rôles et applications de la structure que vous dirigez" icon="pi pi-sitemap" color="blue" />
  <ListSkeleton v-if="chargement" />
  <div v-else class="card flex flex-col gap-4">
    <Message v-if="erreur" severity="error" :closable="false">{{ erreur }}</Message>
    <EmptyState v-else-if="!options.length" title="Aucune structure" description="Vous n’êtes désigné à la direction d’aucun département ou service actif." />
    <template v-else>
      <Select v-if="options.length > 1" v-model="choix" :options="options" option-label="nom" option-value="cle" aria-label="Structure" class="w-full md:w-1/2" />
      <h3 v-else class="text-lg font-bold m-0">{{ selection.nom }}</h3>
      <MembresStructure v-if="selection" :key="selection.cle" :type="selection.type" :structure-id="selection.id" />
    </template>
  </div>
</template>
