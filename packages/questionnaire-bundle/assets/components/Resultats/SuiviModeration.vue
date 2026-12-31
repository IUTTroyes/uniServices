<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useConfirmation } from '@composables/useConfirmation';
import { getModerationService, publierAuxDepartementsService } from '@/service/questionnaire_service';

/** Bandeau de suivi : commentaires analysés et traités ? résultats publiés aux départements ? */
const props = defineProps<{ uuid: string }>();
const etat = ref<any | null>(null);

const STATUTS: Record<string, { libelle: string; severite: string }> = {
  non_analyse: { libelle: 'Commentaires non analysés', severite: 'warn' },
  a_traiter: { libelle: 'Signalements à traiter', severite: 'danger' },
  traite: { libelle: 'Commentaires analysés et traités', severite: 'success' },
  sans_commentaire: { libelle: 'Aucun commentaire à analyser', severite: 'secondary' },
};

const { confirmer } = useConfirmation();
const enCours = ref(false);

/** La page recharge pour que les résultats suivent le nouvel état. */
async function basculerPublication() {
  const publie = !etat.value.publieDepartementsLe;
  const ok = await confirmer({
    titre: publie ? 'Publier aux départements' : 'Dépublier les résultats',
    message: publie
      ? `${['non_analyse', 'a_traiter'].includes(etat.value.statut) ? 'Attention : des commentaires n’ont pas été relus ou traités. ' : ''}Les départements auront accès aux résultats et aux réponses de ce questionnaire.`
      : 'Seul le référent qualité aura de nouveau accès aux résultats et aux réponses ; la diffusion aux intervenants est suspendue.',
    libelle: publie ? 'Publier' : 'Dépublier',
  });
  if (!ok) return;
  enCours.value = true;
  try {
    etat.value = await publierAuxDepartementsService(props.uuid, publie);
  } catch (e) {
    // apiCall a affiché l'erreur.
  } finally {
    enCours.value = false;
  }
}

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
  <div v-if="etat && etat.referentDesigne === false" class="q-callout q-callout-warning text-sm mb-4" role="note">
    <i class="pi pi-exclamation-triangle" aria-hidden="true" />
    <p>Aucun référent qualité désigné : les personnes qui peuvent publier ce questionnaire voient les résultats non publiés. Désignez-en un dans les réglages du département.</p>
  </div>
  <div v-if="etat && STATUTS[etat.statut]" class="flex flex-wrap items-center justify-between gap-3 mb-4 p-3 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800">
    <div class="flex flex-wrap items-center gap-2 text-sm">
      <Tag :value="etat.publieDepartementsLe ? 'Résultats publiés aux départements' : 'Résultats non publiés'"
        :severity="etat.publieDepartementsLe ? 'success' : 'warn'" />
      <Tag :value="STATUTS[etat.statut].libelle" :severity="STATUTS[etat.statut].severite" />
      <span v-if="etat.total" class="text-gray-600 dark:text-gray-400">
        {{ etat.total }} commentaire(s)<span v-if="etat.restants">, {{ etat.restants }} à analyser</span><span v-if="etat.aTraiter">, {{ etat.aTraiter }} à traiter</span>
      </span>
    </div>
    <p v-if="!etat.peutModerer" class="flex items-center gap-2 text-sm text-gray-600 dark:text-gray-400">
      <i :class="etat.cloture ? 'pi pi-user' : 'pi pi-lock'" aria-hidden="true" />
      {{ etat.cloture
        ? 'La modération et la publication reviennent au référent qualité.'
        : 'Questionnaire encore ouvert : modération et publication aux départements possibles après sa clôture.' }}
    </p>
    <div v-else class="flex flex-wrap items-center gap-2">
      <router-link v-if="etat.total" :to="{ name: 'questionnaire_moderation', params: { id: uuid } }">
        <Button label="Modérer les commentaires" icon="pi pi-shield" size="small" outlined />
      </router-link>
      <Button :label="etat.publieDepartementsLe ? 'Dépublier' : 'Publier aux départements'"
        :icon="etat.publieDepartementsLe ? 'pi pi-eye-slash' : 'pi pi-send'"
        :severity="etat.publieDepartementsLe ? 'secondary' : 'primary'" size="small" :loading="enCours" @click="basculerPublication" />
    </div>
  </div>
</template>
