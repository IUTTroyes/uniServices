<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { getModerationService } from '@/service/questionnaire_service';

/** Bandeau de suivi : les commentaires ont-ils été analysés et les signalements traités ? */
const props = defineProps<{ uuid: string }>();
const etat = ref<any | null>(null);

const STATUTS: Record<string, { libelle: string; severite: string }> = {
  non_analyse: { libelle: 'Commentaires non analysés', severite: 'warn' },
  a_traiter: { libelle: 'Signalements à traiter', severite: 'danger' },
  traite: { libelle: 'Commentaires analysés et traités', severite: 'success' },
  sans_commentaire: { libelle: 'Aucun commentaire à analyser', severite: 'secondary' },
};

onMounted(async () => {
  try {
    etat.value = await getModerationService(props.uuid);
  } catch (e) {
    // Réservé à qui peut voir le questionnaire : pas de bandeau pour les autres.
    etat.value = null;
  }
});
</script>

<template>
  <div v-if="etat && STATUTS[etat.statut]" class="flex flex-wrap items-center justify-between gap-3 mb-4 p-3 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800">
    <div class="flex flex-wrap items-center gap-2 text-sm">
      <Tag :value="STATUTS[etat.statut].libelle" :severity="STATUTS[etat.statut].severite" />
      <span v-if="etat.total" class="text-gray-600 dark:text-gray-400">
        {{ etat.total }} commentaire(s)<span v-if="etat.restants">, {{ etat.restants }} à analyser</span><span v-if="etat.aTraiter">, {{ etat.aTraiter }} à traiter</span>
      </span>
    </div>
    <router-link v-if="etat.peutModerer && etat.total" :to="{ name: 'questionnaire_moderation', params: { id: uuid } }">
      <Button label="Modérer les commentaires" icon="pi pi-shield" size="small" outlined />
    </router-link>
  </div>
</template>
