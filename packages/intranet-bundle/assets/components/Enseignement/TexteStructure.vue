<script setup>
import { computed } from 'vue';
import { structurerTexte } from '@/utils/texteStructure.js';

const props = defineProps({ texte: { type: String, default: '' } });
const blocs = computed(() => structurerTexte(props.texte));
</script>

<template>
  <div class="flex flex-col gap-2">
    <template v-for="(bloc, i) in blocs" :key="i">
      <ul v-if="bloc.liste" class="list-disc pl-5 m-0!">
        <li v-for="(element, j) in bloc.liste" :key="j">{{ element }}</li>
      </ul>
      <p v-else class="m-0! whitespace-pre-line">{{ bloc.paragraphe }}</p>
    </template>
  </div>
</template>
