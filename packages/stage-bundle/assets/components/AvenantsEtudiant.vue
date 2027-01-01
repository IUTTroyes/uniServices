<script setup>
/**
 * Avenants d'un dossier de stage, côté étudiant : liste (en attente / validé) et demande d'un nouvel avenant.
 * Une demande n'est possible que pour une convention signée (avant, l'étudiant modifie directement sa demande).
 */
import { computed, ref, watch } from 'vue';
import { useToast } from 'primevue/usetoast';
import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import Tag from 'primevue/tag';
import { EmptyState, ValidatedInput, validationRules } from '@components';
import { createStageAvenantService } from '@/service/stage_service';
import { messageErreurApi } from '@/utils/erreurApi';
import { dateFr } from '@/utils/stage';
import { useTauxGratification } from '../composables/useTauxGratification';

const props = defineProps({
  stage: { type: Object, required: true } // { id, etatStage, avenants: [...] } (réponse de l'API)
});
const emit = defineEmits(['cree']);
const toast = useToast();
const { taux: tauxMinimal } = useTauxGratification();

const TYPES = [
  { value: 'DATES', label: 'Dates du stage' },
  { value: 'HORAIRES', label: 'Durée hebdomadaire' },
  { value: 'GRATIFICATION', label: 'Gratification' },
  { value: 'TUTEUR', label: 'Tuteur en entreprise' },
  { value: 'AUTRE', label: 'Autre modification' }
];
const libelleType = (type) => TYPES.find(t => t.value === type)?.label || type;

const peutDemander = computed(() => props.stage?.etatStage === 'ETAT_STAGE_CONVENTION_RECUE');
const avenants = computed(() => [...(props.stage?.avenants || [])]
  .sort((a, b) => new Date(b.dateCreation) - new Date(a.dateCreation)));
const enAttente = computed(() => avenants.value.some(a => !a.valide));

const formulaireVide = () => ({
  libelle: '',
  typeModification: 'DATES',
  texte: '',
  newDateDebut: '',
  newDateFin: '',
  newDureeHebdomadaire: null,
  newGratificationMontant: null,
  tuteur: { civilite: 'M', prenom: '', nom: '', fonction: '', email: '', telephone: '' }
});
const visible = ref(false);
const envoi = ref(false);
const form = ref(formulaireVide());

const formErrors = ref({});
const handleValidation = (champ, resultat) => {
  formErrors.value = { ...formErrors.value, [champ]: resultat.isValid ? null : resultat.errorMessage };
};
const formValid = computed(() => Object.values(formErrors.value).every(erreur => erreur === null));
// Le champ e-mail du tuteur n'existe que pour le type TUTEUR : son erreur ne doit pas bloquer les autres types.
watch(() => form.value.typeModification, (type) => {
  if (type !== 'TUTEUR') formErrors.value = { ...formErrors.value, 'avenant-tuteur-email': null };
});

const ouvrir = () => {
  form.value = formulaireVide();
  formErrors.value = {};
  visible.value = true;
};

const envoyer = async () => {
  const f = form.value;
  const payload = {
    stageEtudiant: `/api/stage_etudiants/${props.stage.id}`,
    libelle: f.libelle.trim(),
    typeModification: f.typeModification,
    texte: f.texte.trim()
  };
  if (f.typeModification === 'DATES') {
    payload.newDateDebut = f.newDateDebut || null;
    payload.newDateFin = f.newDateFin || null;
  } else if (f.typeModification === 'HORAIRES') {
    payload.newDureeHebdomadaire = f.newDureeHebdomadaire !== null ? Number(f.newDureeHebdomadaire) : null;
  } else if (f.typeModification === 'GRATIFICATION') {
    payload.newGratificationMontant = f.newGratificationMontant !== null ? Number(f.newGratificationMontant) : null;
  } else if (f.typeModification === 'TUTEUR' && f.tuteur.nom.trim()) {
    payload.newTuteur = { ...f.tuteur };
  }

  envoi.value = true;
  try {
    await createStageAvenantService(payload, false);
    toast.add({ severity: 'success', summary: 'Demande envoyée', detail: 'Votre demande d\'avenant est transmise au responsable des stages.', life: 4000 });
    visible.value = false;
    emit('cree');
  } catch (error) {
    toast.add({ severity: 'error', summary: 'Demande non envoyée', detail: messageErreurApi(error, 'Impossible d\'envoyer la demande d\'avenant.'), life: 6000 });
  } finally {
    envoi.value = false;
  }
};
</script>

