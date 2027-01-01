<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { FooterComponent } from '@components';
import LogoIut from '@images/logo/logo_iut.png';
import { resolveLogoEtablissementUrl } from '@utils/logoEtablissement.js';
import { getIdentitePubliqueService } from '@/service/identite';
import ContactQualite from '@/components/Public/ContactQualite.vue';

/**
 * Habillage des pages ouvertes par un lien reçu, hors du menu de l'application : identité de l'établissement et pied de
 * page. Inactif, il ne rend que son contenu (la même vue sert aussi dans l'application).
 */
const props = withDefaults(defineProps<{
  active?: boolean;
  contact?: { nom: string; email: string; referent: boolean } | null;
  /** Objet du message proposé. */
  objet?: string;
}>(), { active: true, contact: null, objet: '' });

const logo = ref<string>(LogoIut);
const etablissement = ref('');

onMounted(async () => {
  if (!props.active) return;
  try {
    const identite = await getIdentitePubliqueService();
    etablissement.value = identite?.libelle ?? '';
    logo.value = resolveLogoEtablissementUrl(identite?.logo_name) || LogoIut;
  } catch (error) {
    // Le logo par défaut reste affiché.
  }
});
</script>

<template>
  <template v-if="!active">
    <div v-if="contact" class="flex justify-end"><ContactQualite :contact="contact" :objet="objet" /></div>
    <slot />
  </template>
  <div v-else class="min-h-screen flex flex-col bg-gray-50 dark:bg-gray-900">
    <header class="sticky top-0 z-20 border-b border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900">
      <div class="max-w-2xl mx-auto px-4 py-3 flex flex-wrap items-center gap-3">
        <img :src="logo" alt="" class="h-10 w-auto max-w-32 object-contain" />
        <div>
          <p class="font-bold text-slate-900 dark:text-white">{{ etablissement }}</p>
          <p class="text-sm text-slate-500 dark:text-slate-400">UniServices · Questionnaires</p>
        </div>
        <ContactQualite v-if="contact" :contact="contact" :objet="objet" class="sm:ml-auto" />
      </div>
    </header>
    <main class="flex-1">
      <slot />
    </main>
    <div class="max-w-2xl w-full mx-auto px-4 pb-6">
      <FooterComponent />
    </div>
  </div>
</template>
