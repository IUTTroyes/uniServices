<script setup lang="ts">
import { EmptyState, ErrorState, HeaderComponent, ListSkeleton, ValidatedInput } from '@components';
import { showDanger } from '@helpers/toast.js';
import { ref, computed, nextTick, onMounted, onUnmounted } from 'vue';
import { useRoute } from 'vue-router';
import {
  ExclamationTriangleIcon,
  CheckCircleIcon,
  ClockIcon,
  CheckIcon,
  ChevronLeftIcon,
  ChevronRightIcon,
  Bars3Icon
} from '@heroicons/vue/24/outline';
import { VueDraggableNext as draggable } from 'vue-draggable-next';
import Slider from 'primevue/slider';
import { useSurveyStore } from '@/stores/survey';
import { useResponseStore } from '@/stores/responses';
import PagePublique from '@/components/Public/PagePublique.vue';
import type { Survey, Question } from '@/types/survey';
import { formatDuration } from '@/utils/date';
import { 
  getInvitationService, 
  getInvitationSectionService, 
  saveInvitationAnswersService, 
  submitInvitationService 
} from '@/service/questionnaire_service';

const route = useRoute();
/** Ouverte par le lien reçu (sans menu) : identité de l'établissement et pied de page. */
const estPublique = !!route.meta.public;
const surveyStore = useSurveyStore();
const responseStore = useResponseStore();

const token = route.params.token as string;
/** Enquête tuteur : au sujet de quel étudiant on répond, et retour vers la liste de ses étudiants. */
const sujet = ref<any>(null);
const contact = ref<any>(null);
const pageTuteur = typeof route.query.tuteur === 'string' ? route.query.tuteur : null;
const prerempli = ref(false);
const loading = ref(true);
const hasError = ref(false);
const currentSectionIndex = ref(0);
const answers = ref<Record<string, any>>({});
const errors = ref<Record<string, string>>({});
const rankingItems = ref<Record<string, string[]>>({});
const startTime = ref<Date | null>(null);
const isCompleted = ref(false);
/** Le serveur autorise encore l'enregistrement (questionnaire ouvert ; modification permise après envoi). */
const modifiable = ref(false);

async function modifierMesReponses() {
  isCompleted.value = false;
  currentSectionIndex.value = 0;
  await loadSectionQuestions(0);
}

const survey = ref<Survey | null>(null);

const currentSection = computed(() =>
  survey.value?.sections?.[currentSectionIndex.value] || null
);

const isLastSection = computed(() =>
  survey.value && survey.value.sections ? currentSectionIndex.value === survey.value.sections.length - 1 : false
);

const progress = computed(() => {
  if (!survey.value || !survey.value.sections || survey.value.sections.length === 0) return 0;
  return Math.round(((currentSectionIndex.value + 1) / survey.value.sections.length) * 100);
});

function normalizeString(v: any): string {
  return String(v ?? '').trim().toLowerCase();
}

function evaluateConditionValue(operator: string, value: any, dependentAnswer: any): boolean {
  const normVal = normalizeString(value);
  const normAns = normalizeString(dependentAnswer);

  switch (operator) {
    case 'equals':
      if (Array.isArray(dependentAnswer)) {
        return dependentAnswer.some(item => normalizeString(item) === normVal);
      }
      return normAns === normVal || String(dependentAnswer ?? '') === String(value ?? '');
    case 'not_equals':
      if (Array.isArray(dependentAnswer)) {
        return !dependentAnswer.some(item => normalizeString(item) === normVal);
      }
      return normAns !== normVal && String(dependentAnswer ?? '') !== String(value ?? '');
    case 'contains':
      if (Array.isArray(dependentAnswer)) {
        return dependentAnswer.some(item => normalizeString(item).includes(normVal));
      }
      return normAns.includes(normVal) || String(dependentAnswer || '').includes(String(value));
    case 'not_contains':
      if (Array.isArray(dependentAnswer)) {
        return !dependentAnswer.some(item => normalizeString(item).includes(normVal));
      }
      return !normAns.includes(normVal) && !String(dependentAnswer || '').includes(String(value));
    case 'greater_than':
      return Number(dependentAnswer) > Number(value);
    case 'less_than':
      return Number(dependentAnswer) < Number(value);
    case 'greater_equal':
      return Number(dependentAnswer) >= Number(value);
    case 'less_equal':
      return Number(dependentAnswer) <= Number(value);
    case 'starts_with':
      return normAns.startsWith(normVal);
    case 'ends_with':
      return normAns.endsWith(normVal);
    case 'is_empty':
      return dependentAnswer === undefined || dependentAnswer === null || dependentAnswer === '' || (Array.isArray(dependentAnswer) && dependentAnswer.length === 0);
    case 'is_not_empty':
      return dependentAnswer !== undefined && dependentAnswer !== null && dependentAnswer !== '' && (!Array.isArray(dependentAnswer) || dependentAnswer.length > 0);
    default:
      return normAns === normVal;
  }
}

