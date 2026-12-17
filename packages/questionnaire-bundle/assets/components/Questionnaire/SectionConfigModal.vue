<script setup lang="ts">
import { EmptyState, ErrorState, ListSkeleton, ValidatedInput, validationRules } from '@components';
import { computed, onMounted, ref, watch } from 'vue';
import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import {
  AcademicCapIcon,
  BuildingOfficeIcon,
  Cog6ToothIcon,
  CubeIcon,
  DocumentTextIcon,
  InformationCircleIcon,
  ListBulletIcon,
  Squares2X2Icon,
  UserGroupIcon
} from '@heroicons/vue/24/outline';
import type { ConfigurableElement, Section } from '@types';
import {
  getDepartementSemestresService,
  getSemestrePreviService,
  getEnseignementsService
} from '@requests';
import { getMiniSemestresService } from '@/service/questionnaire_service';
import { v4 as uuidv4 } from 'uuid';
import { DialogHeader, FormSection } from '../Form';

interface Props {
  section?: Section | null;
  departement?: any;
}

interface Emits {
  close: [];
  save: [section: Section];
}

const props = defineProps<Props>();
const emit = defineEmits<Emits>();

const sourceTypes = [
  { value: 'matiere', label: 'Matières', icon: AcademicCapIcon },
  { value: 'ressource', label: 'Ressources', icon: BuildingOfficeIcon },
  { value: 'sae', label: 'SAÉ', icon: CubeIcon },
  { value: 'previsionnel', label: 'Prévisionnels', icon: UserGroupIcon }
];

const localSection = ref<Section>({
  id: null,
  title: '',
  description: '',
  questions: [],
  typeSection: 'normal',
  uuid: uuidv4(),
  sortOrder: 0
});

const isEditing = computed(() => !!props.section);

const semestres = ref<any>({});
const isLoadingElements = ref(false);
const hasErrorElements = ref(false);
const availableElements = ref<ConfigurableElement[]>([]);

const targetDepartementId = computed(() => {
  if (props.departement) {
    if (typeof props.departement === 'object' && props.departement.id) {
      return props.departement.id;
    }
    return props.departement;
  }
  return localStorage.getItem('departement');
});

const semestresList = computed(() => {
  return Array.isArray(semestres.value) ? semestres.value : Object.values(semestres.value || {});
});

const loadSemestres = async () => {
  const deptId = targetDepartementId.value;
  if (deptId) {
    const res = await getDepartementSemestresService(deptId);
    semestres.value = res || [];
  } else {
    const res = await getMiniSemestresService();
    semestres.value = res?.member || res || [];
  }

  // Preselect semesters if none selected
  if (localSection.value.opt && (!localSection.value.opt.selectedSemesters || localSection.value.opt.selectedSemesters.length === 0)) {
    localSection.value.opt.selectedSemesters = semestresList.value.map((s: any) => s.id);
  }
};

