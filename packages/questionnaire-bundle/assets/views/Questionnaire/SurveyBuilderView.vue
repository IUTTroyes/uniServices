<script setup lang="ts">
import { useConfirmation } from '@composables/useConfirmation';
import { showDanger, showSuccess, showWarn } from '@helpers/toast.js';
import { useEtablissement } from '@/composables/useEtablissement';
import { ref, computed, watch, onMounted } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import {
  PlusIcon,
  Bars3Icon,
  Cog6ToothIcon,
  EyeIcon,
  DocumentTextIcon,
  QuestionMarkCircleIcon,
  RocketLaunchIcon,
  ClockIcon
} from '@heroicons/vue/24/outline';
import ActionDropdown from '@components/components/ActionDropdown.vue';
import { EmptyState, ErrorState, HeaderComponent, ListSkeleton, ValidatedInput } from '@components';
import { VueDraggableNext as draggable } from 'vue-draggable-next';

import { useSurveyStore } from '@/stores/survey';
import type { Section, Question, QuestionType } from '@types';

// Components (these would be separate files)
import QuestionEditor from '@/components/Questionnaire/QuestionEditor.vue';
import SurveySettingsModal from '@/components/Questionnaire/SurveySettingsModal.vue';
import SurveyPreviewModal from '@/components/Questionnaire/SurveyPreviewModal.vue';
import SectionConfigModal from '@/components/Questionnaire/SectionConfigModal.vue';
import SurveyPublishModal from '@/components/Questionnaire/SurveyPublishModal.vue';
import DuplicateSectionModal from '@/components/Questionnaire/DuplicateSectionModal.vue';
import DuplicateQuestionModal from '@/components/Questionnaire/DuplicateQuestionModal.vue';
import { FormField } from '@/components/Form';
import { calculateEstimatedTime, formatEstimatedTime } from '@/utils/survey';
import { getAllDepartementsService } from '@requests';
import { useUsersStore } from '@stores';
const { libelleGlobal } = useEtablissement();

const route = useRoute();
const router = useRouter();
const surveyStore = useSurveyStore();
const userStore = useUsersStore();

const showSettings = ref(false);
const showPreview = ref(false);
const showSectionModal = ref(false);
const showPublishModal = ref(false);
const showDuplicateSectionModal = ref(false);
const showDuplicateQuestionModal = ref(false);
const editingSection = ref<Section | null>(null);
const duplicatingSection = ref<Section | null>(null);
const duplicatingQuestion = ref<Question | null>(null);

const departements = ref<{ id: number; libelle: string; couleur?: string }[]>([]);
const surveyDepartementId = ref<number | null>(null);

const departementOptions = computed(() => [
  { label: libelleGlobal.value, value: null, couleur: '#64748b' },
  ...departements.value.map(d => ({
    label: d.libelle || `Département ${d.id}`,
    value: d.id,
    couleur: d.couleur || '#3b82f6'
  }))
]);

function getDeptColor(deptId: number | null) {
  if (!deptId) return '#64748b';
  const found = departements.value.find(d => d.id === deptId);
  return found?.couleur || '#3b82f6';
}

function getDeptLabel(deptId: number | null) {
  if (!deptId) return libelleGlobal.value;
  const found = departements.value.find(d => d.id === deptId);
  return found?.libelle || `Département ${deptId}`;
}

const questionTypes = [
  { value: 'single_choice', label: 'Choix unique', icon: 'pi pi-comment', command: () => addQuestion('single_choice') },
  { value: 'multiple_choice', label: 'Choix multiples', icon: 'pi pi-list', command: () => addQuestion('multiple_choice') },
  { value: 'text_short', label: 'Texte court', icon: 'pi pi-pen-to-square', command: () => addQuestion('text_short') },
  { value: 'text_long', label: 'Texte long', icon: 'pi pi-pencil', command: () => addQuestion('text_long') },
  { value: 'scale', label: 'Échelle', icon: 'pi pi-sliders-h', command: () => addQuestion('scale') },
  { value: 'matrix', label: 'Grille', icon: 'pi pi-table', command: () => addQuestion('matrix') },
  { value: 'ranking', label: 'Classement', icon: 'pi pi-sort-alt-slash', command: () => addQuestion('ranking') },
];