function getAnswerForQuestion(questionId: any): any {
  if (questionId === undefined || questionId === null) return undefined;
  if (answers.value[questionId] !== undefined) return answers.value[questionId];

  const allSurveyQuestions = (survey.value?.sections || []).flatMap(s => s.questions || []);
  const qObj = allSurveyQuestions.find((q: any) =>
    String(q.id) === String(questionId) ||
    String(q.uuid) === String(questionId) ||
    String(q.questionId) === String(questionId)
  );

  if (qObj) {
    if (qObj.id !== undefined && answers.value[qObj.id] !== undefined) return answers.value[qObj.id];
    if (qObj.uuid && answers.value[qObj.uuid] !== undefined) return answers.value[qObj.uuid];
    if (qObj.questionId !== undefined && answers.value[qObj.questionId] !== undefined) return answers.value[qObj.questionId];
  }
  return undefined;
}

function evaluateRule(rule: any): boolean {
  const conditions = rule.conditions && rule.conditions.length > 0
    ? rule.conditions
    : [{ dependsOn: rule.dependsOn, operator: rule.operator, value: rule.value }];

  const op = rule.logicalOperator || 'AND';

  if (op === 'OR') {
    return conditions.some((c: any) => {
      const dependentAnswer = getAnswerForQuestion(c.dependsOn ?? c.dependsOnQuestionId);
      return evaluateConditionValue(c.operator, c.value, dependentAnswer);
    });
  } else {
    return conditions.every((c: any) => {
      const dependentAnswer = getAnswerForQuestion(c.dependsOn ?? c.dependsOnQuestionId);
      return evaluateConditionValue(c.operator, c.value, dependentAnswer);
    });
  }
}

const visibleQuestions = computed(() => {
  if (!currentSection.value || !currentSection.value.questions) return [];

  // Gather all questions across all sections in the survey
  const allSurveyQuestions = (survey.value?.sections || []).flatMap(s => s.questions || []);

  return currentSection.value.questions.filter((question: any) => {
    const qId = question.id || question.questionId || question.uuid;

    // Find all rules across the survey targeting this question
    const applicableRules: any[] = [];

    // 1. DTO Visibility
    if (question.visibility && (question.visibility.dependsOnQuestionId || (question.visibility.conditions && question.visibility.conditions.length > 0))) {
      applicableRules.push({
        dependsOn: question.visibility.dependsOnQuestionId,
        operator: question.visibility.operator,
        value: question.visibility.value,
        logicalOperator: question.visibility.logicalOperator || 'AND',
        conditions: question.visibility.conditions || [],
        action: question.visibility.action || 'show',
        type: 'show_hide'
      });
    }

    // 2. Questions with conditionalRules
    allSurveyQuestions.forEach((sq: any) => {
      if (sq.conditionalRules && Array.isArray(sq.conditionalRules)) {
        sq.conditionalRules.forEach((r: any) => {
          const isTargeted = (r.targetQuestionIds && Array.isArray(r.targetQuestionIds) && r.targetQuestionIds.length > 0)
            ? r.targetQuestionIds.some((tid: any) => String(tid) === String(qId) || (question.uuid && String(tid) === String(question.uuid)))
            : (String(r.dependsOn) !== String(qId) && (question.uuid ? String(r.dependsOn) !== String(question.uuid) : true) && (String(sq.id) === String(qId) || (question.uuid && String(sq.uuid) === String(question.uuid))));

          if (isTargeted) {
            applicableRules.push({
              dependsOn: r.dependsOn,
              operator: r.operator,
              value: r.value,
              logicalOperator: r.logicalOperator || 'AND',
              conditions: r.conditions || [],
              action: r.action || 'show',
              type: r.type || 'show_hide'
            });
          }
        });
      }
    });

    if (applicableRules.length === 0) return true;

    // Check applicable rules
    return applicableRules.some(rule => {
      const conditionMet = evaluateRule(rule);
      const { action, type } = rule;

      // Apply the action based on rule type
      if (type === 'show_hide' || !type) {
        if (action === 'show') {
          return conditionMet; // Show if condition is met
        } else if (action === 'hide') {
          return !conditionMet; // Hide if condition is met (so show if NOT met)
        }
      }

      return true;
    });
  });
});

// Computed property to check if survey should end early
const shouldEndSurvey = computed(() => {
  if (!currentSection.value) return false;

  // Check all questions in current section for end_survey rules
  return currentSection.value.questions.some(question => {
    if (!question.conditionalRules) return false;

    return question.conditionalRules.some(rule => {
      if (rule.type !== 'end_survey') return false;
      return evaluateRule(rule);
    });
  });
});

// Computed property to get target section for jump rules
const jumpTargetSection = computed(() => {
  if (!currentSection.value) return null;

  for (const question of currentSection.value.questions) {
    if (!question.conditionalRules) continue;

    for (const rule of question.conditionalRules) {
      if (rule.type !== 'jump_section') continue;

      const conditionMet = evaluateRule(rule);

      if (conditionMet && rule.targetSectionId) {
        const targetIndex = survey.value?.sections?.findIndex(s => s.id === rule.targetSectionId);
        return targetIndex !== undefined && targetIndex !== -1 ? targetIndex : null;
      }
    }
  }

  return null;
});

