<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import Button from 'primevue/button';
import Tag from 'primevue/tag';
import { Card, EmptyState, ErrorState, HeaderComponent, ListSkeleton, ValidatedInput } from '@components';
import { demanderConfirmationsService, getSuiviConfirmationsService, relancerConfirmationsService } from '@/service/confirmation';
import { formatDate } from '@/utils/date';

/** Suivi (équipe) : demander la confirmation des matières avant publication, voir l'avancement, relancer. */
const route = useRoute();
const uuid = route.params.id as string;

const isLoading = ref(true);
const hasError = ref(false);
const action = ref<string | null>(null);
const etat = ref<any>(null);
const echeance = ref<Date | null>(new Date(Date.now() + 7 * 86400000));

const demandes = computed(() => etat.value?.demandes ?? []);
const confirmees = computed(() => demandes.value.filter((d: any) => d.confirmeeLe).length);

const jour = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;

async function executer(nom: string, fn: () => Promise<any>) {
  action.value = nom;
  try {
    etat.value = await fn();
  } catch (e) {
    // apiCall a affiché l'erreur du serveur.
  } finally {
    action.value = null;
  }
}
const demander = () => echeance.value && executer('demander', () => demanderConfirmationsService(uuid, jour(new Date(echeance.value as Date))));
const relancer = () => executer('relancer', () => relancerConfirmationsService(uuid));

onMounted(async () => {
  try {
    etat.value = await getSuiviConfirmationsService(uuid);
  } catch (error) {
    hasError.value = true;
  } finally {
    isLoading.value = false;
  }
});
</script>

<template>
  <div class="space-y-6">
    <HeaderComponent :titre="`Matières à confirmer — ${etat?.titre ?? ''}`" icon="pi pi-check-square" color="green"
      description="Avant de publier, faites confirmer par le département les matières évaluées, semestre par semestre."
      :back-url="{ name: 'questionnaire_builder', params: { id: uuid } }" />

    <ErrorState v-if="hasError" />
    <ListSkeleton v-else-if="isLoading" />
    <template v-else-if="etat">
      <Card v-if="etat.brouillon" title="Demander la confirmation" icon="pi pi-send" color="green">
        <p class="text-sm text-slate-600 dark:text-slate-400 mb-3">
          Le responsable de chaque semestre est prévenu par notification et e-mail ; direction et assistants sont en copie.
        </p>
        <ValidatedInput v-model="echeance" name="echeance" type="date" label="À confirmer avant le" />
        <div class="q-actions">
          <Button v-if="demandes.length > confirmees" label="Relancer" severity="secondary" outlined :loading="action === 'relancer'" :disabled="!!action" @click="relancer" />
          <Button :label="demandes.length ? 'Actualiser la demande' : 'Envoyer la demande'" icon="pi pi-send" :loading="action === 'demander'"
            :disabled="!echeance || !!action" @click="demander" />
        </div>
      </Card>

      <EmptyState v-if="demandes.length === 0" icon="pi pi-inbox" title="Aucune demande"
        description="Ajoutez des sections répétées au questionnaire, puis envoyez la demande." />
      <Card v-else title="Avancement" :subtitle="`${confirmees} semestre(s) confirmé(s) sur ${demandes.length}`" icon="pi pi-list" color="green">
        <ul class="divide-y divide-slate-100 dark:divide-slate-800">
          <li v-for="d in demandes" :key="d.id" class="py-3 flex flex-wrap items-center justify-between gap-3">
            <div>
              <p class="font-semibold text-slate-900 dark:text-white">{{ d.semestre }} · {{ d.diplome }}</p>
              <p class="text-sm text-slate-600 dark:text-slate-400">
                {{ d.confirmeeLe ? `Confirmé le ${formatDate(d.confirmeeLe)} par ${d.confirmeePar}` : `Attendu de ${d.responsables.join(', ')} avant le ${formatDate(d.echeance)}` }}
              </p>
            </div>
            <div class="flex items-center gap-3">
              <Tag v-if="d.confirmeeLe" severity="success" value="Confirmée" />
              <Tag v-else-if="d.forceeLe" severity="danger" value="Publiée sans confirmation" />
              <Tag v-else severity="warn" value="En attente" />
              <router-link :to="{ name: 'questionnaire_matieres_confirmation', params: { id: d.id } }"
                class="text-sm font-semibold text-primary-600 dark:text-primary-400 hover:underline">Voir</router-link>
            </div>
          </li>
        </ul>
      </Card>
    </template>
  </div>
</template>
