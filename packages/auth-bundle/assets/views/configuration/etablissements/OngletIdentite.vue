<script setup>
import { ref, watch } from 'vue';
import Button from 'primevue/button';
import { ValidatedInput } from '@components';
import Divider from 'primevue/divider';
import EtablissementView from '../EtablissementView.vue';
import SuppressionEtablissement from './SuppressionEtablissement.vue';
import { hasPermission } from '@utils/permissions';

/** Statut et type (API organisation), puis identité, coordonnées et logo (API établissement). */
const props = defineProps({
  etablissement: { type: Object, required: true },
  enregistrement: { type: Boolean, default: false },
});
const emit = defineEmits(['enregistrer']);
const statut = ref({});
// Statut, type et suppression : super administrateur (le serveur ignore ces champs pour un administrateur d'établissement).
const isSuperAdmin = hasPermission('isSuperAdmin');
watch(() => props.etablissement, (e) => { statut.value = { actif: e.actif, pedagogique: e.pedagogique }; }, { immediate: true });
</script>

<template>
  <div class="flex flex-col gap-4">
    <div class="card">
      <div class="card-header">
        <div>
          <p class="top-card-header">
            Informations générales de l’établissement
          </p>
          <div class="flex flex-col items-start">
            <p class="uppercase text-xs font-bold mb-0! text-muted-color">{{ etablissement.libelle }}</p>
            <h2 class="mt-0!">Identité et coordonnées</h2>
          </div>
        </div>
      </div>
    <div class="card-body">
      <form v-if="isSuperAdmin" class="flex flex-col gap-3" @submit.prevent="emit('enregistrer', statut)">
        <ValidatedInput v-model="statut.actif" type="toggle" name="etablissement-actif" label="Établissement actif" compact />
        <ValidatedInput v-model="statut.pedagogique" type="toggle" name="etablissement-pedagogique" label="Établissement d’enseignement (sinon administratif)" compact />
        <small>La désactivation coupe l’accès à l’établissement sans rien supprimer et reste réversible ; elle est requise avant une suppression. Un établissement administratif n’a pas accès par défaut aux applications pédagogiques.</small>
        <div><Button type="submit" label="Enregistrer le statut" icon="pi pi-save" :loading="enregistrement" /></div>
      </form>
      <Divider v-if="isSuperAdmin" />
      <EtablissementView :etablissement-id="etablissement.id" integree />
      <template v-if="isSuperAdmin">
        <Divider />
        <SuppressionEtablissement :etablissement="etablissement" />
      </template>
    </div>
    </div>
  </div>
</template>
