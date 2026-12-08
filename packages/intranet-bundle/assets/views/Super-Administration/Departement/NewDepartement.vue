<script setup>
import { computed, ref } from "vue";
import { useRouter } from "vue-router";
import { createDepartementService } from "@requests";
import { ErrorState, HeaderComponent, Card, ValidatedInput, validationRules } from "@components";
import { useToast } from "primevue/usetoast";

const router = useRouter();
const toast = useToast();

const hasError = ref(false);
const isSubmitting = ref(false);

const form = ref({
  libelle: '',
  couleur: '3B82F6',
  telContact: '',
  siteWeb: '',
  description: '',
  actif: true
});

const couleurHex = { pattern: /^#?[0-9a-fA-F]{6}$/, message: 'Six caractères hexadécimaux attendus (ex. 3B82F6)' };
const formErrors = ref({});
const formValid = computed(() => Object.values(formErrors.value).every(error => error === null));
const handleValidation = (field, result) => {
  formErrors.value = { ...formErrors.value, [field]: result.isValid ? null : result.errorMessage };
};

const save = async () => {
  if (!formValid.value) return;
  if (!form.value.libelle || !form.value.libelle.trim()) {
    toast.add({
      severity: 'warn',
      summary: 'Validation',
      detail: 'Le libellé du département est obligatoire.',
      life: 3000
    });
    return;
  }

  try {
    isSubmitting.value = true;
    const payload = {
      libelle: form.value.libelle.trim(),
      couleur: form.value.couleur ? form.value.couleur.replace('#', '') : null,
      telContact: form.value.telContact ? form.value.telContact.trim() : null,
      siteWeb: form.value.siteWeb ? form.value.siteWeb.trim() : null,
      description: form.value.description ? form.value.description.trim() : null,
      actif: Boolean(form.value.actif)
    };

    await createDepartementService(payload);

    toast.add({
      severity: 'success',
      summary: 'Succès',
      detail: 'Le département a été créé avec succès.',
      life: 3000
    });

    router.push('/intranet/super-administration/departements');
  } catch (error) {
    console.error("Erreur lors de la création du département:", error);
    toast.add({
      severity: 'error',
      summary: 'Erreur',
      detail: "Une erreur est survenue lors de la création du département.",
      life: 3000
    });
  } finally {
    isSubmitting.value = false;
  }
};
</script>

<template>
  <HeaderComponent
    icon="pi pi-building"
    color="indigo"
    titre="Nouveau département"
    description="Créez un nouveau département d'enseignement dans l'établissement."
    :show-back="true"
    back-url="/intranet/super-administration/departements"
  />

  <Card title="Informations du département" icon="pi pi-plus" color="indigo">
    <ErrorState v-if="hasError" />
    <div v-else class="max-w-2xl">
      <form @submit.prevent="save" class="flex flex-col gap-6">
        <div class="flex flex-col gap-2">
          <ValidatedInput v-model="form.libelle" name="libelle" label="Libellé" placeholder="Ex: Informatique, MMI, GEII, TC..." help-text="Nom officiel ou usuel du département." :input-attrs="{ autofocus: true }" :rules="[validationRules.required]" @validation="r => handleValidation('libelle', r)" />
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div class="flex flex-col gap-2">
            <label for="couleur" class="font-semibold text-sm">Couleur représentative</label>
            <div class="flex items-center gap-2">
              <ColorPicker id="couleur" v-model="form.couleur" />
              <div class="relative flex-1">
                <span class="absolute inset-y-0 left-0 flex items-center pl-3 pointer-events-none text-muted-color font-mono text-sm">#</span>
                <ValidatedInput
                  :model-value="form.couleur ? form.couleur.replace('#', '') : ''"
                  @update:model-value="val => form.couleur = val ? val.replace('#', '') : ''"
                  name="couleur-hex"
                  placeholder="3B82F6"
                  input-class="w-full font-mono text-sm pl-7"
                  :rules="[couleurHex]"
                  :input-attrs="{ 'aria-label': 'Couleur hexadécimale' }"
                  compact
                  @validation="r => handleValidation('couleur', r)"
                />
              </div>
            </div>
            <small class="text-muted-color">Couleur thématique dans l'interface.</small>
          </div>

          <div class="flex flex-col gap-2">
            <ValidatedInput v-model="form.telContact" name="telContact" label="Téléphone de contact" placeholder="Ex: 03 25 42 46 00" help-text="Numéro du secrétariat." :rules="[validationRules.phone]" @validation="r => handleValidation('telContact', r)" />
          </div>
        </div>

        <div class="flex flex-col gap-2">
          <ValidatedInput v-model="form.siteWeb" name="siteWeb" label="Site Web" placeholder="Ex: https://iut-troyes.univ-reims.fr" :rules="[validationRules.url]" @validation="r => handleValidation('siteWeb', r)" />
        </div>

        <div class="flex flex-col gap-2">
          <ValidatedInput v-model="form.description" name="description" label="Description" type="textarea" :rows="3" placeholder="Description du département..." />
        </div>

        <ValidatedInput v-model="form.actif" name="actif" type="checkbox" label="Département actif" compact />

        <div class="flex items-center gap-3 pt-4 border-t border-surface-200 dark:border-surface-700">
          <Button
            type="submit"
            label="Enregistrer le département"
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
            @click="router.push('/intranet/super-administration/departements')"
            :disabled="isSubmitting"
          />
        </div>
      </form>
    </div>
  </Card>
</template>

<style scoped>
</style>