const timeSpent = computed(() => {
  if (!startTime.value) return 0;
  return Date.now() - startTime.value.getTime();
});

function getSectionQuestionNumber(questionIndex: number): number {
  if (!survey.value || !survey.value.sections) return questionIndex + 1;

  let totalQuestions = 0;
  for (let i = 0; i < currentSectionIndex.value; i++) {
    const section = survey.value.sections[i];
    if (section && section.questions) {
      totalQuestions += section.questions.length;
    }
  }

  return totalQuestions + questionIndex + 1;
}

// Sauvegarde automatique : différée (pas une requête par frappe) et sérialisée (les envois partent dans l'ordre,
// la dernière saisie l'emporte toujours).
const DELAI_SAUVEGARDE = 800;
let minuteurSauvegarde: ReturnType<typeof setTimeout> | null = null;
let fileSauvegarde: Promise<void> = Promise.resolve();
const modificationsEnAttente = ref(false);

function planifierSauvegarde() {
  if (!survey.value?.settings.autoSave) return;
  modificationsEnAttente.value = true;
  if (minuteurSauvegarde) clearTimeout(minuteurSauvegarde);
  minuteurSauvegarde = setTimeout(() => { minuteurSauvegarde = null; void sauvegarderMaintenant(); }, DELAI_SAUVEGARDE);
}

/** Enregistre la section courante maintenant (annule l'envoi différé), après les envois déjà partis. */
function sauvegarderMaintenant(): Promise<void> {
  if (minuteurSauvegarde) { clearTimeout(minuteurSauvegarde); minuteurSauvegarde = null; }
  modificationsEnAttente.value = false;
  fileSauvegarde = fileSauvegarde.then(() => saveCurrentSectionProgress());
  return fileSauvegarde;
}

/** Fermeture de l'onglet avec une saisie non envoyée : le navigateur demande confirmation. */
function avantFermeture(event: BeforeUnloadEvent) {
  if (!modificationsEnAttente.value) return;
  event.preventDefault();
  event.returnValue = '';
}

function setAnswer(questionId: string, value: any) {
  answers.value[questionId] = value;
  delete errors.value[questionId];
  planifierSauvegarde();
}

function toggleMultipleChoice(questionId: string, option: string) {
  const currentAnswers = (answers.value[questionId] as string[]) || [];
  const index = currentAnswers.indexOf(option);

  if (index > -1) {
    currentAnswers.splice(index, 1);
  } else {
    currentAnswers.push(option);
  }

  answers.value[questionId] = [...currentAnswers];
  delete errors.value[questionId];
  planifierSauvegarde();
}

function setMatrixAnswer(questionId: string, row: string, value: string) {
  answers.value[questionId] = { ...(answers.value[questionId] || {}), [row]: value };
  delete errors.value[questionId];
  planifierSauvegarde();
}

function updateRanking(questionId: string) {
  answers.value[questionId] = [...(rankingItems.value[questionId] || [])];
  delete errors.value[questionId];
  planifierSauvegarde();
}

/** Classement au clavier : monte (-1) ou descend (+1) un élément. */
function deplacerClassement(questionId: string, index: number, sens: -1 | 1) {
  const liste = [...(rankingItems.value[questionId] || [])];
  const cible = index + sens;
  if (cible < 0 || cible >= liste.length) return;
  [liste[index], liste[cible]] = [liste[cible], liste[index]];
  rankingItems.value[questionId] = liste;
  updateRanking(questionId);
  void nextTick(() => document.getElementById(`classement-${questionId}-${cible}-${sens < 0 ? 'haut' : 'bas'}`)?.focus());
}

/** Valeurs proposées par une échelle (une échelle peut commencer à 0). */
function valeursEchelle(question: Question): number[] {
  const min = Number.isFinite(question.validation?.min) ? Number(question.validation.min) : 1;
  const max = Number.isFinite(question.validation?.max) ? Number(question.validation.max) : 5;
  return max >= min ? Array.from({ length: max - min + 1 }, (_, i) => min + i) : [];
}

/** Au-delà de ce nombre de valeurs (ex. 0 à 100), un curseur remplace les boutons. */
const VALEURS_BOUTONS_MAX = 11;
const echelleEnCurseur = (question: Question): boolean => valeursEchelle(question).length > VALEURS_BOUTONS_MAX;

