<script setup>
import {onMounted, ref, watch} from 'vue';
import { getAnneesService, getAnneeSemestresService, getAnneesUniversitairesService, createEtudiantService } from "@requests";
import { ErrorState, ListSkeleton, ValidatedInput } from "@components";
import { useUsersStore } from "@stores";
import { useToast } from "primevue/usetoast";

const hasError = ref(false);

const userStore = useUsersStore();
const annees = ref([]);
const selectedAnnee = ref(null);
const semestres = ref([]);
const selectedSemestre = ref(null);
const anneesUniv = ref([]);
const selectedAnneeUniv = ref(null);
const numEtudiants = ref('');

const selectedFeature = ref('import_promo');
const features = [
  { id: 'import_promo', libelle: 'Import promo' },
  { id: 'import_cible', libelle: 'Import ciblé' },
];

const isLoadingAnnees = ref(true);
const isLoadingSemestres = ref(false);
const isLoadingAnneesUniv = ref(true);

const toast = useToast();

const totalSize = ref(0);
const totalSizePercent = ref(0);
const files = ref([]);

const onRemoveTemplatingFile = (file, removeFileCallback, index) => {
  removeFileCallback(index);
  totalSize.value -= file.size;
  totalSizePercent.value = (totalSize.value / 1000000) * 100;
};

const onSelectedFiles = (event) => {
  files.value = event.files;
  totalSize.value = files.value.reduce((acc, file) => acc + file.size, 0);
  totalSizePercent.value = (totalSize.value / 1000000) * 100;
};

const formatSize = (bytes) => {
  const k = 1024;
  const dm = 2;
  const sizes = ['Bytes', 'KB', 'MB', 'GB'];

  const i = Math.floor(Math.log(bytes) / Math.log(k));
  return `${parseFloat((bytes / Math.pow(k, i)).toFixed(dm))} ${sizes[i]}`;
};

const getAnneesUniv = async () => {
  try {
    isLoadingAnneesUniv.value = true;
    const params = {
      since: new Date().getFullYear()
    };
    anneesUniv.value = await getAnneesUniversitairesService(params);
  } catch (error) {
    console.error('Erreur lors du chargement des années universitaires :', error);
    hasError.value = true;
    toast.add({
      severity: 'error',
      summary: 'Erreur',
      detail: 'Impossible de charger les années universitaires. Nous faisons notre possible pour résoudre cette erreur au plus vite.',
      life: 5000,
    });
  } finally {
    // préselectionner l'année universitaire.actif
    selectedAnneeUniv.value = anneesUniv.value.find(annee => annee.actif)?.id ?? null;
    isLoadingAnneesUniv.value = false;
  }
};

const getAnnees = async () => {
  try {
    isLoadingAnnees.value = true;
    const departementId = userStore.departementDefaut.id;
    const params = {
      departement: departementId,
      actif: true,
    };
    annees.value = await getAnneesService(params);
  } catch (error) {
    console.error('Erreur lors du chargement des années :', error);
    hasError.value = true;
    toast.add({
      severity: 'error',
      summary: 'Erreur',
      detail: 'Impossible de charger les années. Nous faisons notre possible pour résoudre cette erreur au plus vite.',
      life: 5000,
    });
  } finally {
    isLoadingAnnees.value = false;
  }
};

const getSemestresSelectedAnnee = async () => {
  try {
    semestres.value = [];
    isLoadingSemestres.value = true;
    semestres.value = await getAnneeSemestresService(selectedAnnee.value.id);
  } catch (error) {
    console.error('Erreur lors du chargement des semestres :', error);
    hasError.value = true;
    toast.add({
      severity: 'error',
      summary: 'Erreur',
      detail: 'Impossible de charger les semestres. Nous faisons notre possible pour résoudre cette erreur au plus vite.',
      life: 5000,
    });
  } finally {
    isLoadingSemestres.value = false;
  }
};

