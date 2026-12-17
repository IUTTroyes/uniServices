<script setup>
import { onMounted, ref, computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ErrorState, HeaderComponent, ListSkeleton, ValidatedInput } from '@components'
import { getPersonnelsService } from '@requests'
import { getPlanCoursService, updatePlanCoursService } from '@/service/planCoursService.js'
import { showSuccess, showDanger } from '@helpers/toast'
import PlanCoursShowDialog from '@/components/PlanCours/PlanCoursShowDialog.vue'

const route = useRoute()
const router = useRouter()

const planCoursId = ref(route.params.id)
const isLoading = ref(true)
const hasError = ref(false)
const isSaving = ref(false)
const activeStep = ref(1)

const planCours = ref(null)
const enseignement = ref(null)
const personnels = ref([])
const optionsPersonnels = computed(() => personnels.value.map(p => ({ label: p.displayPr, value: p.id })))

// Form model
const form = ref({
  cmPrevu: null,
  tdPrevu: null,
  tpPrevu: null,
  projetPrevu: null,
  cmRealise: null,
  tdRealise: null,
  tpRealise: null,
  projetRealise: null,
  nbNotes: 2,
  bibliographie: '',
  description: '',
  objectifs: '',
  modalitesEvaluations: '',
  livrables: '',
  miseEnOeuvre: '',
  modaliteEncadrementAutonomie: '',
  saisiePlanCours: '',
  planSuivi: null,
  planSuiviCommentaire: '',
  objectifsAtteints: null,
  objectifsAtteintsCommentaire: '',
  competencesAcquises: null,
  competencesAcquisesCommentaire: '',
  modeEvaluationCommentaire: '',
  commentairesStep1: '',
  commentairesStep2: '',
  commentairesStep3: '',
  responsableId: null,
  intervenantIds: [],
  sequences: []
})

const showPreviewDialog = ref(false)

const loadData = async () => {
  isLoading.value = true
  hasError.value = false
  try {
    const pc = await getPlanCoursService(planCoursId.value)
    planCours.value = pc
    enseignement.value = pc.enseignement

    // Pré-remplir le formulaire
    form.value = {
      cmPrevu: pc.cmPrevu,
      tdPrevu: pc.tdPrevu,
      tpPrevu: pc.tpPrevu,
      projetPrevu: pc.projetPrevu,
      cmRealise: pc.cmRealise,
      tdRealise: pc.tdRealise,
      tpRealise: pc.tpRealise,
      projetRealise: pc.projetRealise,
      nbNotes: pc.nbNotes ?? 2,
      bibliographie: pc.bibliographie || '',
      description: pc.description || '',
      objectifs: pc.objectifs || '',
      modalitesEvaluations: pc.modalitesEvaluations || '',
      livrables: pc.livrables || '',
      miseEnOeuvre: pc.miseEnOeuvre || '',
      modaliteEncadrementAutonomie: pc.modaliteEncadrementAutonomie || '',
      saisiePlanCours: pc.saisiePlanCours || '',
      planSuivi: pc.planSuivi,
      planSuiviCommentaire: pc.planSuiviCommentaire || '',
      objectifsAtteints: pc.objectifsAtteints,
      objectifsAtteintsCommentaire: pc.objectifsAtteintsCommentaire || '',
      competencesAcquises: pc.competencesAcquises,
      competencesAcquisesCommentaire: pc.competencesAcquisesCommentaire || '',
      modeEvaluationCommentaire: pc.modeEvaluationCommentaire || '',
      commentairesStep1: pc.commentairesStep1 || '',
      commentairesStep2: pc.commentairesStep2 || '',
      commentairesStep3: pc.commentairesStep3 || '',
      responsableId: pc.responsable?.id || null,
      intervenantIds: (pc.intervenants || []).map(i => i.id),
      sequences: (pc.planCoursSequences || []).map(s => ({
        id: s.id,
        ordre: s.ordre,
        programme: s.programme || '',
        nbHeures: s.nbHeures || '',
        commentaire: s.commentaire || ''
      }))
    }

    // Charger les personnels pour les intervenants
    try {
      const pers = await getPersonnelsService()
      personnels.value = pers || []
    } catch (e) {
      console.warn('Impossible de charger la liste complète des personnels:', e)
    }
  } catch (error) {
    console.error('Erreur chargement plan cours:', error)
    hasError.value = true
  } finally {
    isLoading.value = false
  }
}

