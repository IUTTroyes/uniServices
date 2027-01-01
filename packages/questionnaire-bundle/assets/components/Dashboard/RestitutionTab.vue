<script setup lang="ts">
import { ref } from 'vue';
import Dialog from 'primevue/dialog';
import { EmptyState, ErrorState, ListSkeleton, ValidatedInput } from '@components';
import { DialogHeader } from '@/components/Form';
import { ChatBubbleLeftRightIcon } from '@heroicons/vue/24/outline';
import { getRestitutionService, saveRestitutionService } from '@/service/questionnaire_service';
import { formatDate } from '@/utils/date';

defineProps<{ surveys: any[]; isLoading?: boolean; hasError?: boolean }>();

const survey = ref<any | null>(null);
const points = ref<{ dit: string; fait: string }[]>([]);
const publieLe = ref<string | null>(null);
const chargement = ref(false);
const enCours = ref(false);
const erreur = ref(false);

async function ouvrir(s: any) {
  survey.value = s;
  points.value = [];
  publieLe.value = null;
  erreur.value = false;
  chargement.value = true;
  try {
    const res = await getRestitutionService(s.uuid);
    publieLe.value = res.publieLe;
    points.value = res.points.length ? res.points.map((p: any) => ({ ...p })) : [{ dit: '', fait: '' }];
  } catch (e) {
    erreur.value = true;
  } finally {
    chargement.value = false;
  }
}

async function enregistrer(publier: boolean) {
  enCours.value = true;
  try {
    await saveRestitutionService(survey.value.uuid, points.value, publier);
    survey.value = null;
  } catch (e) {
    // apiCall a affiché l'erreur du serveur.
  } finally {
    enCours.value = false;
  }
}
</script>

<template>
  <ErrorState v-if="hasError" compact />
  <ListSkeleton v-else-if="isLoading" />
  <EmptyState
    v-else-if="surveys.length === 0"
    compact
    icon="pi pi-comments"
    title="Aucun questionnaire clôturé"
    description="Après la clôture, indiquez aux répondants ce que leurs réponses ont changé."
  />
  <ul v-else class="space-y-2">
    <li
      v-for="s in surveys"
      :key="s.uuid"
      class="flex flex-wrap items-center justify-between gap-3 p-3 rounded-lg border border-gray-200 dark:border-gray-700"
    >
      <div>
        <p class="font-semibold text-gray-900 dark:text-white">{{ s.title }}</p>
        <p v-if="!s.publieDepartementsLe" class="text-sm text-gray-500 dark:text-gray-400">Disponible une fois les résultats publiés aux départements.</p>
      </div>
      <Button label="Rédiger le retour" icon="pi pi-pencil" size="small" :disabled="!s.publieDepartementsLe" @click="ouvrir(s)" />
    </li>
  </ul>

  <Dialog
    :visible="!!survey"
    modal
    :draggable="false"
    :style="{ width: '92vw', maxWidth: '900px' }"
    @update:visible="survey = null"
  >
    <template #header>
      <DialogHeader :icon="ChatBubbleLeftRightIcon" title="Vous avez dit, nous avons fait" />
    </template>

    <ListSkeleton v-if="chargement" />
    <ErrorState v-else-if="erreur" compact />
    <div v-else class="space-y-4">
      <p class="text-sm text-gray-600 dark:text-gray-400">
        {{ survey?.title }} — une fois publié, ce retour est visible par toutes les personnes invitées à répondre.
        <span v-if="publieLe" class="font-semibold">Publié le {{ formatDate(publieLe) }}.</span>
      </p>
      <div v-for="(point, i) in points" :key="i" class="grid grid-cols-1 md:grid-cols-[1fr_1fr_auto] gap-3 items-start">
        <ValidatedInput v-model="point.dit" :name="`dit-${i}`" type="textarea" label="Vous avez dit" compact />
        <ValidatedInput v-model="point.fait" :name="`fait-${i}`" type="textarea" label="Nous avons fait" compact />
        <Button icon="pi pi-trash" severity="danger" text aria-label="Retirer ce point" @click="points.splice(i, 1)" />
      </div>
      <Button label="Ajouter un point" icon="pi pi-plus" text :disabled="points.length >= 20" @click="points.push({ dit: '', fait: '' })" />
    </div>

    <template #footer>
      <Button
        :label="publieLe ? 'Dépublier et garder en brouillon' : 'Enregistrer le brouillon'"
        severity="secondary"
        outlined
        :disabled="chargement || erreur || enCours"
        @click="enregistrer(false)"
      />
      <Button label="Publier" icon="pi pi-send" :disabled="chargement || erreur || enCours" @click="enregistrer(true)" />
    </template>
  </Dialog>
</template>
