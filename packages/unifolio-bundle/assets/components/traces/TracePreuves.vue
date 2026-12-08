<script setup>
import { computed, ref, watch } from 'vue';
import Select from 'primevue/select';
import MediaPreview from './MediaPreview.vue';

const props = defineProps({ medias: { type: Array, required: true } });
const visuels = computed(() => props.medias.filter((m) => ['image', 'video'].includes(m.type) && m.fichier?.url));
const dispositions = ['Galerie', 'Liste'];
const tailles = { Petite: '14rem', Moyenne: '24rem', Grande: '36rem' };
const optionsTaille = Object.keys(tailles);
const cle = 'unifolio.preuves.affichage';

function lirePreferences() {
  try {
    return JSON.parse(localStorage.getItem(cle)) ?? {};
  } catch {
    return {};
  }
}

const preferences = lirePreferences();
const disposition = ref(dispositions.includes(preferences.disposition) ? preferences.disposition : 'Galerie');
const taille = ref(optionsTaille.includes(preferences.taille) ? preferences.taille : 'Moyenne');

watch([disposition, taille], () => {
  try {
    localStorage.setItem(cle, JSON.stringify({ disposition: disposition.value, taille: taille.value }));
  } catch {
    // Les réglages restent utilisables lorsque le stockage du navigateur est indisponible.
  }
});
</script>

<template>
  <div class="flex flex-wrap items-center justify-between gap-3">
    <h3 class="text-base font-semibold m-0">Preuves</h3>
    <div v-if="visuels.length" class="flex flex-wrap items-center gap-3">
      <label v-if="visuels.length > 1" class="flex items-center gap-2 text-sm">
        Disposition
        <!-- Réglages d'affichage : Select PrimeVue, hors ValidatedInput comme les filtres. -->
        <Select v-model="disposition" :options="dispositions" aria-label="Disposition des preuves" size="small" />
      </label>
      <label class="flex items-center gap-2 text-sm">
        Taille des aperçus
        <Select v-model="taille" :options="optionsTaille" aria-label="Taille des aperçus" size="small" />
      </label>
    </div>
  </div>
  <p v-if="!medias.length" class="text-muted-color m-0">Aucune preuve.</p>
  <div v-else class="flex min-w-0 items-start gap-4" :class="disposition === 'Liste' ? 'flex-col' : 'flex-wrap'" :style="{ '--hauteur-apercu': tailles[taille] }">
    <MediaPreview v-for="media in medias" :key="media.id" :media="media" />
  </div>
</template>
