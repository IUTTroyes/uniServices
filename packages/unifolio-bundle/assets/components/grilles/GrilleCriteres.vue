<script setup>
import { computed } from 'vue';
import { VueDraggableNext as draggable } from 'vue-draggable-next';
import { Card, ValidatedInput } from '@components';
import Button from 'primevue/button';
import Select from 'primevue/select';
import Tag from 'primevue/tag';
import { TYPES_CRITERE, CRITERE_IA, nouveauCritere } from './options';

/**
 * Critères d'une grille. En édition, `criteres` est modifié sur place ; sinon `affiche` (lecture seule) est présenté.
 */
const props = defineProps({
  criteres: { type: Array, required: true },
  affiche: { type: Array, default: null },
  enEdition: { type: Boolean, default: false },
});
const emit = defineEmits(['modifie']);

const cloner = (v) => JSON.parse(JSON.stringify(v));

const critereIa = computed({
  get: () => props.criteres.some((c) => c.source === 'declaration_ia'),
  set: (actif) => {
    if (actif && !critereIa.value) props.criteres.push(cloner(CRITERE_IA));
    if (!actif) props.criteres.splice(0, props.criteres.length, ...props.criteres.filter((c) => c.source !== 'declaration_ia'));
    emit('modifie');
  },
});
const ajouterCritere = () => { props.criteres.push(nouveauCritere()); emit('modifie'); };
const retirerCritere = (i) => { props.criteres.splice(i, 1); emit('modifie'); };

const poidsTotal = computed(() => props.criteres.filter((c) => c.type !== 'texte').reduce((t, c) => t + (Number(c.poids) || 0), 0));
const part = (c) => (c.type === 'texte' || !poidsTotal.value ? null : Math.round(((Number(c.poids) || 0) * 100) / poidsTotal.value));
const libelleType = (v) => TYPES_CRITERE.find((t) => t.value === v)?.label ?? v;
</script>

<template>
  <Card bare tag="section" class="p-4 flex flex-col gap-3">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <h3 class="text-base font-semibold m-0">Critères</h3>
      <div v-if="enEdition" class="flex items-center gap-4">
        <ValidatedInput v-model="critereIa" name="grille-critere-ia" type="toggle" label="Évaluer l'usage de l'IA" compact />
        <Button label="Critère" icon="pi pi-plus" size="small" outlined @click="ajouterCritere" />
      </div>
    </div>
  
    <draggable :list="criteres" handle=".poignee" :disabled="!enEdition" class="flex flex-col gap-3" @end="emit('modifie')">
      <div
        v-for="(c, i) in (enEdition ? criteres : affiche ?? [])"
        :key="i"
        class="border rounded-lg p-3 flex flex-col gap-3"
        :class="c.source === 'declaration_ia' ? 'border-violet-300 bg-violet-50/40 dark:bg-violet-950/20' : 'border-surface-200'"
      >
        <template v-if="enEdition">
          <div class="flex flex-wrap items-center gap-2">
            <i class="pi pi-bars poignee cursor-move text-muted-color" />
            <Tag v-if="c.source === 'declaration_ia'" value="IA" severity="contrast" icon="pi pi-sparkles" />
            <ValidatedInput v-model="c.libelle" :name="`grille-critere-libelle-${i}`" placeholder="Libellé du critère" class="flex-1 min-w-48" @input="emit('modifie')" compact />
            <ValidatedInput v-model="c.type" :name="`grille-critere-type-${i}`" type="select" :options="TYPES_CRITERE" :input-attrs="{ 'aria-label': 'Type du critère' }" class="w-48" @update:model-value="emit('modifie')" compact />
            <Button icon="pi pi-trash" severity="danger" text rounded size="small" aria-label="Retirer le critère" @click="retirerCritere(i)" />
          </div>
          <div class="grid gap-3 md:grid-cols-2">
            <ValidatedInput v-model="c.description" :name="`grille-critere-description-${i}`" type="textarea" :rows="2" placeholder="Description (vue par l'étudiant si visible)" :input-attrs="{ autoResize: true }" @input="emit('modifie')" compact />
            <ValidatedInput v-model="c.aide" :name="`grille-critere-aide-${i}`" type="textarea" :rows="2" placeholder="Indicateurs observables (aide à l'évaluateur)" :input-attrs="{ autoResize: true }" @input="emit('modifie')" compact />
          </div>
          <div class="flex flex-wrap items-center gap-4 text-sm">
            <label v-if="c.type !== 'texte'" class="flex items-center gap-2">
              Poids <ValidatedInput v-model="c.poids" :name="`grille-critere-poids-${i}`" type="number" :min="0" :max="100" @input="emit('modifie')" compact />
              <span v-if="part(c) !== null" class="text-muted-color">({{ part(c) }} %)</span>
            </label>
            <label v-if="c.type === 'note'" class="flex items-center gap-2">
              Sur <ValidatedInput v-model="c.noteMax" :name="`grille-critere-note-max-${i}`" type="number" :min="1" @input="emit('modifie')" compact />
            </label>
            <ValidatedInput v-if="c.type !== 'texte'" v-model="c.obligatoire" :name="`grille-critere-obligatoire-${i}`" type="checkbox" label="Obligatoire" @change="emit('modifie')" compact />
            <span v-else class="text-muted-color">Une appréciation libre est toujours facultative.</span>
            <ValidatedInput v-model="c.visibleEtudiant" :name="`grille-critere-visible-${i}`" type="checkbox" label="Visible par l'étudiant" @change="emit('modifie')" compact />
            <ValidatedInput v-model="c.utiliseAutoEval" :name="`grille-critere-autoeval-${i}`" type="checkbox" label="Utilisé en auto-évaluation" @change="emit('modifie')" compact />
          </div>
        </template>
        <template v-else>
          <div class="flex flex-wrap items-center gap-2">
            <Tag v-if="c.source === 'declaration_ia'" value="IA" severity="contrast" icon="pi pi-sparkles" />
            <span class="font-medium flex-1">{{ c.libelle }}</span>
            <Tag :value="libelleType(c.type)" severity="secondary" />
            <Tag v-if="c.type !== 'texte'" :value="`poids ${c.poids}`" severity="secondary" />
          </div>
          <p v-if="c.description" class="text-sm m-0">{{ c.description }}</p>
          <p v-if="c.aide" class="text-sm text-muted-color m-0">{{ c.aide }}</p>
        </template>
      </div>
    </draggable>
  </Card>
</template>