const fetchElements = async () => {
  if (!localSection.value.opt) return;

  let semesters = localSection.value.opt.selectedSemesters || [];
  const sourceType = localSection.value.opt.sourceType;

  if (!sourceType) {
    availableElements.value = [];
    return;
  }

  // Get active academic year id
  const selectedAnneeUnivString = localStorage.getItem('selectedAnneeUniv');
  const anneeUnivId = selectedAnneeUnivString ? JSON.parse(selectedAnneeUnivString).id : null;

  // If no semesters selected, fetch for all semesters of the department
  if (semesters.length === 0) {
    semesters = semestresList.value.map((s: any) => s.id);
  }

  if (semesters.length === 0) {
    availableElements.value = [];
    return;
  }

  isLoadingElements.value = true;
  hasErrorElements.value = false;
  try {
    if (sourceType === 'previsionnel') {
      const responses = await Promise.all(
        semesters.map(async (semId) => {
          try {
            const data = await getSemestrePreviService(semId, anneeUnivId);
            return (data?.[0] ?? []).map((item: any) => ({
              ...item,
              semId: semId
            }));
          } catch (err) {
            console.error(`Erreur lors de la récupération des prévisionnels pour le semestre ${semId}:`, err);
            return [];
          }
        })
      );
      const allPrevis = responses.flat().filter(Boolean);

      availableElements.value = allPrevis.map((item: any) => {
        const name = item.intervenant
          ? `${item.libelleEnseignement} (${item.intervenant})`
          : item.libelleEnseignement;
        // Ligne de prévisionnel : un enseignement assuré par un intervenant (résultats diffusés à cet intervenant).
        return {
          id: `previsionnel-${item.id}`,
          name: name,
          code: item.codeEnseignement,
          semesters: [item.semId],
          enseignementId: item.idEnseignement,
          personnelId: item.idPersonnel,
        };
      });
    } else {
      // matiere, ressource, sae
      const responses = await Promise.all(
        semesters.map(async (semId) => {
          try {
            const params = {
              semestre: semId,
              anneeUniversitaire: anneeUnivId
            };
            const data = await getEnseignementsService(params);
            return (data || []).map((item: any) => ({
              ...item,
              semId: semId
            }));
          } catch (err) {
            console.error(`Erreur lors de la récupération des enseignements pour le semestre ${semId}:`, err);
            return [];
          }
        })
      );
      const allEnseignements = responses.flat().filter(Boolean);
      const filtered = allEnseignements.filter((item: any) => item.type === sourceType);

      // Identifiant réel de l'enseignement : la diffusion des résultats retrouve ses intervenants.
      availableElements.value = filtered.map((item: any) => ({
        id: `enseignement-${item.id}`,
        name: item.libelle,
        code: item.codeEnseignement,
        semesters: [item.semId],
        enseignementId: item.id,
      }));
    }

    // Preselect all available elements if elements array is empty
    if (availableElements.value.length > 0 && (!localSection.value.opt.elements || localSection.value.opt.elements.length === 0)) {
      localSection.value.opt.elements = availableElements.value.map(versElement);
    }
  } catch (error) {
    console.error('Erreur lors du chargement des éléments configurables:', error);
    hasErrorElements.value = true;
  } finally {
    isLoadingElements.value = false;
  }
};

const selectAllElements = () => {
  if (!localSection.value.opt) return;
  localSection.value.opt.elements = availableElements.value.map(versElement);
};

const deselectAllElements = () => {
  if (!localSection.value.opt) return;
  localSection.value.opt.elements = [];
};

/** Élément enregistré dans la section (identifiant stable, enseignement et intervenant éventuels). */
const versElement = (avail: ConfigurableElement) => ({
  id: avail.id,
  name: avail.name,
  code: avail.code,
  semesters: avail.semesters || [],
  enseignementId: avail.enseignementId ?? null,
  personnelId: avail.personnelId ?? null,
});

// Comparaison par identifiant : plusieurs lignes de prévisionnel partagent le même code d'enseignement.
const isElementSelected = (avail: ConfigurableElement) =>
  !!localSection.value.opt?.elements?.some(el => el.id === avail.id);

const toggleElementSelection = (avail: ConfigurableElement) => {
  if (!localSection.value.opt) return;
  if (!localSection.value.opt.elements) {
    localSection.value.opt.elements = [];
  }

  const index = localSection.value.opt.elements.findIndex(el => el.id === avail.id);

  if (index > -1) {
    localSection.value.opt.elements.splice(index, 1);
  } else {
    localSection.value.opt.elements.push(versElement(avail));
  }
};

const customElements = computed(() => {
  if (!localSection.value.opt?.elements) return [];
  return localSection.value.opt.elements.filter(el => {
    if (el.isCustom) return true;
    const matchesAvail = availableElements.value.some(avail => {
      if (avail.code && el.code) return avail.code === el.code;
      return avail.name === el.name;
    });
    return !matchesAvail;
  });
});

