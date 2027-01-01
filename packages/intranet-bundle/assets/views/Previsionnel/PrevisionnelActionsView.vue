<script setup>
import { ref, onMounted, watch } from 'vue';
import { EmptyState, ErrorState, ListSkeleton, ValidatedInput } from '@components';
import { getAnneesUniversitairesService, getSemestresService } from '@requests';
import { useUsersStore } from '@stores';
import { getSelectedAnneeUniversitaireId } from '@helpers/contexteAnnuel.js';
import { messageErreur } from '@helpers/apiCall';
import { showDanger, showSuccess } from '@helpers/toast.js';
import ContexteSelection from '@components/components/Structure/ContexteSelection.vue';
import { usePrevisionnelSemestres } from '@/composables/usePrevisionnelSemestres.js';
import { copierPrevisionnelService, importerPrevisionnelService } from '@/service/previsionnelActionsService.js';
import { colonnesPrevisionnel, lireCsvPrevisionnel } from '@/service/utils/previsionnelCsv.js';

const { semestres, semestre, chargementSemestres, erreurSemestres } = usePrevisionnelSemestres();
const departementId = useUsersStore().departementDefaut?.id;
const ancienneAnnee = ref(null);
const annees = ref([]);
const source = ref(null);
const sources = ref([]);
const fichier = ref(null);
const fichierInput = ref(null);
const chargementSource = ref(false);
const chargementAnnees = ref(true);
const enregistrement = ref(false);
const erreurAnnees = ref(false);
const erreurSource = ref(false);

onMounted(async () => {
  try {
    const disponibles = await getAnneesUniversitairesService();
    annees.value = (disponibles ?? []).filter(({ id }) => id !== getSelectedAnneeUniversitaireId());
  } catch {
    erreurAnnees.value = true;
  } finally {
    chargementAnnees.value = false;
  }
});

watch(ancienneAnnee, async (annee, _, onCleanup) => {
  let courant = true;
  onCleanup(() => { courant = false; });
  source.value = null;
  sources.value = [];
  erreurSource.value = false;
  chargementSource.value = Boolean(annee);
  if (!annee || !departementId) return;

  try {
    const liste = await getSemestresService({ departement: departementId, anneeUniversitaire: annee.id, pagination: false }, '/annee-light');
    if (courant) {
      sources.value = (liste ?? []).map((item) => ({
        ...item, label: [item.annee?.libelle, item.libelle].filter(Boolean).join(' · '),
      }));
    }
  } catch {
    if (courant) erreurSource.value = true;
  } finally {
    if (courant) chargementSource.value = false;
  }
});

const executer = async (action) => {
  enregistrement.value = true;
  try {
    const reponse = await action();
    showSuccess(`${reponse.ajoutees} ligne(s) ajoutée(s).`, 'Prévisionnel mis à jour');
  } catch (exception) {
    // Toast contextuel (services appelés avec showToast = false) ; couvre aussi les erreurs de lecture du CSV.
    showDanger(messageErreur(exception));
  } finally {
    enregistrement.value = false;
  }
};

const importer = () => executer(async () => {
  const lignes = await lireCsvPrevisionnel(fichier.value);
  const resultat = await importerPrevisionnelService(semestre.value.id, lignes, false);
  fichier.value = null;
  if (fichierInput.value) fichierInput.value.value = '';
  return resultat;
});
const copier = () => executer(() => copierPrevisionnelService(semestre.value.id, source.value.id, false));

const telechargerModele = () => {
  const url = URL.createObjectURL(new Blob(['\ufeff', colonnesPrevisionnel.join(';'), '\r\n'], { type: 'text/csv;charset=utf-8' }));
  const lien = document.createElement('a');
  lien.href = url;
  lien.download = 'modele-import-previsionnel.csv';
  lien.click();
  setTimeout(() => URL.revokeObjectURL(url), 0);
};
</script>

<template>
  <ContexteSelection titre="Semestre de destination" :valeur="semestre?.libelle">
    <div class="flex flex-col gap-2">
      <label for="previ-destination">Semestre</label>
      <Select v-model="semestre" input-id="previ-destination" :options="semestres" option-label="libelle" :loading="chargementSemestres" :disabled="enregistrement" />
    </div>
  </ContexteSelection>
  <ErrorState v-if="erreurSemestres" />
  <ListSkeleton v-else-if="chargementSemestres" />
  <EmptyState v-else-if="!semestre" title="Aucun semestre de destination disponible" />
  <div v-else class="grid gap-4 lg:grid-cols-2">
    <section class="flex flex-col gap-3 rounded-border border border-surface p-4">
      <h3 class="font-semibold">Importer des affectations</h3>
      <p class="text-muted-color">Renseignez l’identifiant du personnel, le code de l’enseignement, les heures totales et le nombre de groupes.</p>
      <Button label="Télécharger le modèle CSV" icon="pi pi-download" outlined class="self-start" @click="telechargerModele" />
      <label for="previ-import">Fichier CSV</label>
      <!-- Exception ValidatedInput : champ fichier natif (CSV) piloté par ref. -->
      <input id="previ-import" ref="fichierInput" type="file" accept=".csv,text/csv" :disabled="enregistrement" @change="fichier = $event.target.files[0] ?? null">
      <Button label="Importer" icon="pi pi-upload" :disabled="!fichier || enregistrement" class="self-start" @click="importer" />
    </section>
    <section class="flex flex-col gap-3 rounded-border border border-surface p-4">
      <h3 class="font-semibold">Copier les affectations d’un semestre</h3>
      <p class="text-muted-color">Choisissez un semestre du même diplôme. La copie associe les enseignements par code et type. Un conflit avec une affectation existante bloque la copie.</p>
      <ErrorState v-if="erreurAnnees || erreurSource" compact :show-navigation="false" message="Impossible de charger les semestres source." />
      <ValidatedInput v-model="ancienneAnnee" name="previ-source-annee" label="Année universitaire source" type="select" :options="annees.map(a => ({ label: a.libelle, value: a }))" :input-attrs="{ loading: chargementAnnees }" :disabled="enregistrement" compact />
      <ValidatedInput v-model="source" name="previ-source-semestre" label="Semestre source" type="select" :options="sources.map(s => ({ label: s.label, value: s }))" :input-attrs="{ loading: chargementSource }" :disabled="!ancienneAnnee || enregistrement" compact />
      <Button label="Copier les affectations" icon="pi pi-copy" :disabled="!source || enregistrement" class="self-start" @click="copier" />
    </section>
  </div>
</template>
