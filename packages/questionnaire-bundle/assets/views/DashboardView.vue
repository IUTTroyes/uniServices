<script setup lang="ts">
import { ref, onMounted, computed } from 'vue';
import DashboardStudent from '../components/Dashboard/DashboardStudent.vue';
import DashboardAdmin from '../components/Dashboard/DashboardAdmin.vue';
import { useSurveyStore } from '@/stores/survey';
import { useUsersStore } from '@stores';
import { EmptyState, HeaderComponent } from '@components';
import Button from 'primevue/button';
import { hasPermission } from '@utils/permissions';

const userStore = useUsersStore();
const surveyStore = useSurveyStore();

const activeTab = ref<'admin' | 'teacher'>('admin');

// Pilotage : mêmes rôles que côté serveur (QuestionnaireAccess).
const isQualiteUser = computed(() => hasPermission('canManageQuestionnaires'));
const isTeacherUser = computed(() => hasPermission('isEnseignant'));
const isStudentUser = computed(() => hasPermission('isEtudiant'));

const canSwitchViews = computed(() => isQualiteUser.value && isTeacherUser.value);

const currentView = computed(() => {
  if (canSwitchViews.value) {
    return activeTab.value;
  }
  if (isQualiteUser.value) return 'admin';
  if (isTeacherUser.value) return 'teacher';
  if (isStudentUser.value) return 'student';
  return null;
});

const description = computed(() => currentView.value === 'admin'
  ? 'Pilotez les enquêtes de votre département et suivez la participation.'
  : 'Votre avis compte pour améliorer les formations : retrouvez ici les questionnaires qui vous sont adressés.');

// Initialization
onMounted(async () => {
  // Load data from state stores for child components
  await surveyStore.loadQuestionnaires();
});
</script>
<template>
  <div class="min-h-screen space-y-6">
    <HeaderComponent
      icon="pi pi-chart-bar"
      color="blue"
      :show-back="false"
      titre="Portail Évaluation & Qualité"
      :description="description"
    >
      <template #actions>
        <!-- Sélecteur de vue pour les enseignants ayant également un rôle de pilotage qualité / chef de département -->
        <div v-if="canSwitchViews" class="flex items-center gap-1.5 bg-slate-100 dark:bg-slate-800 p-1 rounded-xl border border-slate-200 dark:border-slate-700">
          <Button
            type="button"
            size="small"
            :severity="activeTab === 'admin' ? 'primary' : 'secondary'"
            :text="activeTab !== 'admin'"
            icon="pi pi-chart-pie"
            label="Pilotage Qualité"
            class="text-sm !py-1 !px-2.5 font-semibold"
            @click="activeTab = 'admin'"
          />
          <Button
            type="button"
            size="small"
            :severity="activeTab === 'teacher' ? 'primary' : 'secondary'"
            :text="activeTab !== 'teacher'"
            icon="pi pi-user"
            label="Mes questionnaires"
            class="text-sm !py-1 !px-2.5 font-semibold"
            @click="activeTab = 'teacher'"
          />
        </div>
      </template>
    </HeaderComponent>

    <div class="space-y-6">
      <DashboardAdmin v-if="currentView === 'admin'" />
      <!-- Questionnaires à remplir : étudiants et personnels invités -->
      <DashboardStudent v-else-if="currentView === 'teacher' || currentView === 'student'" />
      <EmptyState
        v-else
        icon="pi pi-info-circle"
        title="Aucun tableau de bord disponible"
        description="Aucun tableau de bord n’est disponible avec vos responsabilités actuelles. Vous pouvez consulter les questionnaires depuis le menu."
      />
    </div>
  </div>
</template>
