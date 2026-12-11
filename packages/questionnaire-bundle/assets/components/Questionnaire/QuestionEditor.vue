<script setup lang="ts">
import { ref, computed, watch } from 'vue';
import {
  Bars3Icon
} from '@heroicons/vue/24/outline';
import Button from 'primevue/button';
import { VueDraggableNext as draggable } from 'vue-draggable-next';
import type { Question, QuestionOption } from '@types';
import { v4 as uuidv4 } from 'uuid';
import ConditionalLogicModal from './ConditionalLogicModal.vue';
import ButtonDelete from "@components/components/Buttons/ButtonDelete.vue";
import ButtonDuplicate from "@components/components/Buttons/ButtonDuplicate.vue";

import { ValidatedInput, validationRules } from '@components';
interface Props {
  question: Question;
  sectionId: string;
  index: number;
  allQuestions?: Question[];
  allSections?: any[];
}

interface Emits {
  update: [questionId: string, updates: Partial<Question>];
  delete: [questionId: string];
  duplicate: [questionId: string];
}

const props = defineProps<Props>();
const emit = defineEmits<Emits>();

const showConditionalModal = ref(false);
// Grille : lignes et colonnes enregistrées avec la question (opt.rows, opt.columns), lues par la page de réponse.
const LIGNES_DEFAUT = ['Ligne 1', 'Ligne 2'];
const COLONNES_DEFAUT = ['Pas du tout', 'Peu', 'Moyennement', 'Beaucoup', 'Énormément'];
const matrixRows = computed<string[]>(() => props.question.opt?.rows?.length ? props.question.opt.rows : LIGNES_DEFAUT);
const matrixColumns = computed<string[]>(() => props.question.opt?.columns?.length ? props.question.opt.columns : COLONNES_DEFAUT);

// Une grille sans lignes ni colonnes enregistrées reçoit les valeurs proposées (sinon rien à répondre).
watch(() => props.question.typeQuestion, (type) => {
  if (type === 'matrix' && (!props.question.opt?.rows?.length || !props.question.opt?.columns?.length)) {
    updateValidation({ rows: [...matrixRows.value], columns: [...matrixColumns.value] });
  }
}, { immediate: true });

const questionOptions = computed({
  get: () => props.question.choices || [],
  set: (value: QuestionOption[]) => {
    updateQuestion({ choices: value });
  }
});

const conditionalRules = computed(() => props.question.conditionalRules || []);
const hasConditionalRules = computed(() => conditionalRules.value.length > 0);

const incomingRules = computed(() => {
  if (!props.allQuestions) return [];
  const currentId = props.question.uuid || props.question.id;
  const result: { sourceQuestion: Question; rule: any }[] = [];

  props.allQuestions.forEach(q => {
    if (q.conditionalRules && (q.uuid || q.id) !== currentId) {
      q.conditionalRules.forEach(r => {
        if (r.targetQuestionIds?.includes(currentId as string)) {
          result.push({ sourceQuestion: q, rule: r });
        }
      });
    }
  });

  return result;
});

const defaultVisibilityState = computed(() => {
  if (incomingRules.value.length === 0) return null;
  const hasShowRule = incomingRules.value.some(inc => inc.rule.action === 'show');
  const hasHideRule = incomingRules.value.some(inc => inc.rule.action === 'hide');

  if (hasShowRule) {
    return {
      type: 'show',
      label: '👁️ Masquée au démarrage',
      color: 'bg-purple-100 text-purple-800 dark:bg-purple-900/60 dark:text-purple-200 border-purple-300 dark:border-purple-700'
    };
  }
  if (hasHideRule) {
    return {
      type: 'hide',
      label: '👁️ Visible au démarrage',
      color: 'bg-teal-100 text-teal-800 dark:bg-teal-900/60 dark:text-teal-200 border-teal-300 dark:border-teal-700'
    };
  }
  return null;
});

function updateQuestion(updates: Partial<Question>) {
  emit('update', props.question.uuid, updates);
}

