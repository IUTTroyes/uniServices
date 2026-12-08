<script setup lang="ts">
import { ref, reactive, watch, computed } from 'vue';
import type { Survey, SurveySettings } from '@types';
import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import { DialogHeader, FormSection, ToggleCard } from '../Form';
import { ValidatedInput } from '@components';
import {
  AdjustmentsHorizontalIcon,
  CalendarDaysIcon,
  ShieldCheckIcon,
  LockClosedIcon,
  SparklesIcon,
  CloudArrowUpIcon,
  ArrowUturnLeftIcon,
  ChartBarIcon,
  CheckBadgeIcon,
  ChatBubbleBottomCenterTextIcon,
} from '@heroicons/vue/24/outline';

interface Props {
  survey: Survey | null;
}

interface SettingsPayload {
  opt: SurveySettings;
  openingDate?: string | null;
  closingDate?: string | null;
  estimatedTime?: number | null;
  startText?: string;
  endText?: string;
}

interface Emits {
  close: [];
  update: [payload: SettingsPayload | SurveySettings];
}

const props = defineProps<Props>();
const emit = defineEmits<Emits>();

const DEFAUTS: SurveySettings = {
  anonymous: true,
  autoSave: true,
  allowBack: true,
  showProgress: true,
  requireCompletion: false,
  modificationReponses: true,
  seuilMinReponses: 0,
};

const localSettings = ref<SurveySettings>({ ...DEFAUTS });

/** Anonymat et seuil sont figés après publication (le serveur le refuse aussi). */
const estPublie = computed(() => !!props.survey && props.survey.status !== 'draft');

const formState = reactive({
  openingDate: '',
  closingDate: '',
  estimatedTime: null as number | null,
  startText: '',
  endText: ''
});

function toInputDateTime(val: any): string {
  if (!val) return '';
  const d = val instanceof Date ? val : new Date(val);
  if (isNaN(d.getTime())) return '';
  const pad = (n: number) => String(n).padStart(2, '0');
  const year = d.getFullYear();
  const month = pad(d.getMonth() + 1);
  const day = pad(d.getDate());
  const hours = pad(d.getHours());
  const minutes = pad(d.getMinutes());
  return `${year}-${month}-${day}T${hours}:${minutes}`;
}

watch(
  () => props.survey,
  (s) => {
    if (s) {
      localSettings.value = { ...DEFAUTS, ...(s.opt || {}) };

      formState.openingDate = toInputDateTime(s.openingDate);
      formState.closingDate = toInputDateTime(s.closingDate);
      formState.estimatedTime = s.estimatedTime ?? null;
      formState.startText = s.startText || '';
      formState.endText = s.endText || '';
    } else {
      localSettings.value = { ...DEFAUTS };
      formState.openingDate = '';
      formState.closingDate = '';
      formState.estimatedTime = null;
      formState.startText = '';
      formState.endText = '';
    }
  },
  { immediate: true }
);