onMounted(async () => {
  await loadData()
})

const isSae = computed(() => {
  return enseignement.value?.type === 'sae'
})

// Séquences management
const addSequence = () => {
  const nextOrder = form.value.sequences.length + 1
  form.value.sequences.push({
    ordre: nextOrder,
    programme: '',
    nbHeures: '2h',
    commentaire: ''
  })
}

const removeSequence = (index) => {
  form.value.sequences.splice(index, 1)
  // Réordonner
  form.value.sequences.forEach((s, i) => {
    s.ordre = i + 1
  })
}

const savePlan = async (etat = 'EN_COURS', redirect = false) => {
  isSaving.value = true
  try {
    const payload = {
      cmPrevu: form.value.cmPrevu !== null ? Number(form.value.cmPrevu) : null,
      tdPrevu: form.value.tdPrevu !== null ? Number(form.value.tdPrevu) : null,
      tpPrevu: form.value.tpPrevu !== null ? Number(form.value.tpPrevu) : null,
      projetPrevu: form.value.projetPrevu !== null ? Number(form.value.projetPrevu) : null,
      cmRealise: form.value.cmRealise !== null ? Number(form.value.cmRealise) : null,
      tdRealise: form.value.tdRealise !== null ? Number(form.value.tdRealise) : null,
      tpRealise: form.value.tpRealise !== null ? Number(form.value.tpRealise) : null,
      projetRealise: form.value.projetRealise !== null ? Number(form.value.projetRealise) : null,
      nbNotes: Number(form.value.nbNotes) || 2,
      bibliographie: form.value.bibliographie,
      description: form.value.description,
      objectifs: form.value.objectifs,
      modalitesEvaluations: form.value.modalitesEvaluations,
      livrables: form.value.livrables,
      miseEnOeuvre: form.value.miseEnOeuvre,
      modaliteEncadrementAutonomie: form.value.modaliteEncadrementAutonomie,
      saisiePlanCours: form.value.saisiePlanCours,
      planSuivi: form.value.planSuivi,
      planSuiviCommentaire: form.value.planSuiviCommentaire,
      objectifsAtteints: form.value.objectifsAtteints,
      objectifsAtteintsCommentaire: form.value.objectifsAtteintsCommentaire,
      competencesAcquises: form.value.competencesAcquises,
      competencesAcquisesCommentaire: form.value.competencesAcquisesCommentaire,
      modeEvaluationCommentaire: form.value.modeEvaluationCommentaire,
      commentairesStep1: form.value.commentairesStep1,
      commentairesStep2: form.value.commentairesStep2,
      commentairesStep3: form.value.commentairesStep3,
      etatPlanCours: etat,
      planCoursSequences: form.value.sequences.map((s, idx) => ({
        ordre: idx + 1,
        programme: s.programme || `Séance ${idx + 1}`,
        nbHeures: s.nbHeures,
        commentaire: s.commentaire
      }))
    }

    if (form.value.responsableId) {
      payload.responsable = `/api/personnels/${form.value.responsableId}`
    }
    if (form.value.intervenantIds && form.value.intervenantIds.length > 0) {
      payload.intervenants = form.value.intervenantIds.map(id => `/api/personnels/${id}`)
    }

    const updated = await updatePlanCoursService(planCoursId.value, payload, '', false)
    planCours.value = updated
    showSuccess(etat === 'COMPLET' ? 'Plan de cours validé et transmis avec succès !' : 'Plan de cours enregistré.')

    if (redirect) {
      router.push('/intranet/pedagogie?tab=plans')
    }
  } catch (error) {
    console.error('Erreur sauvegarde:', error)
    showDanger('Erreur lors de la sauvegarde du plan de cours.')
  } finally {
    isSaving.value = false
  }
}
</script>