function validateCurrentSection(): boolean {
  errors.value = {};
  let isValid = true;

  visibleQuestions.value.forEach(question => {
    // Check if question should be required based on conditional rules
    let isRequired = question.required;

    if (question.conditionalRules) {
      question.conditionalRules.forEach(rule => {
        if (rule.type === 'set_required') {
          const conditionMet = evaluateRule(rule);
          if (conditionMet) {
            isRequired = rule.action === 'require';
          }
        }
      });
    }

    // Classement laissé dans l'ordre proposé : cet ordre est la réponse.
    if (question.type === 'ranking' && answers.value[question.id] === undefined && (rankingItems.value[question.id] || []).length) {
      answers.value[question.id] = [...rankingItems.value[question.id]];
    }
    // Grille : une réponse par ligne.
    if (question.type === 'matrix' && isRequired && (question.rows || []).some((r: string) => !answers.value[question.id]?.[r])) {
      errors.value[question.id] = 'Répondez pour chaque ligne';
      isValid = false;
      return;
    }

    if (isRequired) {
      const answer = answers.value[question.id];

      if (answer === undefined || answer === null || answer === '' ||
          (Array.isArray(answer) && answer.length === 0)) {
        errors.value[question.id] = 'Cette question est obligatoire';
        isValid = false;
      }
    }

    // Additional validation based on question type
    if (question.validation && answers.value[question.id]) {
      const answer = answers.value[question.id];

      if (question.type === 'text_short' || question.type === 'text_long') {
        if (question.validation.minLength && answer.length < question.validation.minLength) {
          errors.value[question.id] = `Minimum ${question.validation.minLength} caractères requis`;
          isValid = false;
        }
        if (question.validation.maxLength && answer.length > question.validation.maxLength) {
          errors.value[question.id] = `Maximum ${question.validation.maxLength} caractères autorisés`;
          isValid = false;
        }
      }
    }
  });

  if (!isValid) {
    // Lecteurs d'écran et clavier : aller à la première question en erreur.
    const premiere = visibleQuestions.value.find(q => errors.value[q.id]);
    if (premiere) void nextTick(() => document.getElementById(`question-${premiere.id}`)?.focus());
  }

  return isValid;
}

async function loadSectionQuestions(index: number) {
  if (!survey.value || !survey.value.sections || !survey.value.sections[index]) return;
  const sec = survey.value.sections[index];
  
  loading.value = true;
  hasError.value = false;
  try {
    const secDetails = await getInvitationSectionService(token, sec.id);
    prerempli.value = !!secDetails.prerempli;
    const questionsList = Array.isArray(secDetails.questions) ? secDetails.questions : (secDetails.questions?.member || secDetails.questions || []);
    sec.questions = questionsList.map((q: any) => ({
      id: q.questionId,
      uuid: q.uuid,
      type: q.typeQuestion?.value || q.typeQuestion || 'text_short',
      title: q.label,
      description: '',
      required: q.required,
      options: q.choices ? q.choices.map((c: any) => ({ id: c.id, text: c.text || c.label, value: c.value })) : [],
      validation: {
        ...(q.scale ? { min: q.scale.min, max: q.scale.max } : {}),
        ...(q.options?.minLength ? { minLength: q.options.minLength } : {}),
        ...(q.options?.maxLength ? { maxLength: q.options.maxLength } : {}),
      },
      rows: q.options?.rows || [],
      columns: q.options?.columns || [],
      visibility: q.visibility,
      conditionalRules: q.conditionalRules || []
    }));
    
    // Les sections répétées partagent les mêmes questions : l'écran ne montre que les réponses enregistrées pour
    // celle-ci, jamais celles de la section précédente (qui seraient alors recopiées à l'enregistrement).
    questionsList.forEach((q: any) => {
      delete rankingItems.value[q.questionId];
      if (q.answer !== null && q.answer !== undefined) {
        answers.value[q.questionId] = q.answer;
      } else {
        delete answers.value[q.questionId];
      }
    });

    initializeRankingItems();
  } catch (error) {
    console.error('Failed to load section questions:', error);
    hasError.value = true;
  } finally {
    loading.value = false;
  }
}

async function handleNext() {
  if (!validateCurrentSection()) {
    return;
  }

  await sauvegarderMaintenant();

  // Check for early survey termination
  if (shouldEndSurvey.value) {
    await completeSurvey();
    return;
  }

  // Check for section jump
  const jumpTarget = jumpTargetSection.value;
  if (jumpTarget !== null) {
    currentSectionIndex.value = jumpTarget;
    await loadSectionQuestions(jumpTarget);
    return;
  }

  if (isLastSection.value) {
    await completeSurvey();
  } else {
    currentSectionIndex.value++;
    await loadSectionQuestions(currentSectionIndex.value);
  }
}

async function goToPrevious() {
  if (currentSectionIndex.value > 0) {
    if (modificationsEnAttente.value) await sauvegarderMaintenant();
    currentSectionIndex.value--;
    await loadSectionQuestions(currentSectionIndex.value);
  }
}

async function saveCurrentSectionProgress() {
  const sec = currentSection.value;
  if (!sec || !survey.value) return;

  const answersList = (visibleQuestions.value || []).map(q => ({
    questionId: q.id,
    value: answers.value[q.id] !== undefined ? answers.value[q.id] : null
  }));

  try {
    await saveInvitationAnswersService(token, {
      publishedSectionInstanceId: sec.id,
      answers: answersList
    });
  } catch (e: any) {
    // Questionnaire fermé, réponses déjà envoyées… : le serveur explique le refus.
    showDanger(e?.response?.data?.detail || 'Vos réponses n\'ont pas pu être enregistrées.');
  }
}

