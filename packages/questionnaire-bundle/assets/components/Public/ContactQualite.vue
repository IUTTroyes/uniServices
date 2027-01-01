<script setup lang="ts">
import { computed } from 'vue';

/** Lien de messagerie vers la personne à contacter au sujet d'un questionnaire. */
const props = defineProps<{ contact: { nom: string; email: string; referent: boolean }; objet?: string }>();

const lien = computed(() => `mailto:${props.contact.email}${props.objet ? `?subject=${encodeURIComponent(props.objet)}` : ''}`);
const libelle = computed(() => (props.contact.referent ? 'Contacter le responsable qualité' : 'Contacter le responsable du questionnaire'));
</script>

<template>
  <a :href="lien" :title="`${contact.nom} — ${contact.email}`"
    class="inline-flex items-center gap-2 rounded-lg border border-primary-500 px-3 py-1.5 text-sm font-semibold text-primary-700 dark:text-primary-300 hover:bg-primary-50 dark:hover:bg-primary-950/40">
    <i class="pi pi-envelope" aria-hidden="true" />
    {{ libelle }}
  </a>
</template>