function addCustomElement() {
  if (!localSection.value.opt) return;
  if (!localSection.value.opt.elements) {
    localSection.value.opt.elements = [];
  }
  localSection.value.opt.elements.push({
    id: uuidv4(),
    name: '',
    code: '',
    semesters: [],
    isCustom: true
  });
}

function removeCustomElement(element: ConfigurableElement) {
  if (!localSection.value.opt?.elements) return;
  const index = localSection.value.opt.elements.indexOf(element);
  if (index > -1) {
    localSection.value.opt.elements.splice(index, 1);
  }
}

// Watch for section type changes and initialize configurable object
watch(() => localSection.value.typeSection, async (newType) => {
  if (newType === 'configurable') {
    if (!localSection.value.opt) {
      localSection.value.opt = {
        sourceType: 'previsionnel',
        sourceLabel: 'Prévisionnels',
        elements: [],
        titleTemplate: 'Évaluation de {element}',
        selectedSemesters: []
      };
    }
    await loadSemestres();
    await fetchElements();
  }
});

watch(
  () => localSection.value.opt?.selectedSemesters,
  async () => {
    if (!localSection.value.opt) return;
    await fetchElements();
  },
  { deep: true }
);

watch(
  () => localSection.value.opt?.sourceType,
  async (newType, oldType) => {
    if (!localSection.value.opt) return;
    if (newType !== oldType) {
      await fetchElements();
    }
  }
);

function selectSourceType(sourceType: string) {
  if (!localSection.value.opt) {
    localSection.value.opt = {
      sourceType: sourceType as any,
      sourceLabel: '',
      elements: [],
      titleTemplate: 'Évaluation de {element}',
      selectedSemesters: semestresList.value.map(item => item.id)
    };
  } else {
    localSection.value.opt.sourceType = sourceType as any;
    localSection.value.opt.elements = [];
  }

  // Set default label
  const selectedType = sourceTypes.find(t => t.value === sourceType);
  if (selectedType && sourceType !== 'custom') {
    localSection.value.opt.sourceLabel = selectedType.label;
  }
}

const selectAllSemestres = () => {
  if (!localSection.value.opt) return;
  localSection.value.opt.selectedSemesters = semestresList.value.map(item => item.id);
};

function generateSectionTitle(elementName: string): string {
  if (!localSection.value.opt?.titleTemplate) return elementName;
  return localSection.value.opt.titleTemplate.replace('{element}', elementName);
}

function saveSection() {
  if (!localSection.value.title.trim()) return;

  if (!localSection.value.uuid) {
    localSection.value.uuid = uuidv4();
  }

  if (localSection.value.typeSection === 'normal') {
    delete localSection.value.opt;
  } else if (localSection.value.typeSection === 'configurable' && localSection.value.opt) {
    (localSection.value.opt as any).repeat_source = localSection.value.opt.sourceType;
  }

  emit('save', { ...localSection.value });
}