const actionsSection = [
  { label: 'Modifier', icon: 'pi pi-pencil', command: (section: Section) => editSection(section) },
  { label: 'Dupliquer', icon: 'pi pi-clone', command: (section: Section) => openDuplicateSectionModal(section) },
  { label: 'Supprimer', icon: 'pi pi-trash', command: (section: Section) => deleteSection(section), severity: 'danger' }
];

const currentSurvey = computed(() => surveyStore.currentSurvey);
const isLoadingSurvey = ref(false);
const hasError = ref(false);
const currentSection = computed(() => surveyStore.currentSection);
const sections = computed(() => surveyStore.currentSections);

const estimatedTime = computed(() => calculateEstimatedTime(sections.value));

// Watch for changes in estimatedTime and save it to the database
watch(estimatedTime, (newValue) => {
  if (currentSurvey.value && currentSurvey.value.estimatedTime !== newValue) {
    surveyStore.updateSurvey({ estimatedTime: newValue });
  }
});

const surveyTitle = ref('');
const surveyDescription = ref('');

const currentSectionQuestions = computed({
  get: () => currentSection.value?.questions || [],
  set: (value) => {
    if (currentSection.value) {
      currentSection.value.questions = value;
      surveyStore.updateSurvey({});
    }
  }
});

const allQuestions = computed(() => {
  if (!currentSurvey.value) return [];
  return sections.value.flatMap(section => section.questions);
});

// Watch for survey changes
watch(currentSurvey, (survey) => {
  if (survey) {
    surveyTitle.value = survey.title;
    surveyDescription.value = survey.description || '';
    if (survey.departement) {
      surveyDepartementId.value = typeof survey.departement === 'object' ? survey.departement.id : survey.departement;
    } else {
      surveyDepartementId.value = null;
    }
  }
}, { immediate: true });

// Survey management
function updateSurveyTitle() {
  if (currentSurvey.value && surveyTitle.value.trim()) {
    surveyStore.updateSurvey({ title: surveyTitle.value.trim() });
  }
}

function updateSurveyDescription() {
  if (currentSurvey.value) {
    surveyStore.updateSurvey({ description: surveyDescription.value.trim() });
  }
}

function updateSurveyDepartement() {
  if (currentSurvey.value) {
    const deptIri = surveyDepartementId.value ? `/api/structure_departements/${surveyDepartementId.value}` : null;
    surveyStore.updateSurvey({ departement: deptIri as any });
  }
}

function updateSurveySettings(payload: any) {
  if (payload && (payload.opt !== undefined || payload.openingDate !== undefined || payload.closingDate !== undefined || payload.startText !== undefined || payload.endText !== undefined || payload.estimatedTime !== undefined)) {
    surveyStore.updateSurvey(payload);
  } else {
    surveyStore.updateSurvey({ opt: payload });
  }
  showSettings.value = false;
  showSuccess('Les paramètres du questionnaire ont été mis à jour.', 'Paramètres enregistrés');
}

// Section management
async function saveSection(section: Section) {
  if (editingSection.value) {
    // Update existing section
    await surveyStore.updateSection(section.uuid, section);
  } else {
    // Add new section directly with all options
    await surveyStore.addSection(section.title, section.description, section.typeSection, section.opt);
  }

  closeSectionModal();
  showSuccess('La section a été sauvegardée avec succès.', 'Section sauvegardée');
}

function closeSectionModal() {
  showSectionModal.value = false;
  editingSection.value = null;
}

function selectSection(section: Section) {
  surveyStore.selectSection(section.uuid);
}

function editSection(section: Section) {
  editingSection.value = section;
  showSectionModal.value = true;
}

function openDuplicateSectionModal(section: Section) {
  duplicatingSection.value = section;
  showDuplicateSectionModal.value = true;
}

