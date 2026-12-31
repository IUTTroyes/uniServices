<script setup>
import {ref, onMounted, computed} from "vue";
import { useRouter } from "vue-router";
import { HeaderComponent, Card, EmptyState, ValidatedInput, validationRules, ErrorState, PermissionGuard, ListSkeleton, Access } from "@components";
import {useAnneeUnivStore} from "@stores";
import {createAnneeUniversitaireService, getDiplomesService} from "@requests";

const router = useRouter();

const hasError = ref(false);

const anneeUnivStore = useAnneeUnivStore();
const anneeUniv = ref({
  libelle: "",
  dateDebutSemaineFormation: null,
  actif: false,
});
const currentAnneeUniv = ref(null);
const formValid = ref(true);
const formErrors = ref({});
const activeChoice = ref([
  {
    label: "Non",
    value: false
  },
  {
    label: "Oui",
    value: true
  }
]);

const diplomes = ref([]);
const selectedDiplomes = ref([]);
const isLoadingDiplomes = ref(false);
const activeTabIndex = ref(0);

// Grouper les diplômes par département
const diplomesByDepartement = computed(() => {
  const grouped = {};
  diplomes.value.forEach(diplome => {
    const deptName = diplome.departement?.libelle || 'Sans département';
    const deptId = diplome.departement?.id || 'none';
    const deptActif = diplome.departement?.actif || false;
    if (!grouped[deptId]) {
      grouped[deptId] = {
        id: deptId,
        libelle: deptName,
        diplomes: [],
        actif: deptActif,
      };
    }
    grouped[deptId].diplomes.push(diplome);
  });
  // Trier les départements par nom
  return Object.values(grouped).sort((a, b) => a.libelle.localeCompare(b.libelle));
});


onMounted(async () => {
  await getCurrentAnneeUniv();
  await getDiplomes();
});

const getCurrentAnneeUniv = async () => {
  try {
    await anneeUnivStore.getCurrentAnneeUniv();
    currentAnneeUniv.value = await anneeUnivStore.anneeUniv;
    if (currentAnneeUniv.value) {
      anneeUniv.value.annee = currentAnneeUniv.value.annee + 1; // Proposer l'année suivante

      // Calcul du libellé de l'année suivante (ex: "2025-2026" -> "2026-2027")
      const [anneeDebut, anneeFin] = currentAnneeUniv.value.libelle.split('-').map(Number);
      anneeUniv.value.libelle = `${anneeDebut + 1}-${anneeFin + 1}`;
    }
  } catch (error) {
    console.error("Erreur lors de la récupération de l'année universitaire actuelle:", error);
    hasError.value = true;
  } finally {
    handleValidation('libelle', { isValid: !!anneeUniv.value.libelle, errorMessage: "Le libellé est requis." });
    handleValidation('annee', { isValid: !!anneeUniv.value.annee, errorMessage: "L'année est requise." });
  }
};

const handleValidation = (field, result) => {
  formErrors.value = {
    ...formErrors.value,
    [field]: result.isValid ? null : result.errorMessage
  };
  formValid.value = Object.values(formErrors.value).every(error => error === null);
};

const toggleDiplome = (diplomeId) => {
  const index = selectedDiplomes.value.indexOf(diplomeId);
  if (index > -1) {
    selectedDiplomes.value.splice(index, 1);
  } else {
    selectedDiplomes.value.push(diplomeId);
  }
};

const isDiplomeSelected = (diplomeId) => {
  return selectedDiplomes.value.includes(diplomeId);
};

const createAnneeUniv = async () => {
  try {
    const data = {
      libelle: anneeUniv.value.libelle,
      dateDebutSemaineFormation: anneeUniv.value.dateDebutSemaineFormation || null,
      annee: anneeUniv.value.annee,
      commentaire: anneeUniv.value.commentaire,
      actif: anneeUniv.value.actif,
      diplomeIds: selectedDiplomes.value
    };
    // Appeler le service pour créer l'année universitaire
    await createAnneeUniversitaireService(data, '', true)
    console.log("Année universitaire créée:", anneeUniv.value);
  } catch (error) {
    console.error("Erreur lors de la création de l'année universitaire:", error);
  } finally {
    if (anneeUniv.value.actif) {
      await anneeUnivStore.getCurrentAnneeUniv();
    }
    await router.push('/')
  }
};

const getDiplomes = async () => {
  isLoadingDiplomes.value = true;
  try {
    // Récupérer tous les diplômes via le service (pas seulement ceux du département)
    diplomes.value = await getDiplomesService({}, '', false, 'toutes');
    // Par défaut, aucun diplôme n'est sélectionné
    selectedDiplomes.value = [];
  } catch (error) {
    hasError.value = true;
    console.error("Erreur lors de la récupération des diplômes:", error);
  } finally {
    isLoadingDiplomes.value = false;
  }
};

const goBack = () => {
  router.push('/auth/configuration/annees-universitaires');
};
</script>