async function completeSurvey() {
  if (!survey.value) return;

  try {
    await submitInvitationService(token, false);
    isCompleted.value = true;
    // Le serveur dit si les réponses restent modifiables (réglage du questionnaire).
    modifiable.value = !!(await getInvitationService(token).catch(() => null))?.modifiable;
  } catch (e: any) {
    // Réponses obligatoires manquantes, questionnaire fermé… : le serveur explique le refus.
    showDanger(e?.response?.data?.detail || 'Vos réponses n\'ont pas pu être envoyées.');
  }
}

function initializeRankingItems() {
  if (!survey.value || !survey.value.sections) return;

  survey.value.sections.forEach(section => {
    if (section.questions) {
      section.questions
        .filter(q => q.type === 'ranking')
        .forEach(question => {
          if (question.options) {
            const proposes = question.options.map(o => o.text);
            const enregistre = answers.value[question.id];
            // Ordre déjà enregistré s'il porte sur les mêmes choix, sinon ordre proposé.
            rankingItems.value[question.id] = Array.isArray(enregistre) && enregistre.length === proposes.length && proposes.every(t => enregistre.includes(t))
              ? [...enregistre]
              : proposes;
          }
        });
    }
  });
}

function formatEstimatedTime(seconds: number): string {
  if (seconds < 60) {
    return "moins d'une minute";
  }
  const minutes = Math.floor(seconds / 60);
  const remainingSeconds = seconds % 60;
  if (remainingSeconds === 0) {
    return `${minutes} min`;
  }
  return `${minutes} min ${remainingSeconds} s`;
}

onMounted(async () => {
  window.addEventListener('beforeunload', avantFermeture);
  loading.value = true;
  try {
    const inv = await getInvitationService(token);
    if (inv) {
      sujet.value = inv.sujet ?? null;
      contact.value = inv.contact ?? null;
      modifiable.value = !!inv.modifiable;
      survey.value = {
        id: token,
        title: inv.questionnaireTitle,
        description: inv.description || '',
        estimatedTime: inv.estimatedTime || 0,
        settings: {
          showProgress: true,
          allowBack: true,
          autoSave: true,
          thankYouMessage: inv.endText || 'Merci pour votre participation !'
        },
        sections: (inv.sections || []).map((s: any) => ({
          id: s.publishedSectionInstanceId,
          title: s.title,
          description: '',
          questions: []
        }))
      };

      currentSectionIndex.value = 0;
      // « ?modifier » : lien « Modifier » de la liste, qui ouvre directement les réponses si c'est encore permis.
      if (inv.invitationStatus === 'submitted' && !(route.query.modifier && modifiable.value)) {
        // Réponses déjà envoyées : écran de remerciement (avec « Modifier mes réponses » si c'est autorisé).
        isCompleted.value = true;
      } else {
        await loadSectionQuestions(0);
      }
    }
  } catch (error) {
    survey.value = null;
    // 403 / 404 / 410 : lien invalide ou questionnaire fermé (état vide) ; sinon erreur.
    if (![403, 404, 410].includes((error as any)?.response?.status)) {
      console.error('Failed to load survey invitation:', error);
      hasError.value = true;
    }
  } finally {
    loading.value = false;
    startTime.value = new Date();
  }
});

