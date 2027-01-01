<script setup>
import {ref, onMounted} from "vue";
import { useRouter } from "vue-router";
import { useAnneeUnivStore } from "@stores";
import {HeaderComponent, Card, ActionButtonVertical, EmptyState, ErrorState, ListSkeleton, ButtonInfo, ButtonEdit, ButtonDelete, ButtonSave} from "@components";
import {deleteAnneeUniversitaireService} from "@requests";

const router = useRouter();
const hasError = ref(false);

const anneeUnivStore = useAnneeUnivStore();
const isLoadingAnneesUniv = ref(false);
const anneesUniv = ref([]);
const currentAnneeUniv = ref(null);

const rowOptions = [5, 10, 20];

onMounted(async () => {
  await getAnneesUniv();
  await getCurrentAnneeUniv();
});

const getCurrentAnneeUniv = async () => {
  try {
    await anneeUnivStore.getCurrentAnneeUniv();
    currentAnneeUniv.value = await anneeUnivStore.anneeUniv;
  } catch (error) {
    console.error("Erreur lors de la récupération de l'année universitaire actuelle:", error);
    hasError.value = true;
  }
}

const getAnneesUniv = async () => {
  try {
    isLoadingAnneesUniv.value = true;
    await anneeUnivStore.getAllAnneesUniv();
    anneesUniv.value = await anneeUnivStore.anneesUniv;
  } catch (error) {
    console.error("Erreur lors de la récupération des années universitaires:", error);
    hasError.value = true;
  } finally {
    isLoadingAnneesUniv.value = false;
  }
};

const deleteAnneeUniv = async (anneeUniv) => {
  try {
    await deleteAnneeUniversitaireService(anneeUniv.id);
    await getAnneesUniv();
    await getCurrentAnneeUniv();
  } catch (error) {
    // Toast d'erreur affiché par apiCall.
    console.error("Erreur lors de la suppression de l'année universitaire:", error);
  }
}

const activateAnneeUniv = async (anneeUniv) => {
  try {
    await anneeUnivStore.activateAnneeUniv(anneeUniv.id);
    anneesUniv.value = anneeUnivStore.anneesUniv;
    currentAnneeUniv.value = anneeUnivStore.anneeUniv;
  } catch (error) {
    console.error("Erreur lors de l'activation de l'année universitaire:", error);
    hasError.value = true;
  }
}
</script>

<template>
  <HeaderComponent
    icon="pi pi-calendar"
    color="indigo"
    titre="Années universitaires"
    description="Gérez les années universitaires, leurs diplômes et l'année active."
    :back-url="{ name: 'Configuration' }"
  >
    <template #actions>
      <ActionButtonVertical
        icon="pi pi-plus"
        label="Nouvelle année"
        severity="primary"
        @click="router.push({ name: 'annee-universitaire-new' })"
      />
    </template>
  </HeaderComponent>

  <Card>
    <ErrorState v-if="hasError"/>
    <ListSkeleton v-else-if="isLoadingAnneesUniv" :count="5" />
    <template v-else>
      <Message v-if="!currentAnneeUniv" severity="warn" icon="pi pi-exclamation-triangle" class="mb-4">
        Aucune année universitaire n'est activée.
      </Message>

      <DataTable
        :value="anneesUniv"
        striped-rows
        paginator
        :rows="rowOptions[0]"
        :rows-per-page-options="rowOptions"
      >
        <template #empty>
          <EmptyState compact title="Aucune année universitaire." icon="pi pi-calendar" />
        </template>

        <Column field="libelle" header="Libellé" sortable class="font-semibold" />
        <Column field="annee" header="Année" sortable />
        <Column field="actif" header="Statut">
          <template #body="{ data }">
            <Tag
              :severity="data.actif ? 'success' : 'secondary'"
              :value="data.actif ? 'Active' : 'Inactive'"
            />
          </template>
        </Column>
        <Column field="commentaire" header="Commentaire" />
        <Column header="Actions">
          <template #body="{ data }">
            <div class="flex items-center justify-end gap-1">
              <ButtonInfo
                as="router-link"
                :to="{ name: 'annee-universitaire-diplomes', params: { id: data.id } }"
                tooltip="Voir les diplômes"
                icon="pi pi-book"
              />
              <ButtonEdit
                as="router-link"
                :to="{ name: 'annee-universitaire-edit', params: { id: data.id } }"
                tooltip="Modifier l'année universitaire"
              />
              <ButtonSave
                tooltip="Activer l'année universitaire"
                icon="pi pi-check"
                :disabled="data.actif"
                @confirm-save="activateAnneeUniv(data)"
              />
              <ButtonDelete
                tooltip="Supprimer l'année universitaire"
                :disabled="data.actif"
                @confirm-delete="deleteAnneeUniv(data)"
              />
            </div>
          </template>
        </Column>
      </DataTable>
    </template>
  </Card>
</template>