async function confirmDuplicateSection(payload: { newTitle: string; duplicateQuestions: boolean; adaptConditionalRules: boolean }) {
  if (!duplicatingSection.value) return;

  try {
    await surveyStore.duplicateSection(duplicatingSection.value.uuid, payload);
    showDuplicateSectionModal.value = false;
    duplicatingSection.value = null;
    showSuccess('La section et sa logique conditionnelle ont été dupliquées avec succès.', 'Section dupliquée');
  } catch (error) {
    console.error('Failed to duplicate section:', error);
    showDanger('Une erreur est survenue lors de la duplication.', 'Erreur de duplication');
  }
}

const { confirmer } = useConfirmation();

async function deleteSection(section: Section) {
  const ok = await confirmer({
    titre: 'Supprimer la section',
    message: `Supprimer la section « ${section.title} » et ses questions ?`,
    libelle: 'Supprimer',
    danger: true,
  });
  if (!ok) return;
  try {
    await surveyStore.deleteSection(section.uuid);
    showSuccess('La section a été supprimée.', 'Section supprimée');
  } catch (e) {
    // apiCall a affiché l'erreur du serveur (structure figée après publication…).
  }
}

function onSectionReorder(event: any) {
  surveyStore.reorderSections(event.oldIndex, event.newIndex);
}

// Question management
function addQuestion(type: QuestionType) {
  if (!currentSection.value) return;
  surveyStore.addQuestion(currentSection.value.uuid, type);
}

function updateQuestion(questionId: string, updates: Partial<Question>) {
  if (!currentSection.value) return;
  surveyStore.updateQuestion(currentSection.value.uuid, questionId, updates);
}

function deleteQuestion(question: Question) {
  console.log('suppression question')
  if (!currentSection.value) return;
  console.log(currentSection.value.uuid)
  console.log(question)
  //question est directement l'uuid
  surveyStore.removeQuestion(currentSection.value.uuid, question);
}

function openDuplicateQuestionModal(question: Question) {
  duplicatingQuestion.value = question;
  showDuplicateQuestionModal.value = true;
}

async function confirmDuplicateQuestion(payload: { newLabel: string; copyRulesMode: 'copy_adapt' | 'none' }) {
  if (!duplicatingQuestion.value || !currentSection.value) return;

  try {
    await surveyStore.duplicateQuestion(currentSection.value.uuid, duplicatingQuestion.value, payload);
    showDuplicateQuestionModal.value = false;
    duplicatingQuestion.value = null;
    showSuccess('La question a été dupliquée avec succès.', 'Question dupliquée');
  } catch (error) {
    console.error('Failed to duplicate question:', error);
    showDanger('Une erreur est survenue lors de la duplication.', 'Erreur de duplication');
  }
}

function onQuestionReorder(event: any) {
  if (!currentSection.value) return;
  surveyStore.reorderQuestions(currentSection.value.uuid, event.oldIndex, event.newIndex);
}

function updateSurveyPublishSettings() {

}

function publishSurvey() {
  showPublishModal.value = true;
}

async function confirmPublish(payload: string[] | { recipients: string[]; openingDate?: string | null; closingDate?: string | null }) {
  if (!currentSurvey.value) return;

  try {
    const recipients = Array.isArray(payload) ? payload : payload.recipients;
    const openingDate = !Array.isArray(payload) ? payload.openingDate : undefined;
    const closingDate = !Array.isArray(payload) ? payload.closingDate : undefined;

    if (!Array.isArray(payload) && (openingDate !== undefined || closingDate !== undefined)) {
      await surveyStore.updateSurvey({
        openingDate: openingDate ? new Date(openingDate) : null,
        closingDate: closingDate ? new Date(closingDate) : null
      });
    }

    const result = await surveyStore.publishSurvey(currentSurvey.value.uuid, recipients);
    showPublishModal.value = false;
    const invites = result?.invitationsCount ?? 0;
    const envoyes = result?.emailsCount ?? 0;
    if (envoyes < invites) {
      showWarn(`${invites} invitation(s) créée(s), mais seulement ${envoyes} e-mail(s) envoyé(s) : relancez les participants depuis le suivi.`, 'Questionnaire publié');
    } else {
      showSuccess(`${invites} invitation(s) envoyée(s) par e-mail.`, 'Questionnaire publié');
    }

    // Redirect to responses view
    router.push({
      name: 'questionnaire_responses',
      params: { id: currentSurvey.value.uuid }
    });
  } catch (error: any) {
    showDanger(error?.response?.data?.detail || 'Une erreur est survenue lors de la publication.', 'Erreur de publication');
  }
}

