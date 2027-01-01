<script setup>
import { useVersion } from '@helpers/useVersion.js';
import { useContactSupport } from '@composables/useContactSupport.js';
import LiensLegaux from '../legal/LiensLegaux.vue';

const { version } = useVersion();
const { contactSupport } = useContactSupport();
const annee = new Date().getFullYear();
</script>

<template>
  <footer class="mt-6 text-sm text-surface-600 dark:text-surface-300">
    <!-- Séparateur en dégradé à la couleur principale du module courant. -->
    <div aria-hidden="true" class="h-px bg-gradient-to-r from-transparent via-primary to-transparent"></div>

    <div class="flex flex-col gap-3 pt-5 sm:flex-row sm:items-center sm:justify-between">
      <div class="flex flex-col gap-1">
        <p class="m-0"><span class="font-bold">UniServices</span> · Version {{ version }}</p>
        <p class="m-0">Copyright &copy; {{ annee }} David Annebicque - Cyndel Herolt · <span lang="en">All rights reserved</span></p>
      </div>

      <div class="flex flex-col gap-1 sm:items-end">
        <LiensLegaux />
        <p v-if="contactSupport" class="m-0">Contact : <a :href="`mailto:${contactSupport}`" class="underline break-all">{{ contactSupport }}</a></p>
      </div>
    </div>
  </footer>
</template>
