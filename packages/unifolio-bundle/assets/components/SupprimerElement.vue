<script setup>
import { ButtonDelete } from '@components';

const props = defineProps({
  titre: { type: String, required: true },
  message: { type: String, required: true },
  supprimer: { type: Function, required: true },
});
const emit = defineEmits(['supprime']);
const confirme = async () => {
  try {
    await props.supprimer();
  } catch {
    // erreur déjà signalée par le service (apiCall)
    return;
  }
  emit('supprime');
};
</script>

<template>
  <ButtonDelete label="Supprimer" :tooltip="titre" :message="message" @confirm-delete="confirme" />
</template>
