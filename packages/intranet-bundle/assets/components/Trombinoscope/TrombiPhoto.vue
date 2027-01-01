<script setup>
import { computed, ref, watch } from 'vue';
import { urlPhoto } from '@helpers/photos';

const props = defineProps({
  personne: { type: Object, required: true },
  dossier: { type: String, required: true },
});

const enEchec = ref(false);
watch(() => props.personne.photo, () => { enEchec.value = false; });

const source = computed(() => (enEchec.value ? null : urlPhoto(props.personne.photo, props.dossier)));

const initiales = computed(() => `${props.personne.prenom?.[0] ?? ''}${props.personne.nom?.[0] ?? ''}`.toUpperCase());
</script>

<template>
  <div class="overflow-hidden rounded-lg bg-gray-100 flex items-center justify-center text-gray-600 font-semibold">
    <!-- Le nom est toujours écrit à côté : la photo est décorative pour un lecteur d'écran. -->
    <img v-if="source" :src="source" alt="" loading="lazy" class="w-full h-full object-cover" @error="enEchec = true" />
    <span v-else aria-hidden="true">{{ initiales }}</span>
  </div>
</template>
