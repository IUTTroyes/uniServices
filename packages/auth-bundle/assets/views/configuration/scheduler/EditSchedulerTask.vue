<script setup lang="ts">
import { ref, onMounted, computed } from 'vue';
import { useRouter, useRoute } from 'vue-router';
import { getSchedulerCommandsService, getSchedulerTaskService, createSchedulerTaskService, updateSchedulerTaskService } from '@/service/schedulerService';
import { useToast } from 'primevue/usetoast';
import { ListSkeleton, ValidatedInput, validationRules } from '@components';

const router = useRouter();
const route = useRoute();
const toast = useToast();

const isEdit = computed(() => !!route.params.id);
const loading = ref(false);
const saving = ref(false);

const task = ref({
  name: '',
  description: '',
  command: '',
  arguments: [] as string[],
  cronExpression: '0 0 * * *',
  active: true
});

const argumentsText = ref('');
const availableCommands = ref<any[]>([]);
const commandOptions = computed(() => availableCommands.value.map(c => ({ label: c.name, value: c.name })));
const commandDescription = computed(() => availableCommands.value.find(c => c.name === task.value.command)?.description ?? '');

const formErrors = ref<Record<string, string | null>>({});
const formValid = computed(() => Object.values(formErrors.value).every(error => error === null));
const handleValidation = (field: string, result: { isValid: boolean; errorMessage: string | null }) => {
  formErrors.value = { ...formErrors.value, [field]: result.isValid ? null : result.errorMessage };
};

// Presets pour l'expression Cron
const cronPresets = [
  { label: 'Toutes les minutes', value: '* * * * *' },
  { label: 'Toutes les 5 minutes', value: '*/5 * * * *' },
  { label: 'Toutes les heures', value: '0 * * * *' },
  { label: 'Tous les jours à minuit', value: '0 0 * * *' },
  { label: 'Tous les jours à 2h du matin', value: '0 2 * * *' },
  { label: 'Tous les lundis à minuit', value: '0 0 * * 1' }
];

const loadAvailableCommands = async () => {
  try {
    availableCommands.value = await getSchedulerCommandsService();
  } catch (error) {
    toast.add({
      severity: 'error',
      summary: 'Erreur',
      detail: 'Impossible de charger la liste des commandes disponibles.',
      life: 3000
    });
  }
};

const loadTask = async () => {
  if (!isEdit.value) return;
  loading.value = true;
  try {
    const data = await getSchedulerTaskService(route.params.id);
    task.value = {
      name: data.name || '',
      description: data.description || '',
      command: data.command || '',
      arguments: data.arguments || [],
      cronExpression: data.cronExpression || '0 0 * * *',
      active: data.active !== false
    };
    argumentsText.value = (data.arguments || []).join(' ');
  } catch (error) {
    toast.add({
      severity: 'error',
      summary: 'Erreur',
      detail: 'Impossible de charger la tâche planifiée.',
      life: 3000
    });
    router.push('/auth/configuration/scheduler');
  } finally {
    loading.value = false;
  }
};

const setCronPreset = (expr: string) => {
  task.value.cronExpression = expr;
};

const saveTask = async () => {
  if (!formValid.value) return;

  saving.value = true;

  // Process arguments text into array of strings
  const parsedArgs = argumentsText.value.trim() 
    ? argumentsText.value.trim().split(/\s+/)
    : [];

  const payload = {
    name: task.value.name,
    description: task.value.description,
    command: task.value.command,
    arguments: parsedArgs,
    cronExpression: task.value.cronExpression,
    active: task.value.active
  };

  try {
    if (isEdit.value) {
      await updateSchedulerTaskService(route.params.id, payload);
    } else {
      await createSchedulerTaskService(payload);
    }
    
    // Attendre un peu avant redirection
    setTimeout(() => {
      router.push('/auth/configuration/scheduler');
    }, 1000);
  } catch {
    // Erreur affichée par apiCall.
  } finally {
    saving.value = false;
  }
};

onMounted(async () => {
  await Promise.all([
    loadAvailableCommands(),
    loadTask()
  ]);
});
</script>

