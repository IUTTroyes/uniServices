<script setup>
import { Card, ValidatedInput } from '@components';
import { CONCEPTION_IA, REALISATION_IA } from './options';

/** Déclaration d'usage de l'IA d'une trace (obligatoire au dépôt). */
defineProps({
  modifiable: { type: Boolean, default: true },
});

const conception = defineModel('conception', { default: null });
const realisation = defineModel('realisation', { default: null });
const detail = defineModel('detail', { type: String, default: '' });
</script>

<template>
  <Card bare tag="section" class="p-4 flex flex-col gap-4">
    <h3 class="text-base font-semibold m-0">Usage de l'IA</h3>
    <p class="text-sm text-muted-color m-0">Déclaration obligatoire pour déposer la trace.</p>
    <div class="flex flex-col gap-2">
      <ValidatedInput v-model="conception" name="trace-conception-ia" label="Dans la conception" type="select" :options="CONCEPTION_IA" placeholder="À renseigner" :disabled="!modifiable" compact />
    </div>
    <div class="flex flex-col gap-2">
      <ValidatedInput v-model="realisation" name="trace-realisation-ia" label="Dans la réalisation" type="select" :options="REALISATION_IA" placeholder="À renseigner" :disabled="!modifiable" compact />
    </div>
    <div class="flex flex-col gap-2">
      <ValidatedInput v-model="detail" name="trace-ia-detail" label="Précisions" type="textarea" :rows="3" placeholder="Outils utilisés et pour quoi faire" :disabled="!modifiable" :input-attrs="{ autoResize: true }" compact />
    </div>
  </Card>
</template>