onUnmounted(async () => {
  window.removeEventListener('beforeunload', avantFermeture);
  if (modificationsEnAttente.value) {
    await sauvegarderMaintenant();
  }
});
</script>
<template>
  <PagePublique :active="estPublique" :contact="contact" :objet="survey ? `Questionnaire « ${survey.title} »` : ''">
  <div :class="['py-8', { 'min-h-screen bg-gray-50 dark:bg-gray-900': !estPublique }]">
    <div class="max-w-2xl mx-auto px-4">
      <!-- Survey Header -->
      <div v-if="survey" class="text-center mb-8">
        <HeaderComponent :titre="survey.title" :description="survey.description || 'Merci de prendre quelques minutes pour répondre.'" icon="pi pi-check-square" color="green" :show-back="false" />

        <div v-if="sujet" class="q-callout q-callout-info text-left mb-4" role="note">
          <i class="pi pi-user" aria-hidden="true" />
          <div>
            <p class="font-semibold">Vous répondez au sujet de {{ sujet.etudiant }}</p>
            <p class="text-sm">{{ [sujet.departement, sujet.semestre, sujet.entreprise].filter(Boolean).join(' · ') }}</p>
          </div>
        </div>

        <!-- Estimated Response Time -->
        <div v-if="survey.estimatedTime" class="flex items-center justify-center space-x-2 text-sm text-gray-500 dark:text-gray-400 mb-6">
          <ClockIcon class="w-4 h-4 text-gray-400" />
          <span>Temps de réponse estimé : {{ formatEstimatedTime(survey.estimatedTime) }}</span>
        </div>

        <!-- Progress Bar -->
        <div v-if="survey.settings.showProgress && !isCompleted" class="mb-8">
          <div class="flex items-center justify-between text-sm text-gray-600 dark:text-gray-400 mb-2">
            <span>Progression</span>
            <span>{{ progress }}%</span>
          </div>
          <div class="w-full bg-gray-200 dark:bg-gray-700 rounded-full h-3" role="progressbar" :aria-valuenow="progress" aria-valuemin="0" aria-valuemax="100" aria-label="Progression du questionnaire">
            <div
              class="bg-gradient-to-r from-primary-500 to-primary-600 h-3 rounded-full transition-all duration-500"
              :style="{ width: `${progress}%` }"
            />
          </div>
        </div>
      </div>

      <!-- Loading State -->
      <ErrorState v-if="hasError" :show-navigation="false" />
      <ListSkeleton v-else-if="loading" />

      <!-- Survey Not Found -->
      <EmptyState
        v-else-if="!survey"
        :icon="ExclamationTriangleIcon"
        color="amber"
        title="Questionnaire introuvable"
        description="Le lien que vous avez suivi n'est pas valide ou le questionnaire n'est plus disponible."
      />

      <!-- Survey Completed -->
      <div v-else-if="isCompleted" class="text-center py-12">
        <CheckCircleIcon class="w-16 h-16 text-green-500 mx-auto mb-4" />
        <h2 class="text-2xl font-bold text-gray-900 dark:text-white mb-4">
          Merci pour votre participation !
        </h2>
        <div v-if="survey.settings.thankYouMessage" class="mb-6">
          <p class="text-gray-600 dark:text-gray-400 whitespace-pre-line">
            {{ survey.settings.thankYouMessage }}
          </p>
        </div>
        <div class="flex items-center justify-center space-x-4 text-sm text-gray-500 dark:text-gray-400">
          <div class="flex items-center space-x-1">
            <ClockIcon class="w-4 h-4" />
            <span>Temps passé: {{ formatDuration(timeSpent) }}</span>
          </div>
          <div class="flex items-center space-x-1">
            <CheckIcon class="w-4 h-4" />
            <span>Réponses enregistrées</span>
          </div>
        </div>
        <div v-if="pageTuteur" class="mt-6">
          <router-link :to="{ name: 'questionnaire_page_tuteur', params: { jeton: pageTuteur } }"
            class="font-semibold text-primary-600 dark:text-primary-400 hover:underline">Retour à mes étudiants</router-link>
        </div>
        <div v-if="modifiable" class="mt-6">
          <Button icon="pi pi-pencil" label="Modifier mes réponses" severity="secondary" outlined @click="modifierMesReponses" />
        </div>
      </div>

      <!-- Survey Form -->
      <div v-else-if="currentSection">
        <form @submit.prevent="handleNext" class="space-y-8">
          <!-- Section Header -->
          <div class="text-center mb-8">
            <h2 class="text-2xl font-semibold text-gray-900 dark:text-white mb-2">
              {{ currentSection.title }}
            </h2>
            <p v-if="currentSection.description" class="text-gray-600 dark:text-gray-400">
              {{ currentSection.description }}
            </p>
          </div>

          <div v-if="prerempli" class="q-callout q-callout-warning text-sm" role="note">
            <i class="pi pi-copy" aria-hidden="true" />
            <p>Réponses reprises de votre précédent envoi pour ce semestre : vérifiez-les pour {{ sujet?.etudiant }} avant de continuer.</p>
          </div>

          <!-- Questions -->
          <div class="space-y-6">
            <!-- Une question = un groupe nommé par son intitulé ; l'erreur éventuelle lui est rattachée. -->
            <fieldset
              v-for="(question, questionIndex) in visibleQuestions"
              :id="`question-${question.id}`"
              :key="question.id"
              tabindex="-1"
              :aria-describedby="errors[question.id] ? `erreur-${question.id}` : undefined"
              :aria-invalid="errors[question.id] ? 'true' : undefined"
              class="p-5 bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700/80 shadow-2xs space-y-3 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
            >
              <legend :id="`intitule-${question.id}`" class="float-left w-full text-base font-bold text-slate-900 dark:text-white">
                {{ getSectionQuestionNumber(questionIndex) }}. {{ question.title }}
                <span v-if="question.required" class="text-red-500 ml-1" aria-hidden="true">*</span>
                <span v-if="question.required" class="sr-only">(obligatoire)</span>
              </legend>
              <p v-if="question.description" class="clear-both text-sm text-slate-500 dark:text-slate-400 pt-1">
                {{ question.description }}
              </p>

              <!-- Question Input -->
              <div class="clear-both" />
              <!-- Exception ValidatedInput : choix (q-choice), échelle et matrice sont des rendus de réponse spécifiques ; les réponses texte utilisent ValidatedInput. -->
              <div class="space-y-2">
                <!-- Single Choice -->
                <div v-if="question.type === 'single_choice'" class="space-y-2">
                  <label
                    v-for="option in question.options"
                    :key="option.id"
                    :class="['q-choice', answers[question.id] === option.text && 'q-choice-active']"
                  >
                    <!-- Exception ValidatedInput : réponses au questionnaire (cartes de choix, matrice), rendu propre au module. -->
                    <input
                      type="radio"
                      :name="`question_${question.id}`"
                      :value="option.text"
                      :checked="answers[question.id] === option.text"
                      class="q-check mt-0.5"
                      @change="setAnswer(question.id, option.text)"
                    />
                    <span class="flex-1 text-sm font-medium text-slate-800 dark:text-slate-200">
                      {{ option.text }}
                    </span>
                  </label>
                </div>

                <!-- Multiple Choice -->
                <div v-else-if="question.type === 'multiple_choice'" class="space-y-2">
                  <label
                    v-for="option in question.options"
                    :key="option.id"
                    :class="['q-choice', (answers[question.id] as string[] || []).includes(option.text) && 'q-choice-active']"
                  >
                    <!-- Exception ValidatedInput : réponses au questionnaire (cartes de choix, matrice), rendu propre au module. -->
                    <input
                      type="checkbox"
                      :checked="(answers[question.id] as string[] || []).includes(option.text)"
                      class="q-check mt-0.5"
                      @change="toggleMultipleChoice(question.id, option.text)"
                    />
                    <span class="flex-1 text-sm font-medium text-slate-800 dark:text-slate-200">
                      {{ option.text }}
                    </span>
                  </label>
                </div>

                <!-- Text Short -->
                <div v-else-if="question.type === 'text_short'">
                  <ValidatedInput
                    :model-value="answers[question.id] || ''"
                    :name="`reponse-${question.id}`"
                    placeholder="Votre réponse..."
                    :input-attrs="{ maxlength: question.validation?.maxLength, 'aria-label': question.title }"
                    @update:model-value="v => setAnswer(question.id, v)"
                  />
                  <div
                    v-if="question.validation?.maxLength"
                    class="text-sm text-slate-500 dark:text-slate-400 mt-1 text-right"
                  >
                    {{ (answers[question.id] as string || '').length }} / {{ question.validation.maxLength }}
                  </div>
                </div>

                <!-- Text Long -->
                <div v-else-if="question.type === 'text_long'">
                  <ValidatedInput
                    :model-value="answers[question.id] || ''"
                    :name="`reponse-${question.id}`"
                    type="textarea"
                    :rows="4"
                    placeholder="Votre réponse..."
                    :input-attrs="{ maxlength: question.validation?.maxLength, 'aria-label': question.title }"
                    @update:model-value="v => setAnswer(question.id, v)"
                  />
                  <div
                    v-if="question.validation?.maxLength"
                    class="text-sm text-slate-500 dark:text-slate-400 mt-1 text-right"
                  >
                    {{ (answers[question.id] as string || '').length }} / {{ question.validation.maxLength }}
                  </div>
                </div>

                <!-- Scale -->
                <div v-else-if="question.type === 'scale'" class="space-y-2">
                  <div class="flex items-center justify-between text-sm text-slate-500 dark:text-slate-400" aria-hidden="true">
                    <span>{{ valeursEchelle(question)[0] }}</span>
                    <span>{{ valeursEchelle(question).at(-1) }}</span>
                  </div>
                  <div v-if="echelleEnCurseur(question)" class="flex items-center gap-4 px-2 py-3">
                    <Slider
                      :model-value="answers[question.id] ?? valeursEchelle(question)[0]"
                      :min="valeursEchelle(question)[0]"
                      :max="valeursEchelle(question).at(-1)"
                      :step="1"
                      class="flex-1"
                      :aria-labelledby="`intitule-${question.id}`"
                      @update:model-value="v => setAnswer(question.id, Array.isArray(v) ? v[0] : v)"
                    />
                    <output
                      class="min-w-14 text-center text-base font-bold rounded-lg px-2 py-1 border border-slate-300 dark:border-slate-600 text-slate-800 dark:text-slate-100"
                      aria-live="polite"
                    >
                      {{ answers[question.id] ?? '—' }}
                    </output>
                  </div>
                  <div v-else class="flex flex-wrap gap-2 justify-center" role="group" :aria-labelledby="`intitule-${question.id}`">
                    <button
                      v-for="valeur in valeursEchelle(question)"
                      :key="valeur"
                      type="button"
                      :aria-pressed="answers[question.id] === valeur ? 'true' : 'false'"
                      :aria-label="`${valeur} sur ${valeursEchelle(question).at(-1)}`"
                      @click="setAnswer(question.id, valeur)"
                      :class="[
                        'w-9 h-9 rounded-xl border text-sm font-bold transition-all cursor-pointer flex items-center justify-center focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500',
                        answers[question.id] === valeur
                          ? 'bg-primary-600 text-white border-primary-600 shadow-sm'
                          : 'bg-white dark:bg-slate-800 border-slate-300 dark:border-slate-600 text-slate-700 dark:text-slate-300 hover:border-primary-400'
                      ]"
                    >
                      {{ valeur }}
                    </button>
                  </div>
                </div>

                <!-- Grille : lignes et colonnes saisies dans l'éditeur -->
                <div v-else-if="question.type === 'matrix'" class="overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-700/80">
                  <table class="w-full text-sm">
                    <thead class="bg-slate-50 dark:bg-slate-900/60 text-slate-700 dark:text-slate-300 font-semibold">
                      <tr>
                        <td class="p-2.5"></td>
                        <th v-for="col in question.columns" :key="col" scope="col" class="p-2.5 text-center font-semibold">
                          {{ col }}
                        </th>
                      </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 dark:divide-slate-700/80 bg-white dark:bg-slate-800">
                      <tr v-for="(row, rowIndex) in question.rows" :key="row">
                        <th scope="row" class="p-2.5 text-left font-medium text-slate-800 dark:text-slate-200">{{ row }}</th>
                        <td v-for="col in question.columns" :key="col" class="p-2.5 text-center">
                          <!-- Exception ValidatedInput : réponses au questionnaire (cartes de choix, matrice), rendu propre au module. -->
                          <input
                            type="radio"
                            :name="`grille_${question.id}_${rowIndex}`"
                            :value="col"
                            :checked="answers[question.id]?.[row] === col"
                            :aria-label="`${row} : ${col}`"
                            @change="setMatrixAnswer(question.id, row, col)"
                            class="q-check !w-4 !h-4 mx-auto"
                          />
                        </td>
                      </tr>
                    </tbody>
                  </table>
                </div>

                <!-- Ranking -->
                <div v-else-if="question.type === 'ranking'">
                  <p :id="`aide-classement-${question.id}`" class="text-sm text-slate-500 dark:text-slate-400 mb-2">
                    Glissez les éléments, ou utilisez les flèches, pour les classer par ordre de préférence
                  </p>
                  <draggable
                    v-model="rankingItems[question.id]"
                    @end="updateRanking(question.id)"
                    class="space-y-2"
                    role="list"
                    :aria-describedby="`aide-classement-${question.id}`"
                  >
                    <div
                      v-for="(item, index) in rankingItems[question.id] || []"
                      :key="item"
                      role="listitem"
                      class="flex items-center gap-3 p-2.5 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700/80 rounded-xl shadow-2xs cursor-move hover:shadow-md transition-all"
                    >
                      <div class="flex items-center justify-center w-6 h-6 bg-primary-100 dark:bg-primary-950/60 text-primary-700 dark:text-primary-300 rounded-lg text-sm font-bold">
                        {{ index + 1 }}
                      </div>
                      <span class="text-sm font-medium text-slate-800 dark:text-slate-200">{{ item }}</span>
                      <div class="ml-auto flex items-center gap-1 text-slate-400">
                        <Button
                          :id="`classement-${question.id}-${index}-haut`"
                          type="button" icon="pi pi-arrow-up" text rounded size="small"
                          :disabled="index === 0"
                          :aria-label="`Monter « ${item} » (position ${index + 1})`"
                          @click="deplacerClassement(question.id, index, -1)"
                        />
                        <Button
                          :id="`classement-${question.id}-${index}-bas`"
                          type="button" icon="pi pi-arrow-down" text rounded size="small"
                          :disabled="index === (rankingItems[question.id] || []).length - 1"
                          :aria-label="`Descendre « ${item} » (position ${index + 1})`"
                          @click="deplacerClassement(question.id, index, 1)"
                        />
                        <Bars3Icon class="w-4 h-4" aria-hidden="true" />
                      </div>
                    </div>
                  </draggable>
                </div>
              </div>

              <!-- Validation Error -->
              <p v-if="errors[question.id]" :id="`erreur-${question.id}`" class="q-error" role="alert">
                {{ errors[question.id] }}
              </p>
            </fieldset>
          </div>

          <!-- Navigation -->
          <div class="flex items-center justify-between pt-8 mt-8 border-t border-gray-200 dark:border-gray-700">
            <Button
              v-if="survey.settings.allowBack && currentSectionIndex > 0"
              type="button"
              @click="goToPrevious"
              severity="secondary"
              outlined
              class="flex items-center gap-2"
            >
              <ChevronLeftIcon class="w-4 h-4" />
              <span>Précédent</span>
            </Button>
            <div v-else></div>

            <Button
              type="submit"
              :severity="isLastSection ? 'success' : 'primary'"
              class="flex items-center gap-2"
            >
              <span>{{ isLastSection ? 'Terminer' : 'Suivant' }}</span>
              <ChevronRightIcon v-if="!isLastSection" class="w-4 h-4" />
              <CheckIcon v-else class="w-4 h-4" />
            </Button>
          </div>
        </form>
      </div>
    </div>
  </div>
  </PagePublique>
</template>
