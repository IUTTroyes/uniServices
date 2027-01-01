<script setup>
import { onMounted, ref } from 'vue';
import Button from 'primevue/button';
import { Card, ErrorState, SimpleSkeleton, ValidatedInput, validationRules } from '@components';
import { getTauxGratificationService, updateTauxGratificationService } from '../service/stage_gratification';

const isLoading = ref(true);
const hasError = ref(false);
const enregistrement = ref(false);
const valide = ref(false);
const taux = ref(null);
const etablissement = ref('');
const modifiable = ref(false);
const regles = [validationRules.required, validationRules.minValue(0.01)];

const appliquer = (reponse) => {
  taux.value = reponse.taux;
  etablissement.value = reponse.etablissement ?? '';
  modifiable.value = reponse.modifiable;
};

const enregistrer = async () => {
  if (!valide.value) return;
  enregistrement.value = true;
  try {
    appliquer(await updateTauxGratificationService(Number(taux.value)));
  } catch {
    // Toast d'erreur affiché par apiCall.
  } finally {
    enregistrement.value = false;
  }
};

onMounted(async () => {
  try {
    appliquer(await getTauxGratificationService());
  } catch {
    hasError.value = true;
  } finally {
    isLoading.value = false;
  }
});
</script>

<template>
  <Card
    title="Gratification des stagiaires"
    :subtitle="etablissement ? `Réglage commun à tout l'établissement : ${etablissement}` : 'Réglage commun à tout l\'établissement'"
    icon="pi pi-euro"
    color="amber"
  >
    <SimpleSkeleton v-if="isLoading" />
    <ErrorState v-else-if="hasError" message="Impossible de charger le taux de gratification." />
    <div v-else class="flex flex-col gap-3 max-w-md">
      <ValidatedInput
        v-model="taux"
        name="taux-gratification"
        label="Taux horaire minimal (€/h)"
        type="number"
        :min="0"
        :minfractiondigits="2"
        :maxfractiondigits="2"
        :disabled="!modifiable"
        :rules="regles"
        help-text="Utilisé par les formulaires de stage, le contrôle des dépôts et la convention."
        @validation="r => valide = r.isValid"
      />
      <p v-if="!modifiable" class="text-sm text-muted-color m-0">Seul un administrateur de l'établissement peut modifier ce taux.</p>
      <div v-else>
        <Button label="Enregistrer le taux" icon="pi pi-save" :loading="enregistrement" :disabled="!valide" @click="enregistrer" />
      </div>
    </div>
  </Card>
</template>