<template>
  <HeaderComponent
    icon="pi pi-calendar"
    color="indigo"
    titre="Nouvelle année universitaire"
    description="Créez une année universitaire et choisissez les diplômes associés."
    :back-url="{ name: 'annee-universitaire' }"
  />

  <Card>
    <ErrorState v-if="hasError"/>
    <template v-else>
      <PermissionGuard permission="isSuperAdmin" :showFallback="true">
        <Message v-if="currentAnneeUniv" severity="info" icon="pi pi-info-circle" class="mb-4">
          L'année universitaire actuelle est : <strong>{{ currentAnneeUniv.libelle }}</strong>.
          <br />
          Créer une année universitaire va lancer la synchronisation des données pour la nouvelle année, depuis ORéOF. Vous recevrez une notification lorsque la synchronisation sera terminée.
        </Message>

        <form @submit.prevent="createAnneeUniv()" class="flex flex-col">
          <ValidatedInput
              v-model="anneeUniv.dateDebutSemaineFormation"
              name="dateDebutSemaineFormation"
              label="Lundi de la semaine de formation n°1"
              type="native-date"
              help-text="Date communiquée en interne. Le compteur reste continu jusqu’au 31 août de l’année suivante. Sans date, le calendrier n’est pas configuré."
              input-class="w-full md:w-60"
              class="mb-6"
          />
          <div>
            <div class="flex flex-row gap-4 items-center">
              <ValidatedInput
                  v-model="anneeUniv.libelle"
                  name="libelle"
                  label="Libellé"
                  type="text"
                  :rules="[validationRules.required]"
                  @validation="result => handleValidation('libelle', result)"
                  help-text="Entrez le libellé de l'évaluation (ex: 2024-2025)"
                  class="w-full"
              />

              <ValidatedInput
                  v-model="anneeUniv.annee"
                  name="annee"
                  label="Année"
                  type="number"
                  :rules="[validationRules.required]"
                  @validation="result => handleValidation('annee', result)"
                  help-text="Sélectionnez la date de début de l'année universitaire"
                  class="w-full"
              />
            </div>

            <ValidatedInput
                v-model="anneeUniv.commentaire"
                name="commentaire"
                label="Commentaire"
                type="textarea"
                :rules="[]"
                @validation="result => handleValidation('commentaire', result)"
                help-text="Entrez un commentaire optionnel pour cette année universitaire"
            />

            <ValidatedInput
                v-model="anneeUniv.actif"
                name="actif"
                type="radio"
                label="Définir l'année universitaire comme active après sa création ?"
                :options="activeChoice"
            />
          </div>

          <Divider />

          <div>
            <h2 class="text-xl! font-bold mb-1!">Diplômes associés</h2>
            <p class="text-sm text-muted-color mb-4">Choisissez les diplômes à associer à la nouvelle année.</p>

            <ListSkeleton v-if="isLoadingDiplomes" :count="3" class="mb-4" />
            <template v-else>
              <EmptyState v-if="diplomesByDepartement.length === 0" compact title="Aucun diplôme disponible." icon="pi pi-book" />
              <Tabs v-else v-model:value="activeTabIndex">
                <TabList>
                  <Tab v-for="(dept, index) in diplomesByDepartement" :key="dept.id" :value="index">
                    {{ dept.libelle }}
                    <Tag v-if="!dept.actif" value="Inactif" severity="danger" class="ml-2" />
                    <Badge
                      :value="dept.diplomes.filter(d => isDiplomeSelected(d.id)).length + '/' + dept.diplomes.length"
                      :severity="dept.diplomes.filter(d => isDiplomeSelected(d.id)).length > 0 ? 'success' : 'secondary'"
                      class="ml-2"
                    />
                  </Tab>
                </TabList>
                <TabPanels>
                  <TabPanel v-for="(dept, index) in diplomesByDepartement" :key="dept.id" :value="index">
                    <div v-for="diplome in dept.diplomes" :key="diplome.id">
                      <div class="p-2 border border-neutral-200 dark:border-neutral-700 rounded-md mb-2 flex justify-between items-center">
                        <p class="font-semibold mb-0!">{{ diplome.typeDiplome?.sigle || '' }} - {{ diplome.libelle }}</p>
                        <ToggleButton
                            :modelValue="isDiplomeSelected(diplome.id)"
                            @update:modelValue="toggleDiplome(diplome.id)"
                            onLabel="Associé"
                            offLabel="Non associé"
                            onIcon="pi pi-check"
                            offIcon="pi pi-times"
                        />
                      </div>
                    </div>
                  </TabPanel>
                </TabPanels>
              </Tabs>
            </template>
          </div>

          <div class="flex justify-end items-center gap-2 mt-6">
            <Button label="Annuler" severity="secondary" @click="goBack"/>
            <Button label="Créer l'année universitaire" @click="createAnneeUniv" :disabled="!formValid" />
          </div>
        </form>

        <template #fallback>
          <Access></Access>
        </template>
      </PermissionGuard>
    </template>
  </Card>
</template>

<style scoped>

</style>