function saveSettings() {
  const payload: SettingsPayload = {
    opt: { ...localSettings.value, seuilMinReponses: Number(localSettings.value.seuilMinReponses) || 0 },
    openingDate: formState.openingDate ? new Date(formState.openingDate).toISOString() : null,
    closingDate: formState.closingDate ? new Date(formState.closingDate).toISOString() : null,
    estimatedTime: formState.estimatedTime ? Number(formState.estimatedTime) : null,
    startText: formState.startText.trim(),
    endText: formState.endText.trim(),
  };

  emit('update', payload);
}
</script>
<template>
  <Dialog
    :style="{ width: '92vw', maxWidth: '780px' }"
    :visible="true"
    :modal="true"
    :closable="true"
    :draggable="false"
    @update:visible="$emit('close')"
  >
    <template #header>
      <DialogHeader
        :icon="AdjustmentsHorizontalIcon"
        title="Paramètres du questionnaire"
        subtitle="Configurez la diffusion, l'anonymat, l'expérience de réponse et les messages"
      />
    </template>

    <form @submit.prevent="saveSettings" class="q-form">
      <!-- 1. Publication & Dates -->
      <FormSection
        :icon="CalendarDaysIcon"
        tone="blue"
        title="Période de diffusion & Durée"
        subtitle="Planifiez la disponibilité et estimez le temps requis"
      >
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
          <ValidatedInput
            v-model="formState.openingDate"
            name="opening-date"
            label="Date et heure d'ouverture"
            type="datetime-local"
            help-text="Laissez vide pour ouverture immédiate"
            compact
          />

          <ValidatedInput
            v-model="formState.closingDate"
            name="closing-date"
            label="Date et heure de fermeture"
            type="datetime-local"
            help-text="Date limite de réponse"
            compact
          />

          <ValidatedInput
            v-model="formState.estimatedTime"
            name="estimated-time"
            label="Temps estimé (minutes)"
            type="number"
            help-text="Indiqué aux participants"
            placeholder="ex: 10"
            :min="1"
            :max="300"
            :input-attrs="{ suffix: ' min' }"
            compact
          />
        </div>
      </FormSection>

      <!-- 2. Privacy & Confidentiality -->
      <FormSection
        :icon="ShieldCheckIcon"
        tone="emerald"
        title="Confidentialité des réponses"
        subtitle="Garantie d'anonymat et traçabilité"
      >
        <ToggleCard
          v-model="localSettings.anonymous"
          :icon="LockClosedIcon"
          tone="emerald"
          :disabled="estPublie"
          description="Les réponses collectées ne seront jamais associées à l'identité ou à l'adresse e-mail des participants. Figé après publication."
        >
          <template #title>
            <span class="inline-flex items-center gap-2">
              Questionnaire 100% anonyme
              <Tag v-if="localSettings.anonymous" value="Activé" severity="success" />
            </span>
          </template>
        </ToggleCard>

        <ValidatedInput
          v-if="localSettings.anonymous"
          v-model="localSettings.seuilMinReponses"
          name="seuil-min-reponses"
          label="Seuil minimal de réponses"
          type="number"
          help-text="En dessous de ce nombre de réponses envoyées, le détail des résultats et les exports restent masqués (0 = aucun seuil). Figé après publication."
          :min="0"
          :max="50"
          :disabled="estPublie"
          compact
        />

        <ToggleCard
          v-model="localSettings.modificationReponses"
          :icon="ArrowUturnLeftIcon"
          tone="emerald"
          title="Modification des réponses envoyées"
          description="Les participants peuvent revenir sur leurs réponses tant que le questionnaire est ouvert."
        />
      </FormSection>

      <!-- 3. User Experience & Navigation -->
      <FormSection
        :icon="SparklesIcon"
        tone="purple"
        title="Expérience utilisateur & Navigation"
        subtitle="Comportement du formulaire lors de la complétion"
      >
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <ToggleCard
            v-model="localSettings.autoSave"
            :icon="CloudArrowUpIcon"
            tone="purple"
            title="Sauvegarde automatique"
            description="Enregistre les réponses en cours au fur et à mesure"
          />
          <ToggleCard
            v-model="localSettings.allowBack"
            :icon="ArrowUturnLeftIcon"
            tone="purple"
            title="Retour en arrière"
            description="Permet de revenir modifier les sections précédentes"
          />
          <ToggleCard
            v-model="localSettings.showProgress"
            :icon="ChartBarIcon"
            tone="purple"
            title="Barre de progression"
            description="Affiche le pourcentage et les étapes franchies"
          />
          <ToggleCard
            v-model="localSettings.requireCompletion"
            :icon="CheckBadgeIcon"
            tone="purple"
            title="Validation complète"
            description="Bloque la soumission si des champs requis manquent"
          />
        </div>
      </FormSection>

      <!-- 4. Messages (Introduction & Thank you) -->
      <FormSection
        :icon="ChatBubbleBottomCenterTextIcon"
        tone="amber"
        title="Messages d'accompagnement"
        subtitle="Personnalisez les messages d'accueil et de remerciement"
      >
        <ValidatedInput
          v-model="formState.startText"
          name="start-text"
          label="Message d'introduction & présentation"
          type="textarea"
          help-text="Affiché au participant sur la première page avant de démarrer l'enquête."
          :rows="3"
          placeholder="Ex: Bienvenue dans ce questionnaire d'évaluation. Vos retours nous aident à améliorer constamment nos formations..."
          compact
        />

        <ValidatedInput
          v-model="formState.endText"
          name="end-text"
          label="Message de conclusion & remerciement"
          type="textarea"
          help-text="Affiché au participant immédiatement après la soumission finale de ses réponses."
          :rows="3"
          placeholder="Ex: Merci d'avoir pris le temps de répondre ! Vos retours ont été enregistrés avec succès."
          compact
        />
      </FormSection>

      <!-- Action Buttons -->
      <div class="q-actions">
        <Button severity="secondary" type="button" outlined label="Annuler" @click="$emit('close')" />
        <Button type="submit" icon="pi pi-check" label="Enregistrer les paramètres" />
      </div>
    </form>
  </Dialog>
</template>
