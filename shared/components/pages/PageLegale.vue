<script setup>
import { computed } from 'vue';
import ContenuLegal from '../components/legal/ContenuLegal.vue';
import { PAGES_LEGALES } from '../../utils/pagesLegales.js';

const props = defineProps({
  page: { type: String, required: true },
});

const titre = computed(() => PAGES_LEGALES.find(p => p.page === props.page)?.titre);
</script>

<template>
  <main class="w-full max-w-3xl mx-auto p-4 sm:py-10 flex flex-col gap-6">
    <nav aria-label="Pages légales" class="flex flex-wrap gap-4 text-sm">
      <router-link to="/" class="underline">Retour à l'application</router-link>
      <router-link v-for="lien in PAGES_LEGALES" :key="lien.page" :to="lien.path" class="underline">{{ lien.titre }}</router-link>
    </nav>
    <h1 class="text-3xl font-bold">{{ titre }}</h1>
    <ContenuLegal :key="page" :page="page" />
  </main>
</template>
