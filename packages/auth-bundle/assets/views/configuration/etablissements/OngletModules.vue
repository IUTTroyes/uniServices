<script setup>
import { computed, ref, watch } from 'vue';
import Button from 'primevue/button';
import Tag from 'primevue/tag';
import { ValidatedInput } from '@components';
import { definirModule, moduleRows } from '../organisationSettings';

/**
 * Accès aux applications. `etablissement` null : configuration commune.
 * Établissement : un interrupteur par application ; seul un écart avec la valeur par défaut est enregistré.
 */
const props = defineProps({
  organisation: { type: Object, required: true },
  etablissement: { type: Object, default: null },
  enregistrement: { type: Boolean, default: false },
});
const emit = defineEmits(['enregistrer']);

const source = computed(() => props.etablissement ?? props.organisation.instance);
const parDefaut = computed(() => props.etablissement?.modulesParDefaut ?? {});
const bundles = ref({});
watch(source, (valeur) => { bundles.value = { ...(valeur?.bundles ?? {}) }; }, { immediate: true });

const lignes = computed(() => props.etablissement
  ? moduleRows(props.organisation.modules, props.organisation.instance?.bundles, bundles.value, parDefaut.value)
  : moduleRows(props.organisation.modules, bundles.value));
const basculer = (cle, actif) => { bundles.value = definirModule(bundles.value, parDefaut.value, cle, actif); };

const modifie = computed(() => (props.organisation.modules ?? []).some(({ cle }) => bundles.value[cle] !== source.value?.bundles?.[cle]));
const pedagogiquesFermees = computed(() => lignes.value.some(l => l.disponible && !l.parDefaut));

const description = (ligne) => {
  if (!props.etablissement) return ligne.actif ? 'Proposée aux établissements' : 'Désactivée pour tous les établissements';
  if (!ligne.disponible) return 'Désactivée dans la configuration commune';
  return ligne.parDefaut ? 'Par défaut : activée' : 'Par défaut : désactivée (établissement administratif)';
};
</script>

<template>
  <div class="card">
    <div class="card-header">
      <div>
        <p class="top-card-header">Accès aux applications</p>
        <div class="flex flex-col items-start">
          <p class="uppercase text-xs font-bold mb-0! text-muted-color">{{ etablissement?.libelle ?? 'Configuration commune' }}</p>
          <h2 class="mt-0!">Applications</h2>
        </div>
      </div>
    </div>
    <div class="card-body flex flex-col gap-4">
      <p v-if="etablissement" class="m-0">
        Activez ou désactivez chaque application pour cet établissement. Une application désactivée dans la configuration commune ne peut pas être activée ici.
        <template v-if="pedagogiquesFermees">Les applications pédagogiques sont désactivées par défaut pour un établissement administratif.</template>
      </p>
      <p v-else class="m-0">Applications proposées dans l’installation. Chaque établissement peut ensuite les désactiver.</p>
      <ul class="list-none p-0 m-0">
        <li v-for="ligne in lignes" :key="ligne.cle"
          class="flex items-center justify-between gap-4 py-3 border-t border-surface-200 dark:border-surface-700">
          <div class="flex flex-col gap-1 min-w-0">
            <div class="flex flex-wrap items-center gap-2">
              <label :for="`module-${ligne.cle}`" class="font-medium">{{ ligne.libelle }}</label>
              <Tag v-if="etablissement && ligne.modifie" value="Propre à l’établissement" severity="info" />
              <Tag v-if="etablissement && !ligne.disponible" value="Indisponible" severity="warn" icon="pi pi-lock" />
            </div>
            <small class="text-muted-color">{{ description(ligne) }}</small>
          </div>
          <ValidatedInput type="toggle" :name="`module-${ligne.cle}`" :model-value="ligne.actif" :disabled="!ligne.disponible" compact
            @update:model-value="basculer(ligne.cle, $event)" />
        </li>
      </ul>
      <div class="flex flex-wrap items-center gap-3">
        <Button label="Enregistrer les applications" icon="pi pi-save" :loading="enregistrement" :disabled="!modifie"
          @click="emit('enregistrer', { bundles })" />
        <small v-if="modifie" class="text-muted-color">Modifications non enregistrées</small>
      </div>
    </div>
  </div>
</template>
