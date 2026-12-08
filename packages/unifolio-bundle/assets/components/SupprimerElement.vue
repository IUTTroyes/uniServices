<script setup>
import Button from 'primevue/button';
import { useConfirmation } from '@composables/useConfirmation';

const props = defineProps({
  titre: { type: String, required: true },
  message: { type: String, required: true },
  supprimer: { type: Function, required: true },
});
const emit = defineEmits(['supprime']);
const { confirmer } = useConfirmation();
const demander = () => confirmer({
  header: props.titre,
  message: props.message,
  icon: 'pi pi-trash',
  libelle: 'Supprimer',
  danger: true,
  accept: async () => {
    try {
      await props.supprimer();
    } catch (e) {
      return;
    }
    emit('supprime');
  },
});
</script>

<template>
  <Button label="Supprimer" :aria-label="titre" icon="pi pi-trash" severity="danger" outlined size="small" @click="demander" />
</template>