/** Échelles proposées en un clic ; les bornes restent modifiables ci-dessous. */
const ECHELLES_COURANTES = [
  { libelle: '1 à 5', min: 1, max: 5 },
  { libelle: '1 à 10', min: 1, max: 10 },
  { libelle: '0 à 10', min: 0, max: 10 },
  { libelle: '0 à 100', min: 0, max: 100 },
];
/** Doit rester égal au seuil de SurveyTakeView (boutons puis curseur). */
const VALEURS_BOUTONS_MAX = 11;

function updateValidation(opt: Partial<Question['opt']>) {
  const currentValidation = props.question.opt || {};
  updateQuestion({
    opt: { ...currentValidation, ...opt }
  });
}

function getQuestionTypeLabel(type: string): string {
  const labels = {
    single_choice: 'Choix unique',
    multiple_choice: 'Choix multiples',
    text_short: 'Texte court',
    text_long: 'Texte long',
    scale: 'Échelle',
    matrix: 'Grille',
    ranking: 'Classement'
  };
  return labels[type as keyof typeof labels] || type;
}

function getQuestionTypeColor(type: string): string {
  const colors = {
    single_choice: 'bg-blue-100 text-blue-800 dark:bg-blue-950/60 dark:text-blue-300',
    multiple_choice: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300',
    text_short: 'bg-purple-100 text-purple-800 dark:bg-purple-950/60 dark:text-purple-300',
    text_long: 'bg-purple-100 text-purple-800 dark:bg-purple-950/60 dark:text-purple-300',
    scale: 'bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300',
    matrix: 'bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-300',
    ranking: 'bg-indigo-100 text-indigo-800 dark:bg-indigo-950/60 dark:text-indigo-300'
  };
  return colors[type as keyof typeof colors] || 'bg-slate-100 text-slate-800 dark:bg-slate-800 dark:text-slate-200';
}

// Option management
function addOption() {
  const reponses = [...questionOptions.value];
  reponses.push({
    id: uuidv4(),
    text: `Option ${reponses.length + 1}`,
    value: `option${reponses.length + 1}`
  });
  updateQuestion({ choices: reponses });
}

function updateOption(index: number, updates: Partial<QuestionOption>) {
  const reponses = [...questionOptions.value];
  reponses[index] = { ...reponses[index], ...updates };
  updateQuestion({ choices: reponses });
}

function removeOption(index: number) {
  const reponses = [...questionOptions.value];
  reponses.splice(index, 1);
  updateQuestion({ choices: reponses });
}

// Matrix management (enregistré dans opt)
function setMatrixRows(rows: string[]) {
  updateValidation({ rows });
}

function setMatrixColumns(columns: string[]) {
  updateValidation({ columns });
}

function addMatrixRow() {
  setMatrixRows([...matrixRows.value, `Ligne ${matrixRows.value.length + 1}`]);
}

function removeMatrixRow(index: number) {
  setMatrixRows(matrixRows.value.filter((_, i) => i !== index));
}

function updateMatrixRow(index: number, value: string) {
  setMatrixRows(matrixRows.value.map((r, i) => (i === index ? value : r)));
}

function addMatrixColumn() {
  setMatrixColumns([...matrixColumns.value, `Colonne ${matrixColumns.value.length + 1}`]);
}

function removeMatrixColumn(index: number) {
  setMatrixColumns(matrixColumns.value.filter((_, i) => i !== index));
}

function updateMatrixColumn(index: number, value: string) {
  setMatrixColumns(matrixColumns.value.map((c, i) => (i === index ? value : c)));
}

// Other actions
function duplicateQuestion() {
  emit('duplicate', props.question);
}

function updateConditionalRules(rules: any[]) {
  updateQuestion({ conditionalRules: rules });
  showConditionalModal.value = false;
}

function getOperatorLabel(op: string): string {
  const operatorLabels: Record<string, string> = {
    equals: 'est égal à',
    not_equals: 'n\'est pas égal à',
    contains: 'contient',
    not_contains: 'ne contient pas',
    greater_than: 'est supérieur à',
    less_than: 'est inférieur à',
    greater_equal: 'est supérieur ou égal à',
    less_equal: 'est inférieur ou égal à',
    starts_with: 'commence par',
    ends_with: 'se termine par',
    is_empty: 'est vide',
    is_not_empty: 'n\'est pas vide'
  };
  return operatorLabels[op] || op;
}