onMounted(async () => {
  if (props.section) {
    localSection.value = { ...props.section };

    if (localSection.value.typeSection === 'configurable') {
      if (!localSection.value.opt) {
        localSection.value.opt = {
          sourceType: 'previsionnel',
          sourceLabel: 'Prévisionnels',
          elements: [],
          titleTemplate: 'Évaluation de {element}',
          selectedSemesters: []
        };
      }
      await loadSemestres();
      await fetchElements();
    }
  }
});
</script>
<template>
  <Dialog
    :style="{ width: '92vw', maxWidth: '850px' }"
    :visible="true"
    :modal="true"
    :closable="true"
    :draggable="false"
    @update:visible="$emit('close')"
  >
    <template #header>
      <DialogHeader
        :icon="Cog6ToothIcon"
        :title="isEditing ? 'Modifier la section' : 'Configuration de la section'"
        subtitle="Définissez le type, les informations générales et les éléments évalués"
      />
    </template>

    <form @submit.prevent="saveSection" class="q-form">
      <!-- Section Type -->
      <FormSection :icon="Squares2X2Icon" tone="blue" title="Type de section" subtitle="Choisissez comment cette section est structurée">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <div
            :class="['q-choice', localSection.typeSection === 'normal' && 'q-choice-active']"
            role="button" tabindex="0" :aria-pressed="(localSection.typeSection === 'normal') ? 'true' : 'false'"
              @keydown.enter.prevent="localSection.typeSection = 'normal'" @keydown.space.prevent="localSection.typeSection = 'normal'"
              @click="localSection.typeSection = 'normal'"
          >
            <DocumentTextIcon class="w-5 h-5 text-primary-600 dark:text-primary-400 shrink-0 mt-0.5" />
            <div>
              <span class="q-choice-title">Section normale</span>
              <span class="q-choice-desc block">Section standard avec questions fixes posées une seule fois</span>
            </div>
          </div>

          <div
            :class="['q-choice', localSection.typeSection === 'configurable' && 'q-choice-active']"
            role="button" tabindex="0" :aria-pressed="(localSection.typeSection === 'configurable') ? 'true' : 'false'"
              @keydown.enter.prevent="localSection.typeSection = 'configurable'" @keydown.space.prevent="localSection.typeSection = 'configurable'"
              @click="localSection.typeSection = 'configurable'"
          >
            <Cog6ToothIcon class="w-5 h-5 text-primary-600 dark:text-primary-400 shrink-0 mt-0.5" />
            <div>
              <span class="q-choice-title">Section configurable</span>
              <span class="q-choice-desc block">Section répétée dynamiquement pour chaque élément d'une liste</span>
            </div>
          </div>
        </div>
      </FormSection>

      <!-- Basic Section Info -->
      <FormSection :icon="DocumentTextIcon" tone="slate" title="Informations générales">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <ValidatedInput
            v-model="localSection.title"
            name="section-title"
            label="Titre de la section"
            :rules="[validationRules.required]"
            placeholder="Ex: Évaluation pédagogique"
            compact
          />

          <div v-if="localSection.typeSection === 'configurable' && localSection.opt">
            <ValidatedInput
              v-model="localSection.opt.titleTemplate"
              name="section-title-template"
              label="Modèle de titre dynamique"
              help-text="Utilisez {element} pour insérer automatiquement le nom"
              placeholder="Évaluation de {element}"
              compact
            />
          </div>
        </div>

        <ValidatedInput
          v-model="localSection.description"
          name="section-description"
          label="Description (optionnelle)"
          type="textarea"
          :rows="3"
          placeholder="Précisez le contexte ou les consignes pour cette section..."
          compact
        />
      </FormSection>

      <!-- Configurable Section Settings -->
      <FormSection
        v-if="localSection.typeSection === 'configurable' && localSection.opt"
        :icon="ListBulletIcon"
        tone="purple"
        title="Configuration des éléments à évaluer"
        subtitle="Sélectionnez les matières, ressources, SAÉ ou prévisionnels concernés"
      >
        <!-- Source Type Selection -->
        <div>
          <p class="q-label">Type d'éléments</p>
          <div class="grid grid-cols-2 md:grid-cols-4 gap-2.5">
            <div
              v-for="sourceType in sourceTypes"
              :key="sourceType.value"
              :class="[
                'p-3 rounded-xl border text-center cursor-pointer transition-all flex flex-col items-center justify-center gap-1.5 shadow-2xs',
                localSection.opt?.sourceType === sourceType.value
                  ? 'bg-primary-50/70 dark:bg-primary-950/40 border-primary-400 dark:border-primary-700 text-primary-700 dark:text-primary-300 font-semibold'
                  : 'bg-white dark:bg-slate-800 border-slate-200 dark:border-slate-700/80 text-slate-700 dark:text-slate-300 hover:border-slate-300 dark:hover:border-slate-600'
              ]"
              role="button" tabindex="0" :aria-pressed="(localSection.opt?.sourceType === sourceType.value) ? 'true' : 'false'"
              @keydown.enter.prevent="selectSourceType(sourceType.value)" @keydown.space.prevent="selectSourceType(sourceType.value)"
              @click="selectSourceType(sourceType.value)"
            >
              <component :is="sourceType.icon" class="w-5 h-5" />
              <span class="text-sm">{{ sourceType.label }}</span>
            </div>
          </div>
        </div>

        <!-- Elements Management -->
        <div v-if="localSection.opt?.sourceType" class="space-y-4 pt-2">
          <!-- Sélecteur de semestres -->
          <div>
            <div class="flex items-center justify-between gap-2 mb-2">
              <p class="q-label !mb-0">Filtrer par semestre</p>
              <div class="flex items-center gap-3 text-sm">
                <button type="button" class="font-semibold text-primary-600 dark:text-primary-400 hover:underline border-0 bg-transparent cursor-pointer" @click="selectAllSemestres()">
                  Tout sélectionner
                </button>
                <span class="text-slate-300 dark:text-slate-600">|</span>
                <button type="button" class="text-slate-500 dark:text-slate-400 hover:underline border-0 bg-transparent cursor-pointer" @click="localSection.opt.selectedSemesters = []">
                  Effacer
                </button>
              </div>
            </div>

            <div class="flex flex-wrap items-center gap-2 p-2.5 rounded-xl border border-slate-200 dark:border-slate-700/80 bg-white dark:bg-slate-800">
              <!-- Exception ValidatedInput : sélection en puces (chips) cliquables, design non couvert par ValidatedInput. -->
              <label
                v-for="semestre in semestresList"
                :key="semestre.id"
                :class="[
                  'px-3 py-1.5 rounded-lg border text-sm font-medium cursor-pointer transition-all flex items-center gap-2 select-none',
                  localSection.opt.selectedSemesters?.includes(semestre.id)
                    ? 'bg-primary-50 dark:bg-primary-950/60 border-primary-300 dark:border-primary-700 text-primary-700 dark:text-primary-300 font-semibold'
                    : 'bg-slate-50 dark:bg-slate-900/40 border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-400 hover:border-slate-300'
                ]"
              >
                <input
                  type="checkbox"
                  :value="semestre.id"
                  v-model="localSection.opt.selectedSemesters"
                  class="q-check !w-3.5 !h-3.5"
                />
                <span>{{ semestre.libelle }}</span>
              </label>
            </div>
          </div>

          <!-- Checklist of API Elements -->
          <div>
            <div class="flex items-center justify-between gap-2 mb-2">
              <p class="q-label !mb-0">Éléments disponibles à évaluer</p>
              <div v-if="availableElements.length > 0" class="flex items-center gap-3 text-sm">
                <button type="button" class="font-semibold text-primary-600 dark:text-primary-400 hover:underline border-0 bg-transparent cursor-pointer" @click="selectAllElements">
                  Tout sélectionner
                </button>
                <span class="text-slate-300 dark:text-slate-600">|</span>
                <button type="button" class="text-slate-500 dark:text-slate-400 hover:underline border-0 bg-transparent cursor-pointer" @click="deselectAllElements">
                  Effacer
                </button>
              </div>
            </div>

            <ErrorState v-if="hasErrorElements" compact :show-navigation="false" />
            <ListSkeleton v-else-if="isLoadingElements" />

            <EmptyState v-else-if="availableElements.length === 0" compact icon="pi pi-inbox" title="Aucun élément disponible" description="Aucun élément pour les semestres sélectionnés." />

            <div v-else class="grid grid-cols-1 md:grid-cols-2 gap-2 max-h-60 overflow-y-auto border border-slate-200 dark:border-slate-700/80 rounded-xl p-3 bg-white dark:bg-slate-800">
              <!-- Exception ValidatedInput : cartes sélectionnables avec code, design non couvert par ValidatedInput. -->
              <label
                v-for="avail in availableElements" 
                :key="avail.id" 
                :class="[
                  'flex items-start gap-2.5 p-2.5 rounded-lg border text-sm cursor-pointer transition-colors',
                  isElementSelected(avail)
                    ? 'bg-primary-50/50 dark:bg-primary-950/30 border-primary-200 dark:border-primary-800/60'
                    : 'border-transparent hover:bg-slate-50 dark:hover:bg-slate-700/50'
                ]"
              >
                <input 
                  type="checkbox" 
                  :checked="isElementSelected(avail)" 
                  @change="toggleElementSelection(avail)"
                  class="q-check mt-0.5"
                />
                <div class="flex-1 min-w-0">
                  <span class="font-medium text-slate-900 dark:text-white block truncate">{{ avail.name }}</span>
                  <span v-if="avail.code" class="inline-block mt-0.5 text-sm px-1.5 py-0.5 bg-slate-100 dark:bg-slate-700 text-slate-600 dark:text-slate-300 rounded font-mono">{{ avail.code }}</span>
                </div>
              </label>
            </div>
          </div>

          <!-- Custom / Manually Added Elements -->
          <div class="pt-3 border-t border-slate-200 dark:border-slate-700/80">
            <div class="flex items-center justify-between gap-3 mb-2">
              <p class="q-label !mb-0">Éléments personnalisés / manuels</p>
              <Button
                type="button"
                severity="secondary"
                outlined
                size="small"
                icon="pi pi-plus"
                label="Ajouter un élément"
                @click="addCustomElement"
              />
            </div>

            <EmptyState v-if="customElements.length === 0" compact icon="pi pi-plus-circle" title="Aucun élément personnalisé" />
            <div v-else class="space-y-2 max-h-48 overflow-y-auto pr-1">
              <div
                v-for="element in customElements"
                :key="element.id"
                class="flex items-center gap-2 p-2.5 border border-slate-200 dark:border-slate-700/80 rounded-xl bg-white dark:bg-slate-800"
              >
                <div class="flex-1 grid grid-cols-1 sm:grid-cols-2 gap-2">
                  <ValidatedInput
                    v-model="element.name"
                    :name="`element-nom-${element.id}`"
                    placeholder="Nom de l'élément"
                    :rules="[validationRules.required]"
                    :input-attrs="{ 'aria-label': 'Nom de l\'élément' }"
                    compact
                  />
                  <ValidatedInput
                    v-model="element.code"
                    :name="`element-code-${element.id}`"
                    placeholder="Code (optionnel)"
                    :input-attrs="{ 'aria-label': 'Code de l\'élément' }"
                    compact
                  />
                </div>
                <Button
                  severity="danger"
                  text
                  rounded
                  icon="pi pi-times"
                  aria-label="Supprimer"
                  @click="removeCustomElement(element)"
                />
              </div>
            </div>
          </div>

          <!-- Preview -->
          <div v-if="localSection.opt?.elements?.length > 0" class="q-callout q-callout-info">
            <InformationCircleIcon class="w-4 h-4 shrink-0 mt-0.5" />
            <div class="space-y-1">
              <p class="font-semibold">Aperçu des sections générées ({{ localSection.opt.elements.length }})</p>
              <div v-for="element in localSection.opt.elements.slice(0, 3)" :key="element.id" class="text-sm">
                • {{ generateSectionTitle(element.name) }}
              </div>
              <div v-if="localSection.opt?.elements?.length > 3" class="text-sm opacity-80">
                ... et {{ localSection.opt.elements.length - 3 }} autres sections
              </div>
            </div>
          </div>
        </div>
      </FormSection>

      <!-- Actions -->
      <div class="q-actions">
        <Button severity="secondary" outlined type="button" label="Annuler" @click="$emit('close')" />
        <Button type="submit" icon="pi pi-check" :label="isEditing ? 'Mettre à jour' : 'Créer la section'" />
      </div>
    </form>
  </Dialog>
</template>
