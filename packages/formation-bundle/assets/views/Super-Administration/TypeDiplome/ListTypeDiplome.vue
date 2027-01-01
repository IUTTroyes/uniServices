<script setup>
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { getAllTypeDiplomesService, createTypeDiplomeService, updateTypeDiplomeService, deleteTypeDiplomeService } from '@/service/typeDiplomeService.js';
import { EmptyState, ErrorState, ListSkeleton, ButtonDelete, ButtonEdit, HeaderComponent, Card, ValidatedInput, validationRules } from '@components';
import { useToast } from 'primevue/usetoast';

const router = useRouter();
const toast = useToast();

const hasError = ref(false);
const isLoadingTypes = ref(false);
const isSubmitting = ref(false);
const typesDiplomes = ref([]);
const searchQuery = ref('');

const page = ref(0);
const rowOptions = [10, 20, 30, 50];
const offset = computed(() => limit.value * page.value);
const limit = ref(rowOptions[0]);

// Dialog state
const dialogVisible = ref(false);
const isEditing = ref(false);
const formType = ref({
  id: null,
  libelle: '',
  sigle: '',
  apc: false
});

const filteredTypesDiplomes = computed(() => {
  if (!searchQuery.value.trim()) return typesDiplomes.value;
  const q = searchQuery.value.toLowerCase().trim();
  return typesDiplomes.value.filter(t =>
    (t.libelle && t.libelle.toLowerCase().includes(q)) ||
    (t.sigle && t.sigle.toLowerCase().includes(q)) ||
    (t.id && String(t.id).includes(q))
  );
});

onMounted(async () => {
  await getTypeDiplomes();
});

const getTypeDiplomes = async () => {
  try {
    isLoadingTypes.value = true;
    hasError.value = false;
    const res = await getAllTypeDiplomesService();
    typesDiplomes.value = res || [];
  } catch (error) {
    console.error('Erreur lors de la récupération des types de diplômes:', error);
    hasError.value = true;
  } finally {
    isLoadingTypes.value = false;
  }
};

const formErrors = ref({});
const formValid = computed(() => Object.values(formErrors.value).every(error => error === null));
const handleValidation = (field, result) => {
  formErrors.value = { ...formErrors.value, [field]: result.isValid ? null : result.errorMessage };
};

const openNewDialog = () => {
  isEditing.value = false;
  formType.value = {
    id: null,
    libelle: '',
    sigle: '',
    apc: false
  };
  dialogVisible.value = true;
};

const openEditDialog = (type) => {
  isEditing.value = true;
  formType.value = {
    id: type.id,
    libelle: type.libelle || '',
    sigle: type.sigle || '',
    apc: !!type.apc
  };
  dialogVisible.value = true;
};

const saveTypeDiplome = async () => {
  if (!formValid.value) return;

  isSubmitting.value = true;
  try {
    const payload = {
      libelle: formType.value.libelle.trim(),
      sigle: formType.value.sigle.trim().toUpperCase(),
      apc: Boolean(formType.value.apc)
    };

    if (isEditing.value) {
      await updateTypeDiplomeService(formType.value.id, payload);
    } else {
      await createTypeDiplomeService(payload);
    }

    dialogVisible.value = false;
    await getTypeDiplomes();
  } catch (error) {
    console.error('Erreur lors de l\'enregistrement du type de diplôme:', error);
  } finally {
    isSubmitting.value = false;
  }
};

const toggleApc = async (type) => {
  try {
    await updateTypeDiplomeService(type.id, { apc: !type.apc }, false); // message contextuel ci-dessous
    type.apc = !type.apc;
    toast.add({
      severity: 'success',
      summary: 'Succès',
      detail: `Mode APC ${type.apc ? 'activé' : 'désactivé'} pour ${type.sigle}.`,
      life: 3000
    });
  } catch (error) {
    console.error('Erreur lors du changement de mode APC:', error);
    toast.add({
      severity: 'error',
      summary: 'Erreur',
      detail: 'Impossible de modifier le mode APC.',
      life: 3000
    });
  }
};

const deleteTypeDiplome = async (type) => {
  try {
    await deleteTypeDiplomeService(type.id);
    await getTypeDiplomes();
  } catch (error) {
    console.error('Erreur lors de la suppression du type de diplôme:', error);
  }
};
</script>

