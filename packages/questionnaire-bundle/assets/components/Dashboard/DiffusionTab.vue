<script setup lang="ts">
import { EmptyState, ErrorState, ListSkeleton } from '@components';
import { formatDate } from '@/utils/date';

defineProps<{ surveys: any[]; isLoading?: boolean; hasError?: boolean }>();

const ETAPES: Record<string, { libelle: string; severite: string }> = {
  relecture: { libelle: 'À analyser et diffuser', severite: 'warn' },
  publies: { libelle: 'Résultats diffusés', severite: 'success' },
};
const etape = (survey: any) => ETAPES[survey.etapeResultats] ?? ETAPES.relecture;
</script>

<template>
  <ErrorState v-if="hasError" compact />
  <ListSkeleton v-else-if="isLoading" />
  <EmptyState
    v-else-if="surveys.length === 0"
    compact
    icon="pi pi-share-alt"
    title="Aucun questionnaire clôturé"
    description="Après la clôture, analysez les résultats puis diffusez-les aux collègues concernés."
  />
  <ul v-else class="space-y-2">
    <li
      v-for="survey in surveys"
      :key="survey.uuid"
      class="flex flex-wrap items-center justify-between gap-3 p-3 rounded-lg border border-gray-200 dark:border-gray-700"
    >
      <div class="min-w-0">
        <p class="font-semibold text-gray-900 dark:text-white">{{ survey.title }}</p>
        <p class="text-sm text-gray-500 dark:text-gray-400">
          {{ survey.totalResponses }} / {{ survey.totalInvited }} réponses<span v-if="survey.clotureLe || survey.closingDate"> · clôturé le {{ formatDate(survey.clotureLe || survey.closingDate) }}</span>
        </p>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <Tag :value="etape(survey).libelle" :severity="etape(survey).severite" />
        <router-link :to="{ name: 'questionnaire_analytics', params: { id: survey.uuid } }">
          <Button label="Analyser" icon="pi pi-chart-pie" size="small" severity="secondary" outlined />
        </router-link>
        <router-link :to="{ name: 'questionnaire_moderation', params: { id: survey.uuid } }">
          <Button label="Commentaires" icon="pi pi-shield" size="small" severity="secondary" outlined />
        </router-link>
        <router-link :to="{ name: 'questionnaire_diffusion', params: { id: survey.uuid } }">
          <Button label="Diffuser" icon="pi pi-share-alt" size="small" />
        </router-link>
      </div>
    </li>
  </ul>
</template>