const importEtudiants = async () => {
  try {
    const isImportPromo = selectedFeature.value === 'import_promo';

    if (!selectedAnnee.value || !selectedAnneeUniv.value || (!isImportPromo && !selectedSemestre.value)) {
      toast.add({
        severity: 'warn',
        summary: 'Attention',
        detail: isImportPromo
          ? 'Veuillez sélectionner une année et une année universitaire avant d\'importer des étudiants.'
          : 'Veuillez sélectionner une année, un semestre et une année universitaire avant d\'importer des étudiants.',
        life: 5000,
      });
      return;
    }
    const file = files.value[0];
    const data = {
      file: file,
      anneeId: selectedAnnee.value.id,
      anneeUnivId: selectedAnneeUniv.value.id,
    };
    if (!isImportPromo) {
      data.semestreId = selectedSemestre.value.id;
    }

    await createEtudiantService(data, '/import_apogee');
  } catch (error) {
    console.error('Erreur lors de l\'importation des étudiants :', error);
    hasError.value = true;
    toast.add({
      severity: 'error',
      summary: 'Erreur',
      detail: 'Une erreur est survenue lors de l\'importation des étudiants. Veuillez réessayer plus tard.',
      life: 5000,
    });
  }
};

watch(selectedAnnee, async (newValue) => {
  if (newValue) {
    await getSemestresSelectedAnnee()
  }
})

watch(selectedAnneeUniv, async (newValue) => {
  if (newValue) {
  }
})

onMounted(async() => {
  await getAnneesUniv();
  await getAnnees();
});
</script>

