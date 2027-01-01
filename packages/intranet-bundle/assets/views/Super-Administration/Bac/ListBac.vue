<script setup>
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { getAllBacsService, createBacService, updateBacService, deleteBacService } from '@/service/bacService.js';
import { EmptyState, ErrorState, ListSkeleton, ButtonDelete, ButtonEdit, HeaderComponent, Card, ValidatedInput, validationRules } from '@components';

const router = useRouter();

const hasError = ref(false);
const isLoadingBacs = ref(false);
const isSubmitting = ref(false);
const bacs = ref([]);
const searchQuery = ref('');

const page = ref(0);
const rowOptions = [10, 20, 30, 50];
const offset = computed(() => limit.value * page.value);
const limit = ref(rowOptions[0]);

// Dialog state
const dialogVisible = ref(false);
const isEditing = ref(false);
const formBac = ref({
  id: null,
  libelle: '',
  libelleLong: '',
  codeApogee: ''
});

const filteredBacs = computed(() => {
  if (!searchQuery.value.trim()) return bacs.value;
  const q = searchQuery.value.toLowerCase().trim();
  return bacs.value.filter(b =>
    (b.libelle && b.libelle.toLowerCase().includes(q)) ||
    (b.libelleLong && b.libelleLong.toLowerCase().includes(q)) ||
    (b.libelle_long && b.libelle_long.toLowerCase().includes(q)) ||
    (b.codeApogee && b.codeApogee.toLowerCase().includes(q)) ||
    (b.id && String(b.id).includes(q))
  );
});

onMounted(async () => {
  await getBacs();
});

const getBacs = async () => {
  try {
    isLoadingBacs.value = true;
    hasError.value = false;
    const res = await getAllBacsService();
    bacs.value = res || [];
  } catch (error) {
    console.error('Erreur lors de la récupération des bacs:', error);
    hasError.value = true;
  } finally {
    isLoadingBacs.value = false;
  }
};

const formErrors = ref({});
const formValid = computed(() => Object.values(formErrors.value).every(error => error === null));
const handleValidation = (field, result) => {
  formErrors.value = { ...formErrors.value, [field]: result.isValid ? null : result.errorMessage };
};

const openNewDialog = () => {
  isEditing.value = false;
  formBac.value = {
    id: null,
    libelle: '',
    libelleLong: '',
    codeApogee: ''
  };
  dialogVisible.value = true;
};

const openEditDialog = (bac) => {
  isEditing.value = true;
  formBac.value = {
    id: bac.id,
    libelle: bac.libelle || '',
    libelleLong: bac.libelleLong || bac.libelle_long || '',
    codeApogee: bac.codeApogee || ''
  };
  dialogVisible.value = true;
};

const saveBac = async () => {
  if (!formValid.value) return;

  isSubmitting.value = true;
  try {
    const payload = {
      libelle: formBac.value.libelle.trim(),
      libelleLong: formBac.value.libelleLong ? formBac.value.libelleLong.trim() : formBac.value.libelle.trim(),
      codeApogee: formBac.value.codeApogee ? formBac.value.codeApogee.trim() : null
    };

    if (isEditing.value) {
      await updateBacService(formBac.value.id, payload);
    } else {
      await createBacService(payload);
    }

    dialogVisible.value = false;
    await getBacs();
  } catch (error) {
    // Message (violations comprises) affiché par apiCall.
    console.error('Erreur lors de l\'enregistrement du bac:', error);
  } finally {
    isSubmitting.value = false;
  }
};

const deleteBac = async (bac) => {
  try {
    await deleteBacService(bac.id);
    await getBacs();
  } catch (error) {
    // Motif du refus (étudiants rattachés…) affiché par apiCall.
    console.error('Erreur lors de la suppression du bac:', error);
  }
};
</script>

<template>
  <HeaderComponent
    icon="pi pi-id-card"
    color="amber"
    titre="Gestion des types de bacs"
    description="Gérer les types de baccalauréat disponibles dans l'établissement."
    :show-back="true"
    back-url="/intranet/super-administration"
  >
    <template #actions>
      <Button
        label="Nouveau bac"
        icon="pi pi-plus"
        severity="primary"
        @click="openNewDialog"
      />
    </template>
  </HeaderComponent>

  <Card>
    <ErrorState v-if="hasError" />
    <ListSkeleton v-else-if="isLoadingBacs" :count="5" />
    <template v-else>
      <div class="mb-4 flex justify-between items-center">
        <IconField iconPosition="left" class="w-full md:w-80">
          <InputIcon class="pi pi-search" />
          <InputText v-model="searchQuery" aria-label="Rechercher un bac" placeholder="Rechercher un bac..." class="w-full" />
        </IconField>
      </div>

      <DataTable
        :value="filteredBacs"
        striped-rows
        paginator
        :first="offset"
        :rows="limit"
        :rowsPerPageOptions="rowOptions"
        responsiveLayout="scroll"
      >
        <template #empty>
          <EmptyState compact title="Aucun bac trouvé." icon="pi pi-info-circle" />
        </template>

        <Column field="id" header="ID" :sortable="true" style="width: 80px;" />
        <Column field="libelle" header="Libellé court" :sortable="true" class="font-semibold" />
        <Column header="Libellé long" :sortable="true">
          <template #body="{ data }">
            {{ data.libelleLong || data.libelle_long || data.libelle }}
          </template>
        </Column>
        <Column field="codeApogee" header="Code Apogée" :sortable="true" style="width: 140px;">
          <template #body="{ data }">
            <Tag v-if="data.codeApogee" severity="secondary" :value="data.codeApogee" />
            <span v-else class="text-muted-color italic">-</span>
          </template>
        </Column>
        <Column header="Actions" style="width: 140px;" class="text-right">
          <template #body="slotProps">
            <div class="flex justify-end gap-1">
              <ButtonEdit
                tooltip="Modifier ce bac"
                @click="openEditDialog(slotProps.data)"
              />
              <ButtonDelete
                tooltip="Supprimer ce bac"
                @confirm-delete="deleteBac(slotProps.data)"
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
    :header="isEditing ? 'Modifier un bac' : 'Nouveau type de bac'"
    :style="{ width: '450px' }"
  >
    <div class="flex flex-col gap-4 py-2">
      <ValidatedInput
        v-model="formBac.libelle"
        name="libelle"
        label="Libellé court"
        placeholder="Ex: Général, STI2D, STMG..."
        :rules="[validationRules.required]"
        :input-attrs="{ autofocus: true }"
        compact
        @validation="result => handleValidation('libelle', result)"
      />
      <ValidatedInput v-model="formBac.libelleLong" name="libelleLong" label="Libellé long" placeholder="Ex: Baccalauréat Général" compact />
      <ValidatedInput v-model="formBac.codeApogee" name="codeApogee" label="Code Apogée" placeholder="Ex: S, ES, L, 0001..." input-class="w-full font-mono" compact />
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
          @click="saveBac"
          :disabled="!formValid"
          :loading="isSubmitting"
        />
      </div>
    </template>
  </Dialog>
</template>

<style scoped>
</style>
