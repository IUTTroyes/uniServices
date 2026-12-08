<script setup>
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import { createTypeHrsService } from '@requests';
import { ErrorState, HeaderComponent, Card, ValidatedInput, validationRules } from '@components';
import { useToast } from 'primevue/usetoast';

const router = useRouter();
const toast = useToast();

const hasError = ref(false);
const isSubmitting = ref(false);

const typeOptions = [
  { label: 'HRS', value: 'HRS' },
  { label: 'PCA', value: 'PCA' },
  { label: 'PRP', value: 'PRP' },
  { label: 'Suivi', value: 'Suivi' },
  { label: 'Autre', value: 'Autre' }
];

const form = ref({
  libelle: '',
  type: 'HRS',
  incluService: false,
  maximum: 96
});

const formErrors = ref({});
const formValid = computed(() => Object.values(formErrors.value).every(error => error === null));
const handleValidation = (field, result) => {
  formErrors.value = { ...formErrors.value, [field]: result.isValid ? null : result.errorMessage };
};

const save = async () => {
  if (!form.value.libelle || !form.value.libelle.trim()) {
    toast.add({
      severity: 'warn',
      summary: 'Validation',
      detail: 'Le libellé est obligatoire.',
      life: 3000
    });
    return;
  }

  try {
    isSubmitting.value = true;
    await createTypeHrsService({
      libelle: form.value.libelle.trim(),
      type: form.value.type,
      incluService: Boolean(form.value.incluService),
      maximum: form.value.maximum !== null ? Number(form.value.maximum) : null
    });

    toast.add({
      severity: 'success',
      summary: 'Succès',
      detail: 'Le type d\'heures a été créé avec succès.',
      life: 3000
    });

    router.push('/intranet/super-administration/types-hrs');
  } catch (error) {
    console.error('Erreur lors de la création du type d\'heures:', error);
    toast.add({
      severity: 'error',
      summary: 'Erreur',
      detail: 'Une erreur est survenue lors de la création.',
      life: 3000
    });
  } finally {
    isSubmitting.value = false;
  }
};
</script>

<template>
  <HeaderComponent
    icon="pi pi-clock"
    color="orange"
    titre="Nouveau type d'heures (HRS / PCA / PRP)"
    description="Créez un nouveau type d'heures complémentaires ou de responsabilités."
    :show-back="true"
    back-url="/intranet/super-administration/types-hrs"
  />

  <Card title="Informations du type d'heures" icon="pi pi-plus" color="orange">
    <ErrorState v-if="hasError" />
    <div v-else class="max-w-2xl">
      <form @submit.prevent="save" class="flex flex-col gap-6">
        <div class="flex flex-col gap-2">
          <ValidatedInput v-model="form.type" name="type" label="Catégorie" type="select" :options="typeOptions" placeholder="Sélectionner une catégorie" input-class="w-full font-bold" help-text="Classification du type d'heure (HRS, PCA, PRP...)." :rules="[validationRules.required]" @validation="r => handleValidation('type', r)" />
        </div>

        <div class="flex flex-col gap-2">
          <ValidatedInput v-model="form.libelle" name="libelle" label="Libellé" placeholder="Ex: Responsabilité de diplôme, Suivi stage..." help-text="Intitulé exact de la fonction ou responsabilité." :input-attrs="{ autofocus: true }" :rules="[validationRules.required]" @validation="r => handleValidation('libelle', r)" />
        </div>

        <div class="flex flex-col gap-2">
          <ValidatedInput v-model="form.maximum" name="maximum" label="Plafond maximum (heures)" type="number" :min="0" :max="1000" :minfractiondigits="0" :maxfractiondigits="2" help-text="Nombre maximal d'heures pouvant être attribuées." :input-attrs="{ suffix: ' h' }" />
        </div>

        <ValidatedInput v-model="form.incluService" name="inclu-service" type="checkbox" label="Inclus dans le calcul du service obligatoire" compact />

        <div class="flex items-center gap-3 pt-4 border-t border-surface-200 dark:border-surface-700">
          <Button
            type="submit"
            label="Enregistrer le type d'heures"
            icon="pi pi-check"
            severity="primary"
            :loading="isSubmitting"
            :disabled="!formValid"
          />
          <Button
            type="button"
            label="Annuler"
            icon="pi pi-times"
            severity="secondary"
            outlined
            @click="router.push('/intranet/super-administration/types-hrs')"
            :disabled="isSubmitting"
          />
        </div>
      </form>
    </div>
  </Card>
</template>

<style scoped>
</style>

