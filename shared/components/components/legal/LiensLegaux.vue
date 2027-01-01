<script setup>
import { computed, ref } from 'vue';
import Dialog from 'primevue/dialog';
import ContenuLegal from './ContenuLegal.vue';
import { PAGES_LEGALES } from '../../../utils/pagesLegales.js';

const ouverte = ref(null);
const titre = computed(() => PAGES_LEGALES.find(p => p.page === ouverte.value)?.titre);
</script>

<template>
  <nav aria-label="Pages légales" class="flex flex-wrap gap-x-4 gap-y-1">
    <button
      v-for="lien in PAGES_LEGALES"
      :key="lien.page"
      type="button"
      class="underline cursor-pointer"
      aria-haspopup="dialog"
      @click="ouverte = lien.page"
    >
      {{ lien.titre }}
    </button>
    <Dialog
      :visible="ouverte !== null"
      :header="titre"
      modal
      dismissable-mask
      class="w-full max-w-3xl mx-4"
      @update:visible="ouverte = null"
    >
      <ContenuLegal v-if="ouverte" :page="ouverte" />
    </Dialog>
  </nav>
</template>
