<script setup>
import { useVersion } from '@helpers/useVersion.js';
import { useContactSupport } from '@composables/useContactSupport.js';
import LiensLegaux from '../legal/LiensLegaux.vue';

const { version } = useVersion();
const { contactSupport } = useContactSupport();
const annee = new Date().getFullYear();
</script>

<template>
  <div class="flex flex-col gap-3 border-t pt-6 sm:flex-row sm:items-center sm:justify-between">
    <div class="flex flex-col gap-1">
      <p class="m-0"><span class="font-bold">UniServices</span> · Version {{ version }}</p>
      <p class="m-0">Copyright &copy; {{ annee }} David Annebicque - Cyndel Herolt · All rights reserved</p>
    </div>

    <div class="flex flex-col gap-1 sm:items-end">
      <LiensLegaux />
      <p v-if="contactSupport" class="m-0">Contact : <a :href="`mailto:${contactSupport}`" class="underline break-all">{{ contactSupport }}</a></p>
    </div>
  </div>
</template>