<template>
  <div>
    <HeaderComponent
      icon="pi pi-pencil"
      :titre="`Plan de cours - ${enseignement?.codeEnseignement || ''} ${enseignement?.libelle || ''}`"
      description="Renseignez le contenu pédagogique, les volumes horaires et le bilan du cours."
    />

    <!-- Loader -->
    <ErrorState v-if="hasError" />
    <ListSkeleton v-else-if="isLoading" />

    <div v-else class="flex flex-col gap-6">
      <!-- Barre d'état & retour -->
      <div class="card p-4 rounded-xl border border-surface-200 dark:border-surface-700 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
          <Button icon="pi pi-arrow-left" severity="secondary" text @click="router.push('/intranet/pedagogie?tab=plans')" />
          <div>
            <h3 class="text-base font-bold text-surface-900 dark:text-surface-0">{{ enseignement?.libelle }}</h3>
            <span class="text-xs text-muted-color">Code : <strong>{{ enseignement?.codeEnseignement }}</strong></span>
          </div>
        </div>

        <div class="flex items-center gap-2">
          <Button
            label="Aperçu"
            icon="pi pi-eye"
            severity="secondary"
            outlined
            @click="showPreviewDialog = true"
          />
          <Button
            label="Enregistrer le brouillon"
            icon="pi pi-save"
            severity="secondary"
            :loading="isSaving"
            @click="savePlan('EN_COURS', false)"
          />
          <Button
            label="Valider et transmettre"
            icon="pi pi-check"
            severity="success"
            :loading="isSaving"
            @click="savePlan('COMPLET', true)"
          />
        </div>
      </div>

      <!-- Navigation par étapes -->
      <div class="card p-2 rounded-xl border border-surface-200 dark:border-surface-700">
        <div class="grid grid-cols-3 gap-2 text-center">
          <button
            type="button"
            class="p-3 rounded-lg text-sm font-semibold transition-all flex items-center justify-center gap-2"
            :class="activeStep === 1 ? 'bg-primary text-primary-contrast shadow' : 'text-muted-color hover:bg-surface-100 dark:hover:bg-surface-800'"
            @click="activeStep = 1"
          >
            <span class="w-6 h-6 rounded-full border flex items-center justify-center text-xs font-bold" :class="activeStep === 1 ? 'border-white' : 'border-current'">1</span>
            <span>Paramètres pédagogiques</span>
          </button>

          <button
            type="button"
            class="p-3 rounded-lg text-sm font-semibold transition-all flex items-center justify-center gap-2"
            :class="activeStep === 2 ? 'bg-primary text-primary-contrast shadow' : 'text-muted-color hover:bg-surface-100 dark:hover:bg-surface-800'"
            @click="activeStep = 2"
          >
            <span class="w-6 h-6 rounded-full border flex items-center justify-center text-xs font-bold" :class="activeStep === 2 ? 'border-white' : 'border-current'">2</span>
            <span>Déroulé & Séquences</span>
          </button>

          <button
            type="button"
            class="p-3 rounded-lg text-sm font-semibold transition-all flex items-center justify-center gap-2"
            :class="activeStep === 3 ? 'bg-primary text-primary-contrast shadow' : 'text-muted-color hover:bg-surface-100 dark:hover:bg-surface-800'"
            @click="activeStep = 3"
          >
            <span class="w-6 h-6 rounded-full border flex items-center justify-center text-xs font-bold" :class="activeStep === 3 ? 'border-white' : 'border-current'">3</span>
            <span>Bilan & Réalisé</span>
          </button>
        </div>
      </div>

      <!-- CONTENU ÉTAPE 1 -->
      <div v-show="activeStep === 1" class="flex flex-col gap-6">
        <!-- Volumes horaires prévus -->
        <div class="card p-5 rounded-2xl border border-surface-200 dark:border-surface-700">
          <h3 class="text-base font-bold mb-4 flex items-center gap-2">
            <i class="pi pi-clock text-primary" /> Volumes horaires prévus
          </h3>
          <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
            <div>
              <ValidatedInput v-model="form.cmPrevu" name="plan-cours-cm-prevu" label="CM prévus (heures)" type="number" :min="0" :max="200" :minfractiondigits="0" :maxfractiondigits="1" placeholder="0" compact />
            </div>
            <div>
              <ValidatedInput v-model="form.tdPrevu" name="plan-cours-td-prevu" label="TD prévus (heures)" type="number" :min="0" :max="200" :minfractiondigits="0" :maxfractiondigits="1" placeholder="0" compact />
            </div>
            <div>
              <ValidatedInput v-model="form.tpPrevu" name="plan-cours-tp-prevu" label="TP prévus (heures)" type="number" :min="0" :max="200" :minfractiondigits="0" :maxfractiondigits="1" placeholder="0" compact />
            </div>
            <div>
              <ValidatedInput v-model="form.projetPrevu" name="plan-cours-projet-prevu" label="Projet / SAÉ prévu (heures)" type="number" :min="0" :max="200" :minfractiondigits="0" :maxfractiondigits="1" placeholder="0" compact />
            </div>
          </div>
        </div>

        <!-- Équipe et évaluations -->
        <div class="card p-5 rounded-2xl border border-surface-200 dark:border-surface-700">
          <h3 class="text-base font-bold mb-4 flex items-center gap-2">
            <i class="pi pi-users text-primary" /> Équipe pédagogique & Évaluations
          </h3>
          <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div>
              <ValidatedInput
                v-model="form.responsableId"
                name="plan-cours-responsable"
                label="Responsable / Auteur"
                type="select"
                :options="optionsPersonnels"
                placeholder="Sélectionner le responsable"
                filter
                compact
              />
            </div>
            <div>
              <ValidatedInput
                v-model="form.intervenantIds"
                name="plan-cours-intervenants"
                label="Co-intervenants"
                type="multiselect"
                :options="optionsPersonnels"
                placeholder="Sélectionner les intervenants"
                filter
                display="chip"
                compact
              />
            </div>
            <div>
              <ValidatedInput v-model="form.nbNotes" name="plan-cours-nb-notes" label="Nombre d'évaluations prévues" type="number" :min="1" :max="10" compact />
            </div>
          </div>
        </div>

        <!-- Description & Objectifs -->
        <div class="card p-5 rounded-2xl border border-surface-200 dark:border-surface-700 flex flex-col gap-4">
          <h3 class="text-base font-bold flex items-center gap-2">
            <i class="pi pi-align-left text-primary" /> Contenu pédagogique
          </h3>
          <div>
            <ValidatedInput v-model="form.objectifs" name="plan-cours-objectifs" label="Objectifs d'apprentissage" type="textarea" :rows="3" placeholder="Objectifs pédagogiques poursuivis..." :input-attrs="{ autoResize: true }" compact />
          </div>
          <div>
            <ValidatedInput v-model="form.description" name="plan-cours-description" label="Description générale du module" type="textarea" :rows="3" placeholder="Description générale..." :input-attrs="{ autoResize: true }" compact />
          </div>
          <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
              <ValidatedInput v-model="form.modalitesEvaluations" name="plan-cours-modalites-evaluations" label="Modalités d'évaluation prévues" type="textarea" :rows="3" placeholder="Ex: 1 DS écrit coefficient 60%, 1 TP noté coefficient 40%..." :input-attrs="{ autoResize: true }" compact />
            </div>
            <div>
              <ValidatedInput v-model="form.bibliographie" name="plan-cours-bibliographie" label="Bibliographie / Sitographie" type="textarea" :rows="3" placeholder="Ouvrages, sites de référence recommandés..." :input-attrs="{ autoResize: true }" compact />
            </div>
          </div>

          <!-- Spécifique SAÉ si applicable -->
          <div v-if="isSae" class="pt-4 border-t border-surface-100 dark:border-surface-800 flex flex-col gap-4">
            <Tag value="Spécifique SAÉ" severity="warn" class="w-fit" />
            <div>
              <ValidatedInput v-model="form.livrables" name="plan-cours-livrables" label="Livrables attendus" type="textarea" :rows="2" placeholder="Rapports, code source, soutenance..." compact />
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div>
                <ValidatedInput v-model="form.miseEnOeuvre" name="plan-cours-mise-en-oeuvre" label="Mise en œuvre" type="textarea" :rows="2" placeholder="Modalités de mise en œuvre..." compact />
              </div>
              <div>
                <ValidatedInput v-model="form.modaliteEncadrementAutonomie" name="plan-cours-modalite-encadrement-autonomie" label="Modalités d'encadrement & autonomie" type="textarea" :rows="2" placeholder="Temps encadré vs autonomie..." compact />
              </div>
            </div>
          </div>

          <div>
            <ValidatedInput v-model="form.commentairesStep1" name="plan-cours-commentaires-step1" label="Commentaires libres (Étape 1)" type="textarea" :rows="2" placeholder="Commentaires éventuels sur les prévisions..." compact />
          </div>
        </div>

        <div class="flex justify-end gap-2">
          <Button label="Passer à l'étape 2 : Séquences" icon="pi pi-arrow-right" iconPos="right" @click="activeStep = 2" />
        </div>
      </div>

      <!-- CONTENU ÉTAPE 2 : SÉQUENCES -->
      <div v-show="activeStep === 2" class="flex flex-col gap-6">
        <div class="card p-5 rounded-2xl border border-surface-200 dark:border-surface-700">
          <div class="flex flex-wrap items-center justify-between gap-4 mb-4">
            <div>
              <h3 class="text-base font-bold flex items-center gap-2">
                <i class="pi pi-list text-primary" /> Déroulé des séances d'apprentissage
              </h3>
              <p class="text-xs text-muted-color mt-0.5">
                Découpez votre enseignement en séances ordonnées (CM, TD, TP ou étapes de projet).
              </p>
            </div>
            <Button label="Ajouter une séance" icon="pi pi-plus" size="small" @click="addSequence" />
          </div>

          <!-- Tableau dynamique des séquences -->
          <div v-if="form.sequences.length > 0" class="flex flex-col gap-3">
            <div
              v-for="(seq, index) in form.sequences"
              :key="index"
              class="p-4 rounded-xl bg-surface-50 dark:bg-surface-800/60 border border-surface-200 dark:border-surface-700 flex flex-col md:flex-row items-start md:items-center gap-3"
            >
              <div class="w-10 h-10 rounded-lg bg-surface-200 dark:bg-surface-700 flex items-center justify-center font-bold text-sm">
                {{ index + 1 }}
              </div>

              <div class="flex-1 w-full">
                <ValidatedInput v-model="seq.programme" :name="`sequence-programme-${index}`" label="Programme / Contenu de la séance" placeholder="Ex: Introduction aux composants Vue.js, TP mise en place..." compact />
              </div>

              <div class="w-full md:w-32">
                <ValidatedInput v-model="seq.nbHeures" :name="`sequence-nb-heures-${index}`" label="Durée" placeholder="Ex: 2h, 4h" compact />
              </div>

              <div class="flex-1 w-full">
                <ValidatedInput v-model="seq.commentaire" :name="`sequence-commentaire-${index}`" label="Commentaires" placeholder="Supports, matériel nécessaire..." compact />
              </div>

              <Button icon="pi pi-trash" severity="danger" text @click="removeSequence(index)" title="Supprimer cette séance" class="mt-4 md:mt-0" />
            </div>
          </div>

          <div v-else class="p-8 text-center bg-surface-50 dark:bg-surface-800/40 rounded-xl border border-dashed border-surface-300 dark:border-surface-700">
            <p class="text-sm text-muted-color mb-3">Aucune séance détaillée pour le moment.</p>
            <Button label="Ajouter la première séance" icon="pi pi-plus" size="small" @click="addSequence" />
          </div>
        </div>

        <!-- Saisie libre alternative -->
        <div class="card p-5 rounded-2xl border border-surface-200 dark:border-surface-700">
          <h3 class="text-base font-bold mb-2 flex items-center gap-2">
            <i class="pi pi-file-edit text-primary" /> Saisie libre alternative du plan de cours
          </h3>
          <p class="text-xs text-muted-color mb-3">
            Si vous préférez rédiger votre plan de cours sous forme d'un texte continu ou d'un descriptif libre :
          </p>
          <ValidatedInput v-model="form.saisiePlanCours" name="plan-cours-saisie-plan-cours" type="textarea" :rows="6" placeholder="Rédigez ici le déroulé global de votre cours..." :input-attrs="{ autoResize: true, 'aria-label': 'Rédigez ici le déroulé global de votre cours' }" compact />

          <div class="mt-4">
            <ValidatedInput v-model="form.commentairesStep2" name="plan-cours-commentaires-step2" label="Commentaires libres (Étape 2)" type="textarea" :rows="2" placeholder="Remarques sur le déroulement..." compact />
          </div>
        </div>

        <div class="flex justify-between">
          <Button label="Étape précédente" icon="pi pi-arrow-left" severity="secondary" @click="activeStep = 1" />
          <Button label="Passer à l'étape 3 : Bilan" icon="pi pi-arrow-right" iconPos="right" @click="activeStep = 3" />
        </div>
      </div>

      <!-- CONTENU ÉTAPE 3 : BILAN -->
      <div v-show="activeStep === 3" class="flex flex-col gap-6">
        <!-- Heures réalisées -->
        <div class="card p-5 rounded-2xl border border-surface-200 dark:border-surface-700">
          <h3 class="text-base font-bold mb-4 flex items-center gap-2">
            <i class="pi pi-chart-pie text-primary" /> Volumes horaires réellement réalisés
          </h3>
          <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
            <div>
              <ValidatedInput v-model="form.cmRealise" name="plan-cours-cm-realise" label="CM réalisés (heures)" type="number" :min="0" :max="200" :minfractiondigits="0" :maxfractiondigits="1" placeholder="0" compact />
            </div>
            <div>
              <ValidatedInput v-model="form.tdRealise" name="plan-cours-td-realise" label="TD réalisés (heures)" type="number" :min="0" :max="200" :minfractiondigits="0" :maxfractiondigits="1" placeholder="0" compact />
            </div>
            <div>
              <ValidatedInput v-model="form.tpRealise" name="plan-cours-tp-realise" label="TP réalisés (heures)" type="number" :min="0" :max="200" :minfractiondigits="0" :maxfractiondigits="1" placeholder="0" compact />
            </div>
            <div>
              <ValidatedInput v-model="form.projetRealise" name="plan-cours-projet-realise" label="Projet réalisé (heures)" type="number" :min="0" :max="200" :minfractiondigits="0" :maxfractiondigits="1" placeholder="0" compact />
            </div>
          </div>
        </div>

        <!-- Bilan qualitatif -->
        <div class="card p-5 rounded-2xl border border-surface-200 dark:border-surface-700 flex flex-col gap-6">
          <h3 class="text-base font-bold flex items-center gap-2">
            <i class="pi pi-check-circle text-primary" /> Bilan pédagogique et qualitatif
          </h3>

          <!-- Plan suivi -->
          <div class="p-4 rounded-xl bg-surface-50 dark:bg-surface-800/50 border border-surface-200 dark:border-surface-700 flex flex-col gap-3">
            <div class="flex items-center justify-between">
              <span class="font-semibold text-sm">Le plan de cours a-t-il été suivi comme prévu ?</span>
              <!-- Exception ValidatedInput : SelectButton Oui/Non (bouton segmenté), non couvert par ValidatedInput. -->
              <SelectButton
                v-model="form.planSuivi"
                :options="[{ label: 'Oui', value: true }, { label: 'Non', value: false }]"
                optionLabel="label"
                optionValue="value"
              />
            </div>
            <ValidatedInput v-model="form.planSuiviCommentaire" name="plan-cours-plan-suivi-commentaire" type="textarea" :rows="2" placeholder="Commentaire libre sur le suivi du plan de cours..." :input-attrs="{ 'aria-label': 'Commentaire libre sur le suivi du plan de cours' }" compact />
          </div>

          <!-- Objectifs atteints -->
          <div class="p-4 rounded-xl bg-surface-50 dark:bg-surface-800/50 border border-surface-200 dark:border-surface-700 flex flex-col gap-3">
            <div class="flex items-center justify-between">
              <span class="font-semibold text-sm">Les objectifs pédagogiques ont-ils été atteints ?</span>
              <SelectButton
                v-model="form.objectifsAtteints"
                :options="[{ label: 'Oui', value: true }, { label: 'Non', value: false }]"
                optionLabel="label"
                optionValue="value"
              />
            </div>
            <ValidatedInput v-model="form.objectifsAtteintsCommentaire" name="plan-cours-objectifs-atteints-commentaire" type="textarea" :rows="2" placeholder="Commentaire libre sur les objectifs atteints..." :input-attrs="{ 'aria-label': 'Commentaire libre sur les objectifs atteints' }" compact />
          </div>

          <!-- Compétences acquises -->
          <div class="p-4 rounded-xl bg-surface-50 dark:bg-surface-800/50 border border-surface-200 dark:border-surface-700 flex flex-col gap-3">
            <div class="flex items-center justify-between">
              <span class="font-semibold text-sm">Les compétences ciblées sont-elles acquises ?</span>
              <SelectButton
                v-model="form.competencesAcquises"
                :options="[{ label: 'Oui', value: true }, { label: 'Non', value: false }]"
                optionLabel="label"
                optionValue="value"
              />
            </div>
            <ValidatedInput v-model="form.competencesAcquisesCommentaire" name="plan-cours-competences-acquises-commentaire" type="textarea" :rows="2" placeholder="Commentaire libre sur les compétences acquises..." :input-attrs="{ 'aria-label': 'Commentaire libre sur les compétences acquises' }" compact />
          </div>

          <div>
            <ValidatedInput v-model="form.modeEvaluationCommentaire" name="plan-cours-mode-evaluation-commentaire" label="Commentaire sur les modalités d'évaluation réelles" type="textarea" :rows="2" placeholder="Commentaires sur les devoirs surveillés, projets, coefficients réels..." compact />
          </div>

          <div>
            <ValidatedInput v-model="form.commentairesStep3" name="plan-cours-commentaires-step3" label="Commentaires libres (Étape 3)" type="textarea" :rows="2" placeholder="Conclusion générale ou pistes d'amélioration..." compact />
          </div>
        </div>

        <div class="flex justify-between items-center">
          <Button label="Étape précédente" icon="pi pi-arrow-left" severity="secondary" @click="activeStep = 2" />
          <div class="flex gap-2">
            <Button
              label="Enregistrer le brouillon"
              icon="pi pi-save"
              severity="secondary"
              :loading="isSaving"
              @click="savePlan('EN_COURS', false)"
            />
            <Button
              label="Valider et transmettre"
              icon="pi pi-check"
              severity="success"
              :loading="isSaving"
              @click="savePlan('COMPLET', true)"
            />
          </div>
        </div>
      </div>
    </div>

    <!-- Dialog d'aperçu -->
    <PlanCoursShowDialog
      v-model:visible="showPreviewDialog"
      :planCours="planCours"
      :enseignement="enseignement"
      @edit="showPreviewDialog = false"
    />
  </div>
</template>
