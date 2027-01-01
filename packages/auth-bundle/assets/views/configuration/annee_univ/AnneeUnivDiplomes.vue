<script setup>
import {computed, onMounted, ref} from "vue";
import {useRoute, useRouter} from "vue-router";
import { HeaderComponent, Card, ActionButtonVertical, ButtonInfo, ButtonDelete, EmptyState, Access, ErrorState, ListSkeleton, PermissionGuard} from "@components";
import {getAnneeUniversitaireService, getPns, deletePnService} from "@requests";

const route = useRoute();
const router = useRouter();

const hasError = ref(false);
const isLoading = ref(true);

const anneeUnivId = computed(() => route.params.id);
const anneeUniv = ref(null);
const pns = ref([]);
const activeTabIndex = ref(0);

onMounted(async () => {
  await loadAnneeUniv();
  await getPnsAnneeUniv();
});

const getPnsAnneeUniv = async () => {
  try {
    isLoading.value = true;
    const params = {
      anneeUniversitaire: anneeUnivId.value,
      pagination: false,
    };
    pns.value = await getPns(params);
  } catch (error) {
    console.error("Erreur lors de la récupération des PNs:", error);
    hasError.value = true;
  } finally {
    isLoading.value = false;
  }
};

// Grouper les diplômes par département
const diplomesByDepartement = computed(() => {
  const grouped = {};
  pns.value.forEach(pn => {
    const diplome = pn.diplome;
    const deptName = diplome?.departement?.libelle || 'Sans département';
    const deptId = diplome?.departement?.id || 'none';
    const deptActif = diplome?.departement?.actif || false;
    if (!grouped[deptId]) {
      grouped[deptId] = {
        id: deptId,
        libelle: deptName,
        actif: deptActif,
        pns: []
      };
    }
    grouped[deptId].pns.push(pn);
  });
  // Trier les départements par nom
  return Object.values(grouped).sort((a, b) => a.libelle.localeCompare(b.libelle));
});

const loadAnneeUniv = async () => {
  try {
    isLoading.value = true;
    anneeUniv.value = await getAnneeUniversitaireService(anneeUnivId.value);
  } catch (error) {
    console.error("Erreur lors de la récupération de l'année universitaire:", error);
    hasError.value = true;
  } finally {
    isLoading.value = false;
  }
};

const viewDiplome = (diplome) => {
  router.push({ path: `/administration/diplome/${diplome.id}` });
};

const deletePn = async (pnId) => {
  try {
    await deletePnService(pnId);
    await getPnsAnneeUniv(); // Recharger la liste après suppression
  } catch (error) {
    console.error("Erreur lors de la suppression du PN:", error);
    hasError.value = true;
  }
}

const editAnneeUniv = (anneeUniv) => {
  // Redirection vers la page d'édition de l'année universitaire
  router.push({ path: `/auth/configuration/annee-universitaire/${anneeUniv.id}/edit` });
}
</script>

<template>
  <HeaderComponent
    icon="pi pi-calendar"
    color="indigo"
    titre="Diplômes de l'année universitaire"
    :description="anneeUniv ? `Année universitaire ${anneeUniv.libelle}` : 'Diplômes associés à l\'année universitaire.'"
    :back-url="{ name: 'annee-universitaire' }"
  >
    <template #actions>
      <ActionButtonVertical
        v-if="anneeUniv"
        icon="pi pi-plus"
        label="Ajouter des diplômes"
        severity="primary"
        @click="editAnneeUniv(anneeUniv)"
      />
    </template>
  </HeaderComponent>

  <Card>
    <ErrorState v-if="hasError"/>
    <ListSkeleton v-else-if="isLoading" :count="5" />
    <template v-else>
      <PermissionGuard permission="isSuperAdmin" :showFallback="true">
        <div class="mb-4 flex items-center gap-4">
          <Tag :severity="anneeUniv.actif ? 'success' : 'secondary'" :value="anneeUniv.actif ? 'Active' : 'Inactive'" />
          <span class="text-muted-color">Année : {{ anneeUniv.annee }}</span>
        </div>

        <EmptyState v-if="pns.length === 0" class="mb-4" compact title="Aucun diplôme n'est associé à cette année universitaire." icon="pi pi-book" />

        <template v-else>
          <Tabs v-model:value="activeTabIndex">
            <TabList>
              <Tab v-for="(dept, index) in diplomesByDepartement" :key="dept.id" :value="index">
                {{ dept.libelle }}
                <Tag v-if="!dept.actif" value="Inactif" severity="danger" class="ml-2" />
                <Badge :value="dept.pns.length" severity="secondary" class="ml-2" />
              </Tab>
            </TabList>
            <TabPanels>
              <TabPanel v-for="(dept, index) in diplomesByDepartement" :key="dept.id" :value="index">
                <DataTable :value="dept.pns" striped-rows>
                  <Column field="diplome.libelle" header="Libellé">
                    <template #body="slotProps">
                      <span class="font-semibold">{{ slotProps.data.diplome?.libelle }}</span>
                    </template>
                  </Column>
                  <Column field="diplome.typeDiplome" header="Type">
                    <template #body="slotProps">
                      <Tag v-if="slotProps.data.diplome?.typeDiplome" :value="slotProps.data.diplome.typeDiplome.sigle" severity="info" />
                      <span v-else>-</span>
                    </template>
                  </Column>
                  <Column header="Actions">
                    <template #body="slotProps">
                      <div class="flex items-center gap-1">
                        <ButtonInfo tooltip="Voir le diplôme" icon="pi pi-eye" @click="viewDiplome(slotProps.data.diplome)" />
                        <ButtonDelete tooltip="Supprimer l'association" @confirm-delete="deletePn(slotProps.data.id)" />
                      </div>
                    </template>
                  </Column>
                </DataTable>
              </TabPanel>
            </TabPanels>
          </Tabs>
        </template>

        <template #fallback>
          <Access></Access>
        </template>
      </PermissionGuard>
    </template>
  </Card>
</template>

<style scoped></style>

