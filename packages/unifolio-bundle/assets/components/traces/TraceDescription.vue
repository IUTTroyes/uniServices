<script setup>
import { computed } from 'vue';
import { Card, ValidatedInput, validationRules } from '@components';
import { TYPES_ACTIVITE } from './options';

/** Informations d'une trace : titre, année de BUT, date, type d'activité, contexte et démarche. */
const props = defineProps({
  scolarites: { type: Array, default: () => [] },
  modifiable: { type: Boolean, default: true },
  /** Les rattachements existants figent l'année de la trace. */
  changementAnneeBloque: { type: Boolean, default: false },
});

const titre = defineModel('titre', { type: String, default: '' });
const scolarite = defineModel('scolarite', { default: null });
const dateRealisation = defineModel('dateRealisation', { default: null });
const typeActivite = defineModel('typeActivite', { default: null });
const contexte = defineModel('contexte', { type: String, default: '' });

const libelleScolarite = (s) => [s.annee, s.anneeUniversitaire].filter(Boolean).join(' — ');
const optionsScolarites = computed(() => props.scolarites.map((s) => ({ label: libelleScolarite(s), value: s.id })));
</script>

<template>
  <Card bare tag="section" class="p-4 flex flex-col gap-4">
    <h3 class="text-base font-semibold m-0">Description</h3>
    <div class="flex flex-col gap-2">
      <ValidatedInput v-model="titre" name="trace-titre" label="Titre" :rules="[validationRules.required]" validate-on-blur :disabled="!modifiable" :input-attrs="{ maxlength: 255 }" compact />
    </div>
    <div class="grid gap-4 sm:grid-cols-3">
      <div v-if="scolarites.length === 1 && scolarite" class="flex flex-col gap-2">
        <span class="font-medium">Année de BUT</span>
        <span id="trace-annee" class="py-2 font-medium">
          {{ libelleScolarite(scolarites[0]) }}
        </span>
      </div>
      <ValidatedInput
        v-else
        v-model="scolarite"
        name="trace-annee"
        label="Année de BUT"
        type="select"
        :options="optionsScolarites"
        :disabled="!modifiable || changementAnneeBloque"
        placeholder="Choisir"
        :help-text="changementAnneeBloque ? 'Retirez les rattachements pour changer d’année.' : ''"
        compact
      />
      <div class="flex flex-col gap-2">
        <ValidatedInput v-model="dateRealisation" name="trace-date" label="Date de réalisation" type="date" :disabled="!modifiable" :input-attrs="{ showButtonBar: false }" compact />
      </div>
      <div class="flex flex-col gap-2">
        <ValidatedInput v-model="typeActivite" name="trace-type" label="Type d'activité" type="select" :options="TYPES_ACTIVITE" show-clear placeholder="Choisir" :disabled="!modifiable" compact />
      </div>
    </div>
    <div class="flex flex-col gap-2">
      <ValidatedInput v-model="contexte" name="trace-contexte" label="Contexte et démarche" type="textarea" :rows="6" placeholder="Situation, objectifs, votre rôle, ce que vous avez appris…" :disabled="!modifiable" :input-attrs="{ autoResize: true }" compact />
    </div>
  </Card>
</template>
