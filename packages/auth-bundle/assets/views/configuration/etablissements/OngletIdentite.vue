<script setup>
import { ref, watch } from 'vue';
import Button from 'primevue/button';
import ToggleSwitch from 'primevue/toggleswitch';
import Divider from 'primevue/divider';
import EtablissementView from '../EtablissementView.vue';
import SuppressionEtablissement from './SuppressionEtablissement.vue';

/** Statut et type (API organisation), puis identité, coordonnées et logo (API établissement). */
const props = defineProps({
  etablissement: { type: Object, required: true },
  enregistrement: { type: Boolean, default: false },
});
const emit = defineEmits(['enregistrer']);
const statut = ref({});
watch(() => props.etablissement, (e) => { statut.value = { actif: e.actif, pedagogique: e.pedagogique }; }, { immediate: true });
</script>

<template>
  <div class="flex flex-col gap-4">
    <form class="flex flex-col gap-3" @submit.prevent="emit('enregistrer', statut)">
      <h3 class="text-lg font-bold m-0">Statut</h3>
      <label class="flex items-center gap-3"><ToggleSwitch v-model="statut.actif" /> Établissement actif</label>
      <label class="flex items-center gap-3"><ToggleSwitch v-model="statut.pedagogique" /> Établissement d’enseignement (sinon administratif)</label>
      <small>La désactivation coupe l’accès à l’établissement sans rien supprimer et reste réversible ; elle est requise avant une suppression. Un établissement administratif n’a pas accès par défaut aux applications pédagogiques.</small>
      <div><Button type="submit" label="Enregistrer le statut" icon="pi pi-save" :loading="enregistrement" /></div>
    </form>
    <Divider />
    <h3 class="text-lg font-bold m-0">Identité et coordonnées</h3>
    <EtablissementView :etablissement-id="etablissement.id" integree />
    <Divider />
    <SuppressionEtablissement :etablissement="etablissement" />
  </div>
</template>