function getTargetQuestionsNames(targetIds: string[] = []): string {
  if (!targetIds || targetIds.length === 0) return 'les questions cibles';

  const names = targetIds
    .map(id => {
      const q = props.allQuestions?.find(item => String(item.uuid || item.id) === String(id));
      return q ? `"${q.label}"` : null;
    })
    .filter(Boolean);

  if (names.length === 0) return `${targetIds.length} question(s) cible(s)`;
  if (names.length === 1) return `la question ${names[0]}`;
  return `les questions (${names.join(', ')})`;
}

function getConditionalRuleDescription(rule: any): string {
  const sourceQuestion = props.allQuestions?.find(q =>
    (q.uuid && q.uuid === rule.dependsOn) ||
    (q.id && (q.id === rule.dependsOn || String(q.id) === String(rule.dependsOn)))
  ) || props.question;

  const operatorLabel = getOperatorLabel(rule.operator);
  const isNoValueOp = ['is_empty', 'is_not_empty'].includes(rule.operator);
  const baseDescription = isNoValueOp
    ? `Si "${sourceQuestion.label}" ${operatorLabel}`
    : `Si "${sourceQuestion.label}" ${operatorLabel} "${rule.value}"`;

  switch (rule.type) {
    case 'show_hide': {
      const actionLabel = rule.action === 'show' ? 'afficher' : 'masquer';
      const targetsText = getTargetQuestionsNames(rule.targetQuestionIds);
      return `${baseDescription}, alors ${actionLabel} ${targetsText}`;
    }
    case 'jump_section':
      return `${baseDescription}, alors aller à une autre section`;
    case 'end_survey':
      return `${baseDescription}, alors terminer le questionnaire`;
    case 'set_required': {
      const requiredAction = rule.action === 'require' ? 'rendre obligatoire' : 'rendre optionnelle';
      const targetsText = getTargetQuestionsNames(rule.targetQuestionIds);
      return `${baseDescription}, alors ${requiredAction} ${targetsText}`;
    }
    default:
      return baseDescription;
  }
}
</script>
<template>
  <div class="p-5 bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700/80 shadow-2xs transition-all mb-4">
    <div class="flex items-start gap-3.5">
      <!-- Drag Handle -->
      <div class="question-handle drag-handle mt-2 p-1.5 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 cursor-grab active:cursor-grabbing rounded-lg hover:bg-slate-100 dark:hover:bg-slate-700/60 transition-colors">
        <Bars3Icon class="w-5 h-5" />
      </div>

      <!-- Question Content -->
      <div class="flex-1 min-w-0">
        <!-- Question Header -->
        <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
          <div class="flex flex-wrap items-center gap-2">
            <span class="px-2 py-0.5 rounded-md bg-slate-100 dark:bg-slate-700/70 text-slate-700 dark:text-slate-300 text-sm font-bold font-mono">
              Q{{ question.sortOrder }}
            </span>
            <span
              :class="[
                'inline-flex items-center px-2.5 py-0.5 rounded-full text-sm font-semibold',
                getQuestionTypeColor(question.typeQuestion)
              ]"
            >
              {{ getQuestionTypeLabel(question.typeQuestion) }}
            </span>

            <ValidatedInput
              :model-value="question.required"
              :name="`${question.uuid}-obligatoire`"
              type="checkbox"
              label="Obligatoire"
              compact
              class="!w-auto ml-1 text-sm"
              @update:model-value="v => updateQuestion({ required: v })"
            />

            <!-- Badges for Conditional Logic -->
            <Tag v-if="hasConditionalRules" severity="warn" icon="pi pi-bolt" :value="`Déclenche ${conditionalRules.length} règle(s)`" />
            <span v-if="incomingRules.length > 0" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-sm font-semibold bg-blue-100 text-blue-800 dark:bg-blue-900/60 dark:text-blue-200 border border-blue-300 dark:border-blue-700">
              🔗 Conditionnée par {{ incomingRules.length }} question(s)
            </span>
            <span v-if="defaultVisibilityState" :class="['inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-sm font-semibold border', defaultVisibilityState.color]">
              {{ defaultVisibilityState.label }}
            </span>
          </div>

          <div class="flex items-center gap-1">
            <ButtonDuplicate tooltip="Dupliquer la question" @confirm-duplicate="duplicateQuestion" />
            <ButtonDelete tooltip="Supprimer la question" @confirm-delete="$emit('delete', question.uuid)" />
          </div>
        </div>

        <!-- Question Title -->
        <!-- Enregistré à la sortie du champ (et non à chaque frappe). -->
        <ValidatedInput
          :model-value="question.label"
          :name="`${question.uuid}-libelle`"
          label="Libellé de la question"
          :rules="[validationRules.required]"
          input-class="w-full text-base font-semibold"
          placeholder="Tapez votre question ici..."
          compact
          class="mb-3"
          @blur="(e: Event) => updateQuestion({ label: (e.target as HTMLInputElement).value })"
        />

        <!-- Question Description / Help -->
        <ValidatedInput
          :model-value="question.help || ''"
          :name="`${question.uuid}-aide`"
          label="Texte d'aide / Instructions"
          type="textarea"
          :rows="2"
          help-text="Précisions affichées sous la question pour orienter le répondant"
          input-class="w-full text-sm"
          placeholder="Description ou instructions complémentaires (optionnel)"
          compact
          class="mb-4"
          @blur="(e: Event) => updateQuestion({ help: (e.target as HTMLTextAreaElement).value })"
        />

        <!-- Question-specific Options -->
        <div class="space-y-4">
          <!-- Single Choice / Multiple Choice Options -->
          <div v-if="['single_choice', 'multiple_choice', 'ranking'].includes(question.typeQuestion)" class="p-3.5 rounded-xl bg-slate-50/70 dark:bg-slate-900/40 border border-slate-200 dark:border-slate-700/80 space-y-3">
            <div class="flex items-center justify-between">
              <h4 class="q-label !mb-0">Options de réponse</h4>
              <Button
                size="small"
                severity="secondary"
                outlined
                icon="pi pi-plus"
                label="Ajouter une option"
                @click="addOption"
              />
            </div>
            <draggable
              v-model="questionOptions"
              handle=".option-handle"
              class="space-y-2"
            >
              <div
                v-for="(option, optionIndex) in questionOptions"
                :key="option.id"
                class="flex items-center gap-2 p-2 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700/80 rounded-xl shadow-2xs"
              >
                <div class="option-handle drag-handle p-1 text-slate-400 hover:text-slate-600 cursor-grab">
                  <Bars3Icon class="w-4 h-4" />
                </div>
                <div class="shrink-0">
                  <div
                    :class="[
                      'w-4 h-4 border-2 border-slate-300 dark:border-slate-600',
                      question.typeQuestion === 'single_choice' ? 'rounded-full' : 'rounded'
                    ]"
                  />
                </div>
                <!-- Saisie en ligne, sans bordure, dans la liste réordonnable des options. -->
                <ValidatedInput
                  :model-value="option.text"
                  :name="`${question.uuid}-option-${optionIndex}`"
                  :input-attrs="{ 'aria-label': `Option ${optionIndex + 1}` }"
                  input-class="w-full bg-transparent border-0 shadow-none text-sm px-2 py-1"
                  placeholder="Texte de l'option"
                  compact
                  class="flex-1"
                  @update:model-value="v => updateOption(optionIndex, { text: v })"
                />
                <Button
                  v-if="questionOptions.length > 2"
                  severity="danger"
                  text
                  rounded
                  size="small"
                  icon="pi pi-times"
                  aria-label="Supprimer"
                  @click="removeOption(optionIndex)"
                />
              </div>
            </draggable>
          </div>

          <!-- Scale Options -->
          <div v-if="question.typeQuestion === 'scale'" class="p-3.5 rounded-xl bg-slate-50/70 dark:bg-slate-900/40 border border-slate-200 dark:border-slate-700/80 space-y-3">
            <h4 class="q-label !mb-0">Paramètres de l'échelle</h4>
            <div class="flex flex-wrap gap-2" role="group" aria-label="Échelles courantes">
              <Button
                v-for="modele in ECHELLES_COURANTES"
                :key="modele.libelle"
                :label="modele.libelle"
                size="small"
                :severity="(question.opt?.min ?? 1) === modele.min && (question.opt?.max ?? 5) === modele.max ? 'primary' : 'secondary'"
                :outlined="!((question.opt?.min ?? 1) === modele.min && (question.opt?.max ?? 5) === modele.max)"
                :aria-pressed="(question.opt?.min ?? 1) === modele.min && (question.opt?.max ?? 5) === modele.max ? 'true' : 'false'"
                @click="updateValidation({ min: modele.min, max: modele.max })"
              />
            </div>
            <p class="text-xs text-slate-500 dark:text-slate-400">
              Jusqu'à {{ VALEURS_BOUTONS_MAX }} valeurs, le répondant clique sur une valeur ; au-delà, il utilise un curseur.
            </p>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <ValidatedInput
                :model-value="question.opt?.min ?? 1"
                :name="`${question.uuid}-min`"
                label="Valeur minimale"
                :input-attrs="{ type: 'number', min: 0 }"
                input-class="w-full q-input-sm"
                compact
                @update:model-value="v => Number.isInteger(parseInt(v)) && updateValidation({ min: parseInt(v) })"
              />
              <ValidatedInput
                :model-value="question.opt?.max ?? 5"
                :name="`${question.uuid}-max`"
                label="Valeur maximale"
                :input-attrs="{ type: 'number', min: 1 }"
                input-class="w-full q-input-sm"
                compact
                @update:model-value="v => Number.isInteger(parseInt(v)) && updateValidation({ max: parseInt(v) })"
              />
            </div>
          </div>

          <!-- Text Options -->
          <div v-if="['text_short', 'text_long'].includes(question.typeQuestion)" class="p-3.5 rounded-xl bg-slate-50/70 dark:bg-slate-900/40 border border-slate-200 dark:border-slate-700/80 space-y-3">
            <h4 class="q-label !mb-0">Validation de la saisie</h4>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <ValidatedInput
                :model-value="question.opt?.minLength || ''"
                :name="`${question.uuid}-min-longueur`"
                label="Longueur minimale (caractères)"
                :input-attrs="{ type: 'number', min: 0 }"
                input-class="w-full q-input-sm"
                placeholder="0"
                compact
                @update:model-value="v => updateValidation({ minLength: parseInt(v) || 0 })"
              />
              <ValidatedInput
                :model-value="question.opt?.maxLength || ''"
                :name="`${question.uuid}-max-longueur`"
                label="Longueur maximale (caractères)"
                :input-attrs="{ type: 'number', min: 1 }"
                input-class="w-full q-input-sm"
                placeholder="Illimité"
                compact
                @update:model-value="v => updateValidation({ maxLength: parseInt(v) || 255 })"
              />
            </div>
          </div>

          <!-- Matrix Options -->
          <div v-if="question.typeQuestion === 'matrix'" class="p-3.5 rounded-xl bg-slate-50/70 dark:bg-slate-900/40 border border-slate-200 dark:border-slate-700/80 space-y-4">
            <div>
              <div class="flex items-center justify-between mb-2">
                <h4 class="q-label !mb-0">Lignes (éléments à évaluer)</h4>
                <Button size="small" severity="secondary" outlined icon="pi pi-plus" label="Ajouter une ligne" @click="addMatrixRow" />
              </div>
              <div class="space-y-2">
                <div
                  v-for="(row, rowIndex) in matrixRows"
                  :key="rowIndex"
                  class="flex items-center gap-2"
                >
                  <ValidatedInput
                    :model-value="row"
                    :name="`${question.uuid}-ligne-${rowIndex}`"
                    :input-attrs="{ 'aria-label': `Ligne ${rowIndex + 1}` }"
                    input-class="w-full q-input-sm"
                    placeholder="Ligne"
                    compact
                    class="flex-1"
                    @update:model-value="v => updateMatrixRow(rowIndex, v)"
                  />
                  <Button
                    v-if="matrixRows.length > 1"
                    severity="danger"
                    text
                    rounded
                    size="small"
                    icon="pi pi-times"
                    :aria-label="`Supprimer la ligne ${rowIndex + 1}`"
                    @click="removeMatrixRow(rowIndex)"
                  />
                </div>
              </div>
            </div>

            <div>
              <div class="flex items-center justify-between mb-2">
                <h4 class="q-label !mb-0">Colonnes (échelle d'évaluation)</h4>
                <Button size="small" severity="secondary" outlined icon="pi pi-plus" label="Ajouter une colonne" @click="addMatrixColumn" />
              </div>
              <div class="space-y-2">
                <div
                  v-for="(col, colIndex) in matrixColumns"
                  :key="colIndex"
                  class="flex items-center gap-2"
                >
                  <ValidatedInput
                    :model-value="col"
                    :name="`${question.uuid}-colonne-${colIndex}`"
                    :input-attrs="{ 'aria-label': `Colonne ${colIndex + 1}` }"
                    input-class="w-full q-input-sm"
                    placeholder="Colonne"
                    compact
                    class="flex-1"
                    @update:model-value="v => updateMatrixColumn(colIndex, v)"
                  />
                  <Button
                    v-if="matrixColumns.length > 1"
                    severity="danger"
                    text
                    rounded
                    size="small"
                    icon="pi pi-times"
                    :aria-label="`Supprimer la colonne ${colIndex + 1}`"
                    @click="removeMatrixColumn(colIndex)"
                  />
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Conditional Logic -->
        <div class="mt-4 pt-3 border-t border-slate-200 dark:border-slate-700/80">
          <div class="flex items-center justify-between mb-2">
            <h4 class="q-label !mb-0">Logique conditionnelle</h4>
            <Button
              size="small"
              :severity="hasConditionalRules ? 'warn' : 'secondary'"
              :outlined="!hasConditionalRules"
              icon="pi pi-bolt"
              :label="hasConditionalRules ? 'Gérer les règles' : 'Ajouter une règle'"
              @click="showConditionalModal = true"
            />
          </div>

          <!-- Outgoing rules (this question triggers rules) -->
          <div v-if="hasConditionalRules" class="space-y-2 mb-2">
            <h5 class="text-sm font-semibold uppercase tracking-wider text-amber-700 dark:text-amber-400">
              ⚡ Règles déclenchées par cette question ({{ conditionalRules.length }})
            </h5>
            <div
              v-for="(rule, index) in conditionalRules"
              :key="index"
              class="p-2.5 bg-amber-50/70 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800/60 rounded-xl text-sm text-amber-900 dark:text-amber-200"
            >
              {{ getConditionalRuleDescription(rule) }}
            </div>
          </div>

          <!-- Incoming rules (this question is controlled by another question) -->
          <div v-if="incomingRules.length > 0" class="space-y-2">
            <h5 class="text-sm font-semibold uppercase tracking-wider text-blue-700 dark:text-blue-400">
              🔗 Conditionnée par d'autres questions ({{ incomingRules.length }})
            </h5>
            <div
              v-for="(inc, index) in incomingRules"
              :key="index"
              class="p-2.5 bg-blue-50/70 dark:bg-blue-950/30 border border-blue-200 dark:border-blue-900/60 rounded-xl text-sm text-blue-900 dark:text-blue-200"
            >
              Si <span class="font-semibold">"{{ inc.sourceQuestion.label }}"</span> {{ getOperatorLabel(inc.rule.operator) }} <span class="font-semibold">"{{ inc.rule.value }}"</span>, alors {{ inc.rule.action === 'show' ? 'afficher' : 'masquer' }} cette question.
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Conditional Logic Modal -->
    <ConditionalLogicModal
      v-if="showConditionalModal"
      :question="question"
      :all-questions="allQuestions || []"
      :all-sections="allSections || []"
      @close="showConditionalModal = false"
      @update="updateConditionalRules"
    />
  </div>
</template>
