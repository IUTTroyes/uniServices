<script setup lang="ts">
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import Menu from 'primevue/menu';
import { useConfirmation } from '@composables/useConfirmation';
import { showDanger, showSuccess } from '@helpers/toast.js';
import { hasPermission } from '@utils/permissions';
import { useSurveyStore } from '@/stores/survey';
import { enregistrerModeleService, exportExcelService } from '@/service/questionnaire_service';
import SurveyPreviewModal from '@/components/Questionnaire/SurveyPreviewModal.vue';
import DuplicateSurveyModal from '@/components/Questionnaire/DuplicateSurveyModal.vue';

/**
 * Actions d'un questionnaire dans les listes : les actions principales dépendent de son état, les autres sont dans le
 * menu. Le serveur reste seul juge des droits.
 */
const props = defineProps<{ survey: any }>();
const emit = defineEmits<{ changed: [] }>();

const router = useRouter();
const surveyStore = useSurveyStore();
const { confirmer } = useConfirmation();

const TONS = {
  emerald: 'text-emerald-700 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-950/40 hover:bg-emerald-100 dark:hover:bg-emerald-900/60 border-emerald-300 dark:border-emerald-800',
  purple: 'text-purple-700 dark:text-purple-300 bg-purple-50 dark:bg-purple-950/40 hover:bg-purple-100 dark:hover:bg-purple-900/60 border-purple-300 dark:border-purple-800',
  blue: 'text-blue-700 dark:text-blue-300 bg-blue-50 dark:bg-blue-950/40 hover:bg-blue-100 dark:hover:bg-blue-900/60 border-blue-300 dark:border-blue-800',
  orange: 'text-orange-700 dark:text-orange-300 bg-orange-50 dark:bg-orange-950/40 hover:bg-orange-100 dark:hover:bg-orange-900/60 border-orange-300 dark:border-orange-800',
};

const peutGerer = computed(() => hasPermission('canManageQuestionnaires'));
const statut = computed(() => props.survey.status ?? 'draft');
const vers = (name: string) => ({ name, params: { id: props.survey.uuid } });

const principales = computed(() => {
  const modifier = { libelle: 'Modifier', icone: 'pi pi-pencil', ton: 'orange' as const, to: vers('questionnaire_builder'), gestion: true };
  const resultats = { libelle: 'Résultats', icone: 'pi pi-chart-pie', ton: 'purple' as const, to: vers('questionnaire_analytics') };
  const actions = {
    draft: [modifier],
    published: [
      { libelle: 'Suivi & Relances', icone: 'pi pi-users', ton: 'emerald' as const, to: vers('questionnaire_responses'), gestion: true },
      resultats,
    ],
    closed: [
      resultats,
      { libelle: 'Diffusion', icone: 'pi pi-share-alt', ton: 'blue' as const, to: vers('questionnaire_diffusion'), gestion: true },
    ],
  }[statut.value as 'draft' | 'published' | 'closed'] ?? [];

  return actions.filter((a: any) => !a.gestion || peutGerer.value);
});

const menu = ref();
const apercu = ref(false);
const duplication = ref(false);

const aller = (name: string) => () => router.push(vers(name));
const options = computed(() => {
  const liste: any[] = [{ label: 'Aperçu', icon: 'pi pi-eye', command: () => { apercu.value = true; } }];
  if (statut.value === 'closed' && peutGerer.value) {
    liste.push(
      { label: 'Réponses', icon: 'pi pi-comments', command: aller('questionnaire_responses') },
      { label: 'Modération des commentaires', icon: 'pi pi-shield', command: aller('questionnaire_moderation') },
    );
  }
  if (statut.value !== 'draft') {
    liste.push({ label: 'Exporter (Excel)', icon: 'pi pi-download', command: exporter });
  }
  if (statut.value === 'draft' && peutGerer.value && !props.survey.estModele) {
    liste.push({ label: 'Matières à confirmer', icon: 'pi pi-check-square', command: aller('questionnaire_confirmations') });
  }
  if (statut.value !== 'closed' && peutGerer.value && !props.survey.estModele) {
    liste.push({ label: 'Tuteurs d\'entreprise', icon: 'pi pi-briefcase', command: aller('questionnaire_tuteurs') });
  }
  if (peutGerer.value) {
    liste.push(
      { label: 'Dupliquer', icon: 'pi pi-copy', command: () => { duplication.value = true; } },
      { label: 'Enregistrer comme modèle', icon: 'pi pi-bookmark', command: enregistrerCommeModele },
      { separator: true },
      { label: 'Supprimer', icon: 'pi pi-trash', command: supprimer },
    );
  }
  return liste;
});