// Initialize
onMounted(async () => {
  try {
    const list = await getAllDepartementsService();
    if (Array.isArray(list) && list.length > 0) {
      departements.value = list;
    } else if (userStore.departements && userStore.departements.length > 0) {
      departements.value = userStore.departements;
    }
  } catch (error) {
    console.warn('Could not fetch all departements, fallback to userStore:', error);
    if (userStore.departements && userStore.departements.length > 0) {
      departements.value = userStore.departements;
    }
  }

  const surveyId = route.params.id as string;

  if (surveyId && surveyId !== 'new') {
    isLoadingSurvey.value = true;
    hasError.value = false;
    try {
      await surveyStore.selectSurvey(surveyId);
    } catch (error) {
      console.error('Erreur lors du chargement du questionnaire :', error);
      hasError.value = true;
    } finally {
      isLoadingSurvey.value = false;
    }
  } else {
    // Create new survey
    console.log('Creating new survey');
    const newSurvey = await surveyStore.createSurvey('Nouveau questionnaire');
    if (newSurvey && newSurvey.uuid) {
      router.replace({ name: 'questionnaire_builder', params: { id: newSurvey.uuid } });
    }
  }
});
</script>

<style scoped>
@reference "../../assets/tailwind.css";

.section-menu,
.question-type-menu {
  @apply absolute right-0 mt-2 w-48 bg-white dark:bg-gray-800 rounded-lg shadow-lg border border-gray-200 dark:border-gray-700 z-50;
}

.menu-item {
  @apply flex items-center space-x-2 px-3 py-2 text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 transition-colors;
}
</style>