<template>
  <div class="h-full p-4 max-w-4xl mx-auto">

    <div class="flex items-center gap-4 mb-6">
      <Button icon="pi pi-arrow-left" severity="secondary" rounded @click="router.push('/auth/configuration/scheduler')" />
      <div>
        <h1 class="text-2xl font-bold text-slate-800 dark:text-white flex items-center gap-2">
          <i class="pi pi-calendar text-primary text-3xl"></i>
          {{ isEdit ? 'Modifier la tâche' : 'Nouvelle tâche planifiée' }}
        </h1>
        <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">
          {{ isEdit ? 'Modifiez la configuration de la tâche en BDD.' : 'Ajoutez une nouvelle commande Symfony au planificateur.' }}
        </p>
      </div>
    </div>

    <ListSkeleton v-if="loading" />

    <div v-else class="card p-6 bg-white dark:bg-slate-900 rounded-xl border border-slate-200 dark:border-slate-800 shadow-sm flex flex-col gap-6">
      <ValidatedInput
        v-model="task.name"
        name="name"
        label="Nom de la tâche"
        placeholder="Ex: Relance des Questionnaires de fin d'année"
        :rules="[validationRules.required]"
        compact
        @validation="result => handleValidation('name', result)"
      />

      <ValidatedInput
        v-model="task.description"
        name="description"
        label="Description"
        type="textarea"
        :rows="3"
        placeholder="Saisissez une courte description de son rôle..."
        compact
      />

      <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <ValidatedInput
          v-model="task.command"
          name="command"
          label="Commande Symfony"
          type="select"
          :options="commandOptions"
          :filter="true"
          placeholder="Sélectionnez une commande console"
          :help-text="commandDescription"
          :rules="[validationRules.required]"
          compact
          @validation="result => handleValidation('command', result)"
        />

        <ValidatedInput
          v-model="argumentsText"
          name="arguments"
          label="Arguments & Options"
          placeholder="Ex: --days=3 -vv"
          help-text="Séparez les arguments et options par des espaces simples."
          input-class="w-full font-mono text-sm"
          compact
        />
      </div>

      <!-- Planification Cron -->
      <div class="flex flex-col gap-2">
        <ValidatedInput
          v-model="task.cronExpression"
          name="cronExpression"
          label="Expression Cron"
          placeholder="Ex: 0 2 * * *"
          input-class="w-full font-mono"
          :rules="[validationRules.required]"
          compact
          @validation="result => handleValidation('cronExpression', result)"
        />

        <!-- Description du codage cron -->
        <div class="flex flex-col gap-1 p-3 bg-slate-50 dark:bg-slate-800 rounded-lg border border-slate-200 dark:border-slate-700">
          <span class="text-xs font-semibold text-slate-500 dark:text-slate-400">Structure d'une expression Cron (5 champs séparés par des espaces) :</span>
          <div class="grid grid-cols-5 text-center font-mono text-xs text-slate-600 dark:text-slate-300 mt-2 bg-slate-100 dark:bg-slate-900 rounded p-2">
            <div>
              <div class="font-bold text-primary">*</div>
              <div class="text-[10px] text-slate-400 mt-1">Minute<br>(0 - 59)</div>
            </div>
            <div>
              <div class="font-bold text-primary">*</div>
              <div class="text-[10px] text-slate-400 mt-1">Heure<br>(0 - 23)</div>
            </div>
            <div>
              <div class="font-bold text-primary">*</div>
              <div class="text-[10px] text-slate-400 mt-1">Jour du mois<br>(1 - 31)</div>
            </div>
            <div>
              <div class="font-bold text-primary">*</div>
              <div class="text-[10px] text-slate-400 mt-1">Mois<br>(1 - 12)</div>
            </div>
            <div>
              <div class="font-bold text-primary">*</div>
              <div class="text-[10px] text-slate-400 mt-1">Jour de la sem.<br>(0 - 6) (0=Dim)</div>
            </div>
          </div>
        </div>
        
        <!-- Préréglages Cron -->
        <div class="mt-2">
          <span class="text-xs font-semibold text-slate-400 block mb-2">Préréglages :</span>
          <div class="flex flex-wrap gap-2">
            <Button 
              v-for="preset in cronPresets" 
              :key="preset.value" 
              :label="preset.label" 
              class="p-button-outlined p-button-xs text-xs" 
              size="small"
              severity="secondary"
              @click="setCronPreset(preset.value)" 
            />
          </div>
        </div>
      </div>

      <!-- Activation / Désactivation -->
      <div class="flex items-center justify-between p-4 bg-slate-50 dark:bg-slate-800 rounded-lg border border-slate-200 dark:border-slate-700">
        <div>
          <div class="font-semibold text-slate-800 dark:text-white">Activer la planification</div>
          <div class="text-xs text-slate-400 mt-0.5">Si décoché, la tâche sera ignorée par le planificateur.</div>
        </div>
        <ToggleSwitch v-model="task.active" />
      </div>

      <!-- Actions -->
      <div class="flex justify-end gap-3 mt-4">
        <Button label="Annuler" severity="secondary" @click="router.push('/auth/configuration/scheduler')" />
        <Button 
          :label="saving ? 'Enregistrement...' : 'Enregistrer'" 
          :icon="saving ? 'pi pi-spin pi-spinner' : 'pi pi-check'" 
          severity="primary" 
          :disabled="saving || !formValid"
          @click="saveTask" 
        />
      </div>
    </div>
  </div>
</template>