async function exporter() {
  try {
    await exportExcelService(props.survey.uuid);
  } catch (e) {
    showDanger(`Les résultats de « ${props.survey.title} » n'ont pas pu être exportés.`, 'Export impossible');
  }
}

async function enregistrerCommeModele() {
  const ok = await confirmer({
    titre: 'Enregistrer comme modèle',
    message: `Une copie de « ${props.survey.title} » (sections et questions) rejoindra la bibliothèque de modèles du département.`,
    libelle: 'Enregistrer',
  });
  if (!ok) return;
  try {
    await enregistrerModeleService(props.survey.uuid, { title: props.survey.title });
  } catch (e) {
    // apiCall a affiché l'erreur.
  }
}

async function dupliquer({ newTitle }: { newTitle: string }) {
  try {
    const copie = await surveyStore.duplicateSurvey(props.survey.uuid, newTitle);
    duplication.value = false;
    showSuccess(`« ${copie?.title || newTitle} » et ses paramètres ont été dupliqués.`, 'Questionnaire dupliqué');
    emit('changed');
  } catch (error) {
    console.error('Failed to duplicate survey:', error);
    showDanger('Une erreur est survenue lors de la duplication.', 'Erreur');
  }
}

async function supprimer() {
  const ok = await confirmer({
    titre: 'Supprimer le questionnaire',
    message: `Supprimer définitivement « ${props.survey.title} » et toutes ses réponses ?`,
    libelle: 'Supprimer',
    danger: true,
  });
  if (!ok) return;
  try {
    await surveyStore.deleteSurvey(props.survey.uuid);
    emit('changed');
  } catch (e) {
    // apiCall a déjà affiché l'erreur du serveur.
  }
}
</script>

<template>
  <div class="inline-flex items-center justify-end gap-1.5 whitespace-nowrap">
    <router-link
      v-for="action in principales"
      :key="action.libelle"
      :to="action.to"
      class="inline-flex items-center gap-1 px-2.5 py-1 text-sm font-semibold rounded-lg border transition-colors focus:outline-none focus:ring-2 focus:ring-primary-500"
      :class="TONS[action.ton]"
    >
      <i :class="[action.icone, 'text-sm']" aria-hidden="true"></i>
      <span>{{ action.libelle }}</span>
    </router-link>
    <router-link
      v-if="statut === 'published' && peutGerer"
      :to="vers('questionnaire_builder')"
      v-tooltip.top="'Modifier le questionnaire'"
      aria-label="Modifier le questionnaire"
      class="inline-flex p-1.5 rounded-lg border transition-colors focus:outline-none focus:ring-2 focus:ring-primary-500"
      :class="TONS.orange"
    >
      <i class="pi pi-pencil text-sm" aria-hidden="true"></i>
    </router-link>
    <Button icon="pi pi-ellipsis-v" severity="secondary" text size="small" aria-label="Plus d'options" aria-haspopup="true" @click="menu.toggle($event)" />
    <Menu ref="menu" :model="options" popup />

    <SurveyPreviewModal v-if="apercu" :survey="survey" @close="apercu = false" />
    <DuplicateSurveyModal v-if="duplication" :survey="survey" @close="duplication = false" @confirm="dupliquer" />
  </div>
</template>
