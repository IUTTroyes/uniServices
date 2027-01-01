<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import Button from 'primevue/button';
import Column from 'primevue/column';
import DataTable from 'primevue/datatable';
import Tag from 'primevue/tag';
import { Card, EmptyState, ErrorState, HeaderComponent, ListSkeleton, ValidatedInput } from '@components';
import { getDepartementSemestresService } from '@requests';
import { getMiniSemestresService } from '@/service/referentiel';
import { getTuteursService, importerTuteursService } from '@/service/tuteurs';

/** Gestionnaire : importer les couples tuteur/étudiant du semestre visé par l'enquête. */
const route = useRoute();
const uuid = route.params.id as string;

const isLoading = ref(true);
const hasError = ref(false);
const isImporting = ref(false);
const etat = ref<any>(null);
const semestres = ref<any[]>([]);
const semestre = ref<number | null>(null);
const csv = ref('');
const fichier = ref('');

const couples = computed(() => etat.value?.couples ?? []);
const MODELE = 'tuteur_email;tuteur_nom;tuteur_prenom;etudiant_nom;etudiant_prenom;entreprise';
const STATUTS: Record<string, { value: string; severity: string }> = {
  a_inviter: { value: 'À inviter', severity: 'secondary' },
  invite: { value: 'Invité', severity: 'warn' },
  fait: { value: 'A répondu', severity: 'success' },
};

async function choisirFichier(event: Event) {
  const f = (event.target as HTMLInputElement).files?.[0];
  if (!f) return;
  const octets = await f.arrayBuffer();
  try {
    csv.value = new TextDecoder('utf-8', { fatal: true }).decode(octets);
  } catch (e) {
    // Export Excel français.
    csv.value = new TextDecoder('windows-1252').decode(octets);
  }
  fichier.value = f.name;
}

async function importer() {
  if (!semestre.value || !csv.value) return;
  isImporting.value = true;
  try {
    etat.value = await importerTuteursService(uuid, semestre.value, csv.value);
  } catch (e) {
    // apiCall a affiché l'erreur du serveur.
  } finally {
    isImporting.value = false;
  }
}

onMounted(async () => {
  try {
    const suivi = await getTuteursService(uuid);
    etat.value = suivi;
    // Seuls les semestres du département du questionnaire sont acceptés par le serveur.
    const liste = suivi?.departement ? await getDepartementSemestresService(suivi.departement) : await getMiniSemestresService();
    semestres.value = (liste?.member ?? liste ?? []).map((s: any) => ({ label: s.libelle, value: s.id }));
    semestre.value = suivi?.semestre?.id ?? null;
  } catch (error) {
    hasError.value = true;
  } finally {
    isLoading.value = false;
  }
});
</script>

<template>
  <div class="space-y-6">
    <HeaderComponent :titre="`Tuteurs d'entreprise — ${etat?.titre ?? ''}`" icon="pi pi-users" color="green"
      description="Un questionnaire par semestre : chaque tuteur reçoit un seul e-mail et répond pour chacun de ses étudiants."
      :back-url="{ name: 'questionnaire_builder', params: { id: uuid } }" />

    <ErrorState v-if="hasError" />
    <ListSkeleton v-else-if="isLoading" />
    <template v-else-if="etat">
      <EmptyState v-if="etat.anonyme" icon="pi pi-eye-slash" color="amber" title="Questionnaire anonyme"
        description="Une enquête aux tuteurs est nominative : désactivez l'anonymat dans les paramètres du questionnaire." />
      <Card v-else title="Importer les couples" icon="pi pi-upload" color="green">
        <p class="text-sm text-slate-600 dark:text-slate-400 mb-1">Fichier CSV dont la première ligne est :</p>
        <code class="block text-sm mb-3 break-all">{{ MODELE }}</code>
        <ValidatedInput v-model="semestre" name="semestre" type="select" label="Semestre concerné" :options="semestres" filter />
        <!-- Exception ValidatedInput : le fichier est lu dans le navigateur (encodage), pas envoyé tel quel. -->
        <label for="csv-tuteurs" class="q-label">Fichier des couples</label>
        <input id="csv-tuteurs" type="file" accept=".csv,text/csv" class="block text-sm" @change="choisirFichier" />
        <p class="text-sm text-slate-500 dark:text-slate-400 mt-2">
          {{ etat.brouillon ? 'Un nouvel import remplace la liste. Les invitations partent à la publication.' : 'Seuls les nouveaux couples sont ajoutés et invités.' }}
        </p>
        <p v-if="etat.import" class="text-sm font-semibold mt-2" role="status">
          {{ etat.import.ajoutes }} couple(s) ajouté(s), {{ etat.import.ignores }} ignoré(s) (doublons).
        </p>
        <div class="q-actions">
          <Button label="Importer" icon="pi pi-upload" :loading="isImporting" :disabled="!semestre || !fichier || isImporting" @click="importer" />
        </div>
      </Card>

      <EmptyState v-if="!couples.length" icon="pi pi-inbox" title="Aucun couple importé" />
      <Card v-else title="Couples importés" :subtitle="`${couples.length} couple(s) · ${etat.semestre?.libelle ?? ''}`" icon="pi pi-list" color="green">
        <DataTable :value="couples" data-key="id" paginator :rows="25" striped-rows>
          <Column field="tuteur" header="Tuteur" sortable />
          <Column field="email" header="Adresse" sortable />
          <Column field="etudiant" header="Étudiant" sortable />
          <Column field="entreprise" header="Entreprise" sortable />
          <Column header="État">
            <template #body="{ data }"><Tag :value="STATUTS[data.statut].value" :severity="STATUTS[data.statut].severity" /></template>
          </Column>
        </DataTable>
      </Card>
    </template>
  </div>
</template>
