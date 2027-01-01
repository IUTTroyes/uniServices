<script setup lang="ts">
import { onMounted, ref } from 'vue';
import Tag from 'primevue/tag';
import { Card, EmptyState, ErrorState, HeaderComponent, ListSkeleton } from '@components';
import { getMesConfirmationsService } from '@/service/confirmation';
import { formatDate } from '@/utils/date';

/** Demandes de confirmation des matières qui concernent la personne connectée (à confirmer ou en copie). */
const isLoading = ref(true);
const hasError = ref(false);
const demandes = ref<any[]>([]);

onMounted(async () => {
  try {
    demandes.value = (await getMesConfirmationsService()) ?? [];
  } catch (error) {
    hasError.value = true;
  } finally {
    isLoading.value = false;
  }
});
</script>

<template>
  <div class="space-y-6">
    <HeaderComponent titre="Matières à évaluer" icon="pi pi-check-square" color="green"
      description="Avant le lancement d'une campagne, confirmez les ressources, SAÉ et matières de vos semestres à évaluer." />

    <ErrorState v-if="hasError" />
    <ListSkeleton v-else-if="isLoading" />
    <EmptyState v-else-if="demandes.length === 0" icon="pi pi-inbox" title="Aucune demande en cours"
      description="Vous serez prévenu(e) quand une liste de matières sera à confirmer." />
    <Card v-else title="Demandes en cours" icon="pi pi-list" color="green">
      <ul class="divide-y divide-slate-100 dark:divide-slate-800">
        <li v-for="d in demandes" :key="d.id" class="py-3 flex flex-wrap items-center justify-between gap-3">
          <div>
            <p class="font-semibold text-slate-900 dark:text-white">{{ d.semestre }} · {{ d.diplome }}</p>
            <p class="text-sm text-slate-600 dark:text-slate-400">{{ d.questionnaire }} — avant le {{ formatDate(d.echeance) }}</p>
          </div>
          <div class="flex items-center gap-3">
            <Tag v-if="d.confirmeeLe" severity="success" value="Confirmée" />
            <Tag v-else severity="warn" value="À confirmer" />
            <router-link :to="{ name: 'questionnaire_matieres_confirmation', params: { id: d.id } }"
              class="text-sm font-semibold text-primary-600 dark:text-primary-400 hover:underline">
              {{ d.peutConfirmer ? (d.confirmeeLe ? 'Modifier' : 'Confirmer') : 'Consulter' }}
            </router-link>
          </div>
        </li>
      </ul>
    </Card>
  </div>
</template>
