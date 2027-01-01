<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import Button from 'primevue/button';
import Checkbox from 'primevue/checkbox';
import Tag from 'primevue/tag';
import { Card, EmptyState, ErrorState, HeaderComponent, ListSkeleton, ValidatedInput } from '@components';
import { confirmerMatieresService, getConfirmationService } from '@/service/confirmation';
import { formatDate } from '@/utils/date';

/** Liste pré-cochée des enseignements d'un semestre : le responsable décoche, ajoute, commente puis confirme. */
const route = useRoute();
const id = route.params.id as string;

const isLoading = ref(true);
const hasError = ref(false);
const isSaving = ref(false);
const demande = ref<any>(null);
const selection = ref<number[]>([]);
const commentaire = ref('');

const TYPES: Record<string, string> = { matiere: 'Matière', ressource: 'Ressource', sae: 'SAÉ' };
const total = computed(() => demande.value?.enseignements?.length ?? 0);

async function charger() {
  isLoading.value = true;
  hasError.value = false;
  try {
    demande.value = await getConfirmationService(id);
    selection.value = demande.value.enseignements.filter((e: any) => e.retenu).map((e: any) => e.id);
    commentaire.value = demande.value.commentaire ?? '';
  } catch (error) {
    hasError.value = true;
  } finally {
    isLoading.value = false;
  }
}

async function confirmer() {
  isSaving.value = true;
  try {
    await confirmerMatieresService(id, selection.value, commentaire.value);
    await charger();
  } catch (e) {
    // apiCall a affiché l'erreur du serveur.
  } finally {
    isSaving.value = false;
  }
}

onMounted(charger);
</script>

<template>
  <div class="space-y-6">
    <HeaderComponent :titre="demande ? `Matières à évaluer — ${demande.semestre}` : 'Matières à évaluer'"
      :description="demande ? `${demande.questionnaire} · à confirmer avant le ${formatDate(demande.echeance)}` : ''"
      icon="pi pi-check-square" color="green" :back-url="{ name: 'questionnaire_matieres' }" />

    <ErrorState v-if="hasError" />
    <ListSkeleton v-else-if="isLoading" />
    <template v-else-if="demande">
      <div v-if="demande.confirmeeLe" class="q-callout q-callout-info text-sm" role="status">
        <i class="pi pi-check-circle" aria-hidden="true" />
        <p>Confirmée le {{ formatDate(demande.confirmeeLe) }} par {{ demande.confirmeePar }}.</p>
      </div>
      <div v-if="!demande.peutConfirmer" class="q-callout q-callout-info text-sm" role="note">
        <i class="pi pi-lock" aria-hidden="true" />
        <p>Lecture seule : la confirmation revient au responsable du semestre ou au chef de département, avant la publication.</p>
      </div>
      <EmptyState v-if="total === 0" icon="pi pi-inbox" title="Aucun enseignement" description="Aucun enseignement n'est rattaché à ce semestre." />
      <Card v-else title="Enseignements du semestre" :subtitle="`${selection.length} retenu(s) sur ${total}`" icon="pi pi-book" color="green">
        <ul class="divide-y divide-slate-100 dark:divide-slate-800">
          <li v-for="e in demande.enseignements" :key="e.id" class="py-3 flex items-start gap-3">
            <Checkbox v-model="selection" :value="e.id" :input-id="`ens-${e.id}`" :disabled="!demande.peutConfirmer" />
            <label :for="`ens-${e.id}`" class="flex-1 cursor-pointer">
              <span class="font-semibold text-slate-900 dark:text-white">{{ e.code }} — {{ e.libelle }}</span>
              <span class="block text-sm text-slate-600 dark:text-slate-400">
                {{ e.intervenants.length ? e.intervenants.join(', ') : 'Aucun intervenant au prévisionnel' }}
              </span>
            </label>
            <div class="flex flex-wrap justify-end gap-2">
              <Tag severity="secondary" :value="TYPES[e.type] ?? e.type" />
              <Tag v-if="!e.propose" severity="info" value="Non proposé" />
              <Tag v-if="e.ecarteDerniereFois" severity="warn" value="Écarté la dernière fois" />
            </div>
          </li>
        </ul>
        <div class="mt-4">
          <ValidatedInput v-model="commentaire" name="commentaire" type="textarea" label="Commentaire (facultatif)" :rows="3"
            :input-attrs="{ maxlength: 2000, disabled: !demande.peutConfirmer }" />
        </div>
        <div v-if="demande.peutConfirmer" class="q-actions">
          <Button label="Confirmer la liste" icon="pi pi-check" :loading="isSaving" @click="confirmer" />
        </div>
      </Card>
    </template>
  </div>
</template>