<template>
  <div v-if="peutDemander || avenants.length > 0" class="mt-4 pt-4 border-t border-slate-100 dark:border-slate-700/50 space-y-3">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <h4 class="text-sm font-bold text-slate-800 dark:text-white">Avenants à la convention</h4>
      <Button v-if="peutDemander" label="Demander un avenant" icon="pi pi-file-edit" size="small" :disabled="enAttente"
        v-tooltip.top="enAttente ? 'Une demande est déjà en attente de validation' : null" @click="ouvrir" />
    </div>

    <ul v-if="avenants.length > 0" class="divide-y divide-slate-100 dark:divide-slate-800 text-sm">
      <li v-for="a in avenants" :key="a.id" class="py-2 flex flex-wrap items-center justify-between gap-2">
        <div class="min-w-0">
          <span class="font-semibold text-slate-800 dark:text-slate-200">{{ a.libelle }}</span>
          <span class="text-slate-500 dark:text-slate-400"> — {{ libelleType(a.typeModification) }}, demandé le {{ dateFr(a.dateCreation) }}</span>
        </div>
        <Tag v-if="a.valide" severity="success" :value="`Validé le ${dateFr(a.dateValidation)}`" />
        <Tag v-else severity="warn" value="En attente de validation" />
      </li>
    </ul>
    <EmptyState v-else compact title="Aucun avenant" description="Votre convention n'a fait l'objet d'aucun avenant." icon="pi pi-file" />

    <Dialog v-model:visible="visible" modal header="Demander un avenant" :style="{ width: '36rem' }" :breakpoints="{ '640px': '95vw' }">
      <form class="q-form" @submit.prevent="envoyer">
        <div>
          <ValidatedInput v-model="form.libelle" name="avenant-libelle" label="Objet" placeholder="Ex. : prolongation de deux semaines" :input-attrs="{ 'maxlength': '150' }" :rules="[validationRules.required, validationRules.maxLength(150)]" @validation="r => handleValidation('avenant-libelle', r)" />
        </div>
        <div>
          <ValidatedInput v-model="form.typeModification" name="avenant-type" label="Type de modification" type="select" :options="TYPES" />
        </div>

        <div v-if="form.typeModification === 'DATES'" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <ValidatedInput v-model="form.newDateDebut" name="avenant-debut" label="Nouvelle date de début" type="native-date" />
          </div>
          <div>
            <ValidatedInput v-model="form.newDateFin" name="avenant-fin" label="Nouvelle date de fin" type="native-date" />
          </div>
        </div>
        <div v-else-if="form.typeModification === 'HORAIRES'">
          <ValidatedInput v-model="form.newDureeHebdomadaire" name="avenant-heures" label="Nouvelle durée hebdomadaire (heures)" type="number" :minfractiondigits="0" :maxfractiondigits="1" :min="1" :max="48" />
        </div>
        <div v-else-if="form.typeModification === 'GRATIFICATION'">
          <ValidatedInput v-model="form.newGratificationMontant" name="avenant-gratification" label="Nouvelle gratification (€ / heure)" type="number" :minfractiondigits="0" :maxfractiondigits="2" :min="0" :help-text="`Minimum de l'établissement : ${tauxMinimal} €/h`" />
        </div>
        <div v-else-if="form.typeModification === 'TUTEUR'" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <ValidatedInput v-model="form.tuteur.prenom" name="avenant-tuteur-prenom" label="Prénom" />
          </div>
          <div>
            <ValidatedInput v-model="form.tuteur.nom" name="avenant-tuteur-nom" label="Nom" />
          </div>
          <div>
            <ValidatedInput v-model="form.tuteur.fonction" name="avenant-tuteur-fonction" label="Fonction" />
          </div>
          <div>
            <ValidatedInput v-model="form.tuteur.email" name="avenant-tuteur-email" label="E-mail" type="email" :rules="[validationRules.email]" @validation="r => handleValidation('avenant-tuteur-email', r)" />
          </div>
          <div class="sm:col-span-2">
            <ValidatedInput v-model="form.tuteur.telephone" name="avenant-tuteur-tel" label="Téléphone" :input-attrs="{ type: 'tel' }" />
          </div>
        </div>

        <div>
          <ValidatedInput v-model="form.texte" name="avenant-texte" label="Motif et détail de la demande" type="textarea" :rows="4" :rules="[validationRules.required]" @validation="r => handleValidation('avenant-texte', r)" />
        </div>

        <div class="q-actions">
          <Button type="button" label="Annuler" severity="secondary" text @click="visible = false" />
          <Button type="submit" label="Envoyer la demande" icon="pi pi-send" :loading="envoi" :disabled="!formValid" />
        </div>
      </form>
    </Dialog>
  </div>
</template>
