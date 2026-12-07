<script setup>
import { computed, ref, watch } from 'vue';
import Button from 'primevue/button';
import ToggleSwitch from 'primevue/toggleswitch';
import Tag from 'primevue/tag';
import { ValidatedInput } from '@components';
import { moduleRows } from '../organisationSettings';

/** Accès aux applications. `etablissement` null : configuration commune. */
const props = defineProps({
  organisation: { type: Object, required: true },
  etablissement: { type: Object, default: null },
  enregistrement: { type: Boolean, default: false },
});
const emit = defineEmits(['enregistrer']);

const choix = [{ label: 'Valeur commune', value: null }, { label: 'Activée', value: true }, { label: 'Désactivée', value: false }];
const bundles = ref({});
watch(() => props.etablissement ?? props.organisation.instance, (source) => { bundles.value = { ...(source?.bundles ?? {}) }; }, { immediate: true });
const lignes = computed(() => moduleRows(
  props.organisation.modules,
  props.etablissement ? props.organisation.instance?.bundles : bundles.value,
  props.etablissement ? bundles.value : {},
  props.etablissement?.modulesEffectifs ?? {},
));
const definir = (cle, valeur) => {
  const suivant = { ...bundles.value };
  if (valeur === null) delete suivant[cle]; else suivant[cle] = valeur;
  bundles.value = suivant;
};
</script>

<template>
  <div class="flex flex-col gap-4">
    <p v-if="etablissement" class="m-0">Une application désactivée dans la configuration commune reste indisponible. Sans choix, un établissement administratif n’a pas accès aux applications pédagogiques (intranet, unifolio, stages, questionnaires).</p>
    <p v-else class="m-0">Applications disponibles dans l’installation. Chaque établissement peut ensuite les désactiver.</p>
    <table class="w-full">
      <thead>
        <tr class="text-left">
          <th class="py-2">Application</th>
          <th v-if="etablissement">Configuration commune</th>
          <th>{{ etablissement ? 'Choix de l’établissement' : 'Disponible' }}</th>
          <th v-if="etablissement">Résultat enregistré</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="ligne in lignes" :key="ligne.cle" class="border-t border-surface-200">
          <td class="py-2"><label :for="`module-${ligne.cle}`">{{ ligne.libelle }}</label></td>
          <td v-if="etablissement"><Tag :value="ligne.commun ? 'Disponible' : 'Désactivée'" :severity="ligne.commun ? 'secondary' : 'warn'" /></td>
          <td>
            <ValidatedInput v-if="etablissement" type="select" :name="`module-${ligne.cle}`" :model-value="ligne.choix" :options="choix"
              input-class="w-full md:w-56" :disabled="!ligne.commun" @update:model-value="definir(ligne.cle, $event)" />
            <ToggleSwitch v-else :input-id="`module-${ligne.cle}`" :model-value="ligne.commun" @update:model-value="definir(ligne.cle, $event ? null : false)" />
          </td>
          <td v-if="etablissement">
            <Tag v-if="ligne.effectif !== null" :value="ligne.effectif ? 'Active' : 'Inactive'" :severity="ligne.effectif ? 'success' : 'secondary'" />
          </td>
        </tr>
      </tbody>
    </table>
    <small v-if="etablissement">Le résultat est recalculé à l’enregistrement.</small>
    <div><Button label="Enregistrer les applications" icon="pi pi-save" :loading="enregistrement" @click="emit('enregistrer', { bundles: bundles.value })" /></div>
  </div>
</template>
