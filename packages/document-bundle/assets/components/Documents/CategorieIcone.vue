<script setup>
import { computed } from 'vue';
import { couleurHex } from '@/service/utils/apparenceCategorie';

const props = defineProps({
  icon: { type: String, default: 'pi pi-folder' },
  color: { type: String, default: null },
});

// Les catégories existantes peuvent encore porter un emoji.
const estPrimeIcon = computed(() => props.icon?.startsWith('pi '));
const couleur = computed(() => couleurHex(props.color));
</script>

<template>
  <i v-if="estPrimeIcon" :class="icon" :style="{ color: couleur }" aria-hidden="true" />
  <span v-else aria-hidden="true">{{ icon }}</span>
</template>