<template>
  <HeaderComponent
    icon="pi pi-graduation-cap"
    color="emerald"
    titre="Types de diplômes"
    description="Gérer les types de diplômes et leurs caractéristiques (APC, sigle, libellé)."
    :show-back="true"
    back-url="/formation"
  >
    <template #actions>
      <Button
        label="Nouveau type de diplôme"
        icon="pi pi-plus"
        severity="primary"
        @click="openNewDialog"
      />
    </template>
  </HeaderComponent>

  <Card>
    <ErrorState v-if="hasError" />
    <ListSkeleton v-else-if="isLoadingTypes" :count="5" />
    <template v-else>
      <div class="mb-4 flex justify-between items-center">
        <IconField iconPosition="left" class="w-full md:w-80">
          <InputIcon class="pi pi-search" />
          <InputText v-model="searchQuery" aria-label="Rechercher un type de diplôme" placeholder="Rechercher un type de diplôme..." class="w-full" />
        </IconField>
      </div>

      <DataTable
        :value="filteredTypesDiplomes"
        striped-rows
        paginator
        :first="offset"
        :rows="limit"
        :rowsPerPageOptions="rowOptions"
        responsiveLayout="scroll"
      >
        <template #empty>
          <EmptyState compact title="Aucun type de diplôme trouvé." icon="pi pi-info-circle" />
        </template>

        <Column field="id" header="ID" :sortable="true" style="width: 80px;" />
        <Column field="sigle" header="Sigle" :sortable="true" style="width: 120px;">
          <template #body="{ data }">
            <span class="font-bold text-primary px-2 py-1 bg-primary-50 dark:bg-primary-950/40 rounded">
              {{ data.sigle }}
            </span>
          </template>
        </Column>
        <Column field="libelle" header="Libellé" :sortable="true" class="font-semibold" />
        <Column field="apc" header="Approche Par Compétences (APC)" :sortable="true" style="width: 220px;">
          <template #body="{ data }">
            <div class="flex items-center gap-2 cursor-pointer" @click="toggleApc(data)" v-tooltip.bottom="'Cliquer pour basculer'">
              <Tag
                :severity="data.apc ? 'success' : 'secondary'"
                :value="data.apc ? 'Oui (APC)' : 'Non'"
                :icon="data.apc ? 'pi pi-check' : 'pi pi-times'"
              />
            </div>
          </template>
        </Column>
        <Column header="Actions" style="width: 140px;" class="text-right">
          <template #body="slotProps">
            <div class="flex justify-end gap-1">
              <ButtonEdit
                tooltip="Modifier ce type de diplôme"
                @click="openEditDialog(slotProps.data)"
              />
              <ButtonDelete
                tooltip="Supprimer ce type de diplôme"
                @confirm-delete="deleteTypeDiplome(slotProps.data)"
              />
            </div>
          </template>
        </Column>
      </DataTable>
    </template>
  </Card>

  <!-- Modal d'ajout / modification -->
  <Dialog
    v-model:visible="dialogVisible"
    modal
    :header="isEditing ? 'Modifier un type de diplôme' : 'Nouveau type de diplôme'"
    :style="{ width: '500px' }"
  >
    <div class="flex flex-col gap-4 py-2">
      <ValidatedInput
        v-model="formType.sigle"
        name="sigle"
        label="Sigle"
        placeholder="Ex: BUT, LP, DUT, MASTER..."
        input-class="w-full uppercase font-mono font-bold"
        :rules="[validationRules.required]"
        :input-attrs="{ autofocus: true }"
        compact
        @validation="result => handleValidation('sigle', result)"
      />
      <ValidatedInput
        v-model="formType.libelle"
        name="libelle"
        label="Libellé"
        placeholder="Ex: Bachelor Universitaire de Technologie"
        :rules="[validationRules.required]"
        compact
        @validation="result => handleValidation('libelle', result)"
      />

      <ValidatedInput v-model="formType.apc" name="apc" type="checkbox" label="Diplôme sous Approche Par Compétences (APC)" compact />
    </div>

    <template #footer>
      <div class="flex justify-end gap-2 pt-2">
        <Button
          label="Annuler"
          icon="pi pi-times"
          severity="secondary"
          outlined
          @click="dialogVisible = false"
          :disabled="isSubmitting"
        />
        <Button
          :label="isEditing ? 'Mettre à jour' : 'Enregistrer'"
          icon="pi pi-check"
          severity="primary"
          @click="saveTypeDiplome"
          :disabled="!formValid"
          :loading="isSubmitting"
        />
      </div>
    </template>
  </Dialog>
</template>

<style scoped>
</style>