<template>
   <HeaderComponent
      icon="pi pi-pencil"
      titre="Construction du questionnaire"
      description="Concevez, configurez et publiez vos enquêtes d'évaluation"
    />

  <ErrorState v-if="hasError" />
  <ListSkeleton v-else-if="isLoadingSurvey" />
  <div v-else class="flex dark:bg-gray-900">
    <!-- Left Panel - Survey Structure -->
    <div class="w-80 bg-white dark:bg-gray-800 border-r border-gray-200 dark:border-gray-700 flex flex-col me-3">
      <!-- Survey Info -->
      <div class="p-4 border-b border-slate-200 dark:border-slate-700/80 bg-slate-50/50 dark:bg-slate-900/30 space-y-3">
        <div class="space-y-3">
          <ValidatedInput
            v-model="surveyTitle"
            name="survey-title"
            label="Titre du questionnaire"
            @blur="updateSurveyTitle"
            input-class="w-full font-semibold text-sm"
            placeholder="Titre du questionnaire..."
            compact
          />

          <ValidatedInput
            v-model="surveyDescription"
            name="survey-description"
            label="Description"
            type="textarea"
            @blur="updateSurveyDescription"
            input-class="w-full text-sm resize-none"
            placeholder="Description ou consignes (optionnelle)..."
            :rows="2"
            compact
          />

          <!-- Exception ValidatedInput : Select PrimeVue avec slots personnalisés (option et valeur), non pris en charge par ValidatedInput. -->
          <FormField label="Département ou portée" hint="Associez un département ou laissez vide pour tout l'établissement (réservé au super administrateur)">
            <Select
              v-model="surveyDepartementId"
              :options="departementOptions"
              optionLabel="label"
              optionValue="value"
              placeholder="Sélectionner..."
              class="w-full text-sm"
              @change="updateSurveyDepartement"
            >
              <template #value="slotProps">
                <div v-if="slotProps.value !== null && slotProps.value !== undefined" class="flex items-center gap-2">
                  <span
                    class="w-2.5 h-2.5 rounded-full shrink-0"
                    :style="{ backgroundColor: getDeptColor(slotProps.value) }"
                  ></span>
                  <span class="truncate text-sm font-semibold">{{ getDeptLabel(slotProps.value) }}</span>
                </div>
                <div v-else class="flex items-center gap-2 text-sm font-semibold text-slate-700 dark:text-slate-300">
                  <span class="w-2.5 h-2.5 rounded-full bg-slate-400 shrink-0"></span>
                  <span>{{ libelleGlobal }}</span>
                </div>
              </template>
              <template #option="slotProps">
                <div class="flex items-center gap-2 text-sm py-0.5">
                  <span
                    class="w-2.5 h-2.5 rounded-full shrink-0"
                    :style="{ backgroundColor: slotProps.option.couleur || '#64748b' }"
                  ></span>
                  <span :class="slotProps.option.value === null ? 'font-medium text-slate-600 dark:text-slate-400' : 'font-semibold text-slate-800 dark:text-slate-200'">
                    {{ slotProps.option.label }}
                  </span>
                </div>
              </template>
            </Select>
          </FormField>
        </div>

        <div class="pt-1 flex items-center gap-1.5 text-sm text-slate-500 dark:text-slate-400">
          <ClockIcon class="w-3.5 h-3.5 text-slate-400 shrink-0" />
          <span>Temps estimé : <strong class="text-slate-700 dark:text-slate-300 font-semibold">{{ formatEstimatedTime(estimatedTime) }}</strong></span>
        </div>
      </div>



      <!-- Sections List -->
      <div class="flex-1 overflow-y-auto">
        <div class="p-4">
          <div class="flex items-center justify-between mb-3">
            <h3 class="text-sm font-semibold text-gray-900 dark:text-white">Sections</h3>
            <Button @click="showSectionModal = true" severity="primary" class="text-sm">
              <PlusIcon class="w-3 h-3" />
            </Button>
          </div>

          <draggable v-model="sections" @end="onSectionReorder" handle=".section-handle" class="space-y-2">
            <div v-for="(section, index) in sections" :key="section.uuid" :class="[
              'border rounded-lg p-3 cursor-pointer transition-colors',
              currentSection?.uuid === section.uuid
                ? 'border-primary-300 bg-primary-50 dark:border-primary-600 dark:bg-primary-900'
                : 'border-gray-200 dark:border-gray-700 hover:border-gray-300 dark:hover:border-gray-600'
            ]" @click="selectSection(section)">
              <div class="flex items-center justify-between">
                <div class="flex items-center space-x-2 flex-1">
                  <div class="section-handle drag-handle">
                    <Bars3Icon class="w-4 h-4" />
                  </div>
                  <div class="flex-1">
                    <h4 class="text-sm font-medium text-gray-900 dark:text-white">
                      {{ section.title }}
                    </h4>
                    <p class="text-sm text-gray-500 dark:text-gray-400">
                      {{ section.questions.length }} question{{ section.questions.length > 1 ? 's' : '' }}
                    </p>
                  </div>
                </div>

                <ActionDropdown :iconOnly="true" :actions="actionsSection" :contextValue="section" button-label=""
                  button-icon="pi pi-cog" button-severity="secondary" />
              </div>

              <!-- Section Type Indicator -->
              <div v-if="section.typeSection === 'configurable' && section.opt" class="mt-2 flex items-center space-x-1">
                <Cog6ToothIcon class="w-3 h-3 text-blue-500" />
                <span class="text-sm text-blue-600 dark:text-blue-400">
                  {{ section.opt.elements?.length || 0 }} {{ section.opt.sourceLabel?.toLowerCase() }}
                </span>
              </div>
            </div>
          </draggable>
        </div>
      </div>

      <!-- Survey Settings -->
      <div class="p-4 border-t border-gray-200 dark:border-gray-700">
        <Button severity="secondary" @click="showSettings = true" class="w-full text-sm">
          <Cog6ToothIcon class="w-4 h-4" />
          Paramètres du questionnaire
        </Button>
        <Tag v-if="currentSurvey?.estModele" severity="info" value="Modèle" icon="pi pi-bookmark" />
        <Button v-if="currentSurvey && currentSurvey.status === 'draft' && !currentSurvey.estModele" @click="publishSurvey" severity="primary"
          class="w-full mt-2 text-sm">
          <RocketLaunchIcon class="w-4 h-4" />
          <span class="hidden sm:inline">Publier</span>
        </Button>
      </div>
    </div>

    <!-- Main Content - Question Builder -->
    <div class="flex-1 flex flex-col">
      <!-- Toolbar -->
      <div class="bg-white dark:bg-gray-800 border-b border-gray-200 dark:border-gray-700 p-4">
        <div class="flex items-center justify-between">
          <div class="flex items-center space-x-4">
            <h2 class="text-lg font-semibold text-gray-900 dark:text-white">
              {{ currentSection?.title || 'Sélectionnez une section' }}
            </h2>
            <span class="text-sm text-gray-500 dark:text-gray-400">
              {{ currentSection?.questions.length || 0 }} question{{ (currentSection?.questions.length || 0) > 1 ? 's' :
                '' }}
            </span>
          </div>
          <div class="flex items-center space-x-2">
            <Button @click="showPreview = true" severity="info">
              <EyeIcon class="w-4 h-4" />
              Aperçu
            </Button>
            <ActionDropdown :actions="questionTypes" button-label="Ajouter une question" button-icon="pi pi-plus"
              button-severity="primary" />
          </div>
        </div>
      </div>

      <!-- Questions Area -->
      <div class="flex-1 overflow-y-auto mt-3">
        <EmptyState v-if="!currentSection" :icon="DocumentTextIcon" title="Sélectionnez une section"
          description="Choisissez une section dans le panneau de gauche pour commencer à ajouter des questions." />

        <div v-else-if="currentSection.questions.length === 0" class="text-center py-6">
          <EmptyState :icon="QuestionMarkCircleIcon" title="Aucune question"
            description="Commencez par ajouter votre première question à cette section." />
          <ActionDropdown :actions="questionTypes" button-label="Ajouter une question" button-icon="pi pi-plus"
            button-severity="primary" size="small" />
        </div>

        <div v-else>
          <draggable v-model="currentSectionQuestions" @end="onQuestionReorder" handle=".question-handle"
            class="space-y-4">
            <QuestionEditor v-for="(question, index) in currentSectionQuestions" :key="question.uuid"
              :question="question" :section-id="currentSection.uuid" :index="index" :all-questions="allQuestions"
              :all-sections="sections" @update="updateQuestion" @delete="deleteQuestion"
              @duplicate="openDuplicateQuestionModal" />
          </draggable>
        </div>
      </div>
    </div>
  </div>

  <!-- Survey Settings Modal
  todo: a déclencher sur publication ??
  -->
  <!--  <SurveyPublishSettingsModal-->
  <!--      v-if="showSettings"-->
  <!--      :survey="currentSurvey"-->
  <!--      @close="showSettings = false"-->
  <!--      @update="updateSurveyPublishSettings"-->
  <!--  />-->

  <SurveySettingsModal v-if="showSettings" :survey="currentSurvey" @close="showSettings = false"
    @update="updateSurveySettings" />

  <!-- Preview Modal -->
  <SurveyPreviewModal v-if="showPreview" :uuid="currentSurvey.uuid" :sections="sections" @close="showPreview = false" />

  <!-- Section Configuration Modal -->
  <SectionConfigModal v-if="showSectionModal" :section="editingSection" :departement="currentSurvey?.departement" @close="closeSectionModal"
    @save="saveSection" />

  <!-- Publish Confirmation Modal -->
  <SurveyPublishModal
    v-if="showPublishModal"
    :survey="currentSurvey"
    :sections="sections"
    :estimated-time="estimatedTime"
    @close="showPublishModal = false"
    @confirm="confirmPublish"
  />

  <!-- Duplicate Section Modal -->
  <DuplicateSectionModal
    v-if="showDuplicateSectionModal && duplicatingSection"
    :section="duplicatingSection"
    @close="showDuplicateSectionModal = false; duplicatingSection = null"
    @confirm="confirmDuplicateSection"
  />

  <!-- Duplicate Question Modal -->
  <DuplicateQuestionModal
    v-if="showDuplicateQuestionModal && duplicatingQuestion"
    :question="duplicatingQuestion"
    @close="showDuplicateQuestionModal = false; duplicatingQuestion = null"
    @confirm="confirmDuplicateQuestion"
  />
</template>
