<script setup>
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import { createTypeDiplomeService } from '@requests';
import { ErrorState, HeaderComponent, Card, ValidatedInput, validationRules } from '@components';
import { useToast } from 'primevue/usetoast';

const router = useRouter();
const toast = useToast();

const hasError = ref(false);
const isSubmitting = ref(false);

const form = ref({
  libelle: '',
  sigle: '',
  apc: false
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

  if (!form.value.sigle || !form.value.sigle.trim()) {
    toast.add({
      severity: 'warn',
      summary: 'Validation',
      detail: 'Le sigle est obligatoire.',
      life: 3000
    });
    return;
  }

  try {
    isSubmitting.value = true;
    await createTypeDiplomeService({
      libelle: form.value.libelle.trim(),
      sigle: form.value.sigle.trim().toUpperCase(),
      apc: Boolean(form.value.apc)
    });

    toast.add({
      severity: 'success',
      summary: 'Succès',
      detail: 'Le type de diplôme a été créé avec succès.',
      life: 3000
    });

    router.push('/intranet/super-administration/types-diplomes');
  } catch (error) {
    console.error('Erreur lors de la création du type de diplôme:', error);
    toast.add({
      severity: 'error',
      summary: 'Erreur',
      detail: 'Une erreur est survenue lors de la création du type de diplôme.',
      life: 3000
    });
  } finally {
    isSubmitting.value = false;
  }
};
</script>

<template>
  <HeaderComponent
    icon="pi pi-graduation-cap"
    color="emerald"
    titre="Nouveau type de diplôme"
    description="Créez un nouveau type de diplôme dans l'établissement."
    :show-back="true"
    back-url="/intranet/super-administration/types-diplomes"
  />

  <Card title="Informations du type de diplôme" icon="pi pi-plus" color="emerald">
    <ErrorState v-if="hasError" />
    <div v-else class="max-w-2xl">
      <form @submit.prevent="save" class="flex flex-col gap-6">
        <div class="flex flex-col gap-2">
          <ValidatedInput v-model="form.sigle" name="sigle" label="Sigle" placeholder="Ex: BUT, LP, DUT, MASTER..." input-class="w-full uppercase font-mono font-bold" help-text="Sigle usuel du diplôme (ex: BUT, LP, etc.)." :input-attrs="{ autofocus: true }" :rules="[validationRules.required]" @validation="r => handleValidation('sigle', r)" />
        </div>

        <div class="flex flex-col gap-2">
          <ValidatedInput v-model="form.libelle" name="libelle" label="Libellé complet" placeholder="Ex: Bachelor Universitaire de Technologie" help-text="Libellé officiel complet du type de formation." :rules="[validationRules.required]" @validation="r => handleValidation('libelle', r)" />
        </div>

        <ValidatedInput v-model="form.apc" name="apc" type="checkbox" label="Diplôme sous Approche Par Compétences (APC)" compact />

        <div class="flex items-center gap-3 pt-4 border-t border-surface-200 dark:border-surface-700">
          <Button
            type="submit"
            label="Enregistrer le type de diplôme"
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
            @click="router.push('/intranet/super-administration/types-diplomes')"
            :disabled="isSubmitting"
          />
        </div>
      </form>
    </div>
  </Card>
</template>

<style scoped>
</style>

