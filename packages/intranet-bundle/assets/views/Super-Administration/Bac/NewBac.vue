<script setup>
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import { createBacService } from '@requests';
import { ErrorState, HeaderComponent, Card, ValidatedInput, validationRules } from '@components';
import { useToast } from 'primevue/usetoast';

const router = useRouter();
const toast = useToast();

const hasError = ref(false);
const isSubmitting = ref(false);

const form = ref({
  libelle: '',
  libelleLong: '',
  codeApogee: ''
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
      detail: 'Le libellé court est obligatoire.',
      life: 3000
    });
    return;
  }

  try {
    isSubmitting.value = true;
    await createBacService({
      libelle: form.value.libelle.trim(),
      libelleLong: form.value.libelleLong ? form.value.libelleLong.trim() : form.value.libelle.trim(),
      codeApogee: form.value.codeApogee ? form.value.codeApogee.trim() : null
    });

    toast.add({
      severity: 'success',
      summary: 'Succès',
      detail: 'Le type de bac a été créé avec succès.',
      life: 3000
    });

    router.push('/intranet/super-administration/bacs');
  } catch (error) {
    console.error('Erreur lors de la création du bac:', error);
    toast.add({
      severity: 'error',
      summary: 'Erreur',
      detail: 'Une erreur est survenue lors de la création du bac.',
      life: 3000
    });
  } finally {
    isSubmitting.value = false;
  }
};
</script>

<template>
  <HeaderComponent
    icon="pi pi-id-card"
    color="amber"
    titre="Nouveau type de bac"
    description="Créez un nouveau type de baccalauréat dans l'établissement."
    :show-back="true"
    back-url="/intranet/super-administration/bacs"
  />

  <Card title="Informations du type de bac" icon="pi pi-plus" color="amber">
    <ErrorState v-if="hasError" />
    <div v-else class="max-w-2xl">
      <form @submit.prevent="save" class="flex flex-col gap-6">
        <div class="flex flex-col gap-2">
          <ValidatedInput v-model="form.libelle" name="libelle" label="Libellé court" placeholder="Ex: Général, STI2D, STMG, Pro..." help-text="Libellé synthétique affiché dans les tableaux et filtres." :input-attrs="{ autofocus: true }" :rules="[validationRules.required]" @validation="r => handleValidation('libelle', r)" />
        </div>

        <div class="flex flex-col gap-2">
          <ValidatedInput v-model="form.libelleLong" name="libelle-long" label="Libellé long" placeholder="Ex: Baccalauréat Général" help-text="Description complète du baccalauréat." />
        </div>

        <div class="flex flex-col gap-2">
          <ValidatedInput v-model="form.codeApogee" name="code-apogee" label="Code Apogée" placeholder="Ex: S, ES, L, 0001..." input-class="w-full font-mono" help-text="Code de synchronisation Apogée (facultatif)." />
        </div>

        <div class="flex items-center gap-3 pt-4 border-t border-surface-200 dark:border-surface-700">
          <Button
            type="submit"
            label="Enregistrer le bac"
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
            @click="router.push('/intranet/super-administration/bacs')"
            :disabled="isSubmitting"
          />
        </div>
      </form>
    </div>
  </Card>
</template>

<style scoped>
</style>