<template>
  <ErrorState v-if="hasError" class="m-4"/>
  <div v-else class="flex flex-col gap-4">
    <div class="text-2xl font-bold text-center">Que voulez-vous faire ?</div>
    <SelectButton :options="features" v-model="selectedFeature" class="w-full justify-center" optionLabel="libelle" optionValue="id"/>

    <div v-if="selectedFeature">
      <div class="text-lg font-medium p-4 w-full text-center mx-auto rounded-md flex flex-col gap-2">
        <div v-if="anneesUniv.length > 1" class="font-medium text-lg">
          Sélectionner une année universitaire
        </div>
        <div v-else class="font-medium text-lg">
          Année universitaire
        </div>
        <ListSkeleton v-if="isLoadingAnneesUniv" class="w-full"/>
        <SelectButton v-else :options="anneesUniv" v-model="selectedAnneeUniv" class="w-full justify-center" optionLabel="libelle" optionValue="id"/>
      </div>
      <Divider></Divider>
    </div>
    <div v-if="selectedFeature === 'import_cible'" class="flex flex-col gap-4">
      <em class="text-lg font-medium text-muted-color">
        Importer un ou plusieurs étudiants depuis Apogée
      </em>
      <Message severity="info" icon="pi pi-info-circle" class="mx-auto">Cette fonctionnalité permet d'importer des étudiants de manière ciblée (avec un numéro étudiant). Vous pouvez saisir plusieurs numéros en séparant par un ; (point virgule).</Message>
      <div class="text-lg font-medium p-4 w-full text-center mx-auto rounded-md flex flex-col gap-2">
        <ValidatedInput v-model="numEtudiants" name="num_etudiants" label="Numéro(s) étudiant" type="textarea" :rows="1" placeholder="Saisir ici les numéros des étudiants à importer" />
      </div>
      <div class="w-full flex gap-2">
        <div class="text-lg font-medium p-4 w-full text-center mx-auto rounded-md flex flex-col gap-2">
          <div class="font-medium text-lg">
            Sélectionner une année
          </div>
          <ListSkeleton v-if="isLoadingAnnees" class="w-full"/>
          <Button v-else :severity="selectedAnnee && selectedAnnee.id === annee.id ? 'primary' : 'secondary'" v-for="annee in annees" :key="annee.id" class="w-full" @click="selectedAnnee = annee">
            {{annee.libelle}}
          </Button>
        </div>
      </div>
    </div>
    <div v-else-if="selectedFeature === 'import_promo'" class="flex flex-col gap-4">
      <em class="text-lg font-medium text-muted-color">
        Importer une nouvelle promo depuis Apogée
      </em>
      <Message severity="info" icon="pi pi-info-circle" class="mx-auto">Cette fonctionnalité permet d'importer toute une promo</Message>
      <div class="w-full flex gap-2">
        <div class="text-lg font-medium p-4 w-full text-center mx-auto rounded-md flex flex-col gap-2">
          <div class="font-medium text-lg">
            Sélectionner une année
          </div>
          <ListSkeleton v-if="isLoadingAnnees" class="w-full"/>
          <Button v-else :severity="selectedAnnee && selectedAnnee.id === annee.id ? 'primary' : 'secondary'" v-for="annee in annees" :key="annee.id" class="w-full" @click="selectedAnnee = annee">
            {{annee.libelle}}
          </Button>
        </div>
      </div>
      <div class="text-lg font-medium p-4 w-full text-center mx-auto rounded-md flex flex-col gap-2">
        <div class="flex flex-col items-center justify-center h-full">
          <div class="font-medium text-lg">
            Importer les photos des étudiants
          </div>
          <Message severity="info" icon="pi pi-info-circle" class="mx-auto">
            Récupérez les photos (format .zip) sur le bureau virtuel de l'URCA (enseignement > trombinoscope) et importez les ici.
          </Message>
        </div>
        <FileUpload
            name="zipUpload"
            :multiple="false"
            accept=".zip"
            :maxFileSize="1000000"
            :auto="false"
            :showUploadButton="false"
            :showCancelButton="false"
            @select="onSelectedFiles"
        >
          <template #header="{ chooseCallback, clearCallback, files }">
            <div class="flex flex-wrap justify-between items-center flex-1 gap-4">
              <div class="flex gap-2">
                <Button @click="chooseCallback()" icon="pi pi-plus" label="Choisir"></Button>
              </div>
              <div class="w-full">
                <div class="flex text-muted-color">Taille du fichier : {{ totalSize }}B / 1Mb</div>
                <ProgressBar :value="totalSizePercent" :showValue="false" class="h-1 w-full md:ml-auto">
                </ProgressBar>
              </div>
            </div>
          </template>
          <template #content="{ files, removeFileCallback }">
            <div class="flex flex-col gap-8 pt-4">
              <div v-if="files.length > 0">
                <div class="flex flex-wrap gap-4">
                  <div v-for="(file, index) of files" :key="file.name + file.type + file.size" class="p-4 rounded-flex flex-col border-surface items-center gap-2 w-full">
                    <div>
                      <span class="font-semibold text-ellipsis whitespace-nowrap overflow-hidden text-sm">{{ file.name }}</span>
                      <div>{{ formatSize(file.size) }}</div>
                    </div>
                    <Button icon="pi pi-times" @click="onRemoveTemplatingFile(file, removeFileCallback, index)" variant="outlined" rounded severity="danger" />
                  </div>
                </div>
              </div>
            </div>
          </template>
          <template #empty>
            <div class="flex items-center justify-center flex-col gap-2">
              <i class="pi pi-folder-open !text-2xl !text-muted-color" />
              <p>Glissez-déposez votre fichier .zip ici pour l'importer.</p>
            </div>
          </template>
        </FileUpload>
      </div>
    </div>
    <div v-if="selectedFeature" class="text-lg font-medium p-4 w-full text-center mx-auto rounded-md flex flex-col gap-2">
      <div class="flex items-center justify-center h-full">
        <Button severity="primary" class="w-full" :disabled="!selectedAnnee || !selectedAnneeUniv || (selectedFeature !== 'import_promo' && !selectedSemestre)" @click="importEtudiants()">
          Importer les étudiants
        </Button>
      </div>
    </div>
  </div>
</template>

<style scoped>

</style>
