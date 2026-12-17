<script setup>
import { computed } from 'vue';
import ValidatedInput from '@components/components/Forms/ValidatedInput.vue';
import { usePortailDashboardStore } from '@/stores/portailDashboardStore.js';

// Choix de l'espace du Portail (département actif, services) : affiché seulement s'il y a un choix à faire.
const emit = defineEmits(['change']);
const portail = usePortailDashboardStore();

const libelles = { departement: 'Département', service: 'Service', etablissement: 'Établissement' };
const options = computed(() => portail.espaces.map(espace => ({
  value: espace.cle,
  label: libelles[espace.type] ? `${libelles[espace.type]} : ${espace.libelle}` : espace.libelle,
})));

const selection = computed({
  get: () => portail.espace?.cle ?? null,
  set: (cle) => {
    if (!cle || cle === portail.espace?.cle) return;
    portail.choisirEspace(cle);
    emit('change', cle);
  },
});
</script>

<template>
  <ValidatedInput
      v-if="options.length > 1"
      v-model="selection"
      name="portail-espace"
      label="Espace"
      type="select"
      :options="options"
      :rules="[]"
      compact
      help-text="Chaque espace a sa propre disposition des widgets."
  />
</template>
