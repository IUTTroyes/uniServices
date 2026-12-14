<script setup>
import { computed, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { HeaderComponent, ListSkeleton, ErrorState } from '@components';
import Tabs from 'primevue/tabs';
import TabList from 'primevue/tablist';
import Tab from 'primevue/tab';
import TabPanels from 'primevue/tabpanels';
import TabPanel from 'primevue/tabpanel';
import { getOrganisationAdministrationService, updateConfigurationCommuneService, updateEtablissementService } from '@requests';
import OngletIdentite from './OngletIdentite.vue';
import OngletStructures from './OngletStructures.vue';
import OngletModules from './OngletModules.vue';
import OngletIntegrations from './OngletIntegrations.vue';
import OngletPersonnels from './OngletPersonnels.vue';
import OngletAvance from './OngletAvance.vue';
import { hasPermission } from '@utils/permissions';

/**
 * Fiche d'un établissement, ou configuration commune (route « commune », super administrateur seul).
 * Administrateur d'établissement : tous les onglets de ses établissements ; les URL et clés d'intégration restent
 * au super administrateur (lecture seule ici, refus du serveur sinon).
 */
const route = useRoute();
const isSuperAdmin = hasPermission('isSuperAdmin');
const commune = computed(() => route.params.id === 'commune');
const organisation = ref(null), chargement = ref(true), enregistrement = ref(false), hasError = ref(false);
const onglet = ref(commune.value ? 'modules' : 'identite');
const etablissement = computed(() => commune.value ? null : organisation.value?.etablissements.find(e => String(e.id) === String(route.params.id)) ?? null);
const onglets = computed(() => [
  ...(commune.value ? [] : [{ valeur: 'identite', libelle: 'Identité' }, { valeur: 'structures', libelle: 'Structures' }]),
  { valeur: 'modules', libelle: 'Applications' },
  { valeur: 'integrations', libelle: 'Intégrations' },
  { valeur: 'personnels', libelle: commune.value ? 'Habilitations d’instance' : 'Personnels' },
  { valeur: 'avance', libelle: 'Paramètres avancés' },
]);

const charger = async () => {
  hasError.value = false;
  try { organisation.value = await getOrganisationAdministrationService(); }
  catch (error) { console.error('Erreur lors du chargement de la configuration :', error); hasError.value = true; }
  finally { chargement.value = false; }
};
onMounted(charger);

/** Enregistrement partiel : seules les clés envoyées sont modifiées par le serveur (Patch de l'établissement). */
const enregistrer = async (donnees) => {
  enregistrement.value = true;
  try {
    if (commune.value) await updateConfigurationCommuneService(donnees);
    else await updateEtablissementService(etablissement.value.id, donnees, true);
    await charger();
  } catch (error) { console.error('Erreur lors de l’enregistrement de la configuration :', error); }
  finally { enregistrement.value = false; }
};
</script>

<template>
  <HeaderComponent :titre="commune ? 'Configuration commune' : (etablissement?.libelle ?? 'Établissement')"
    :description="commune ? 'Valeurs appliquées à tous les établissements, sauf choix contraire' : 'Configuration de l’établissement'"
    icon="pi pi-building" color="blue" back-url="/auth/configuration/etablissements" />
  <ListSkeleton v-if="chargement" />
  <ErrorState v-else-if="hasError" message="Impossible de charger la configuration des établissements." />
  <ErrorState v-else-if="commune && !isSuperAdmin" message="La configuration commune est réservée au super administrateur." />
  <ErrorState v-else-if="!commune && !etablissement" message="Établissement introuvable." />
  <div v-else class="flex flex-col gap-4">
    <Tabs v-model:value="onglet" lazy>
      <TabList class="bg-transparent!">
        <Tab v-for="o in onglets" :key="o.valeur" :value="o.valeur">{{ o.libelle }}</Tab>
      </TabList>
      <TabPanels class="bg-transparent!">
        <TabPanel v-if="!commune" value="identite"><OngletIdentite :etablissement="etablissement" :enregistrement="enregistrement" @enregistrer="enregistrer" /></TabPanel>
        <TabPanel v-if="!commune" value="structures"><OngletStructures :etablissement="etablissement" /></TabPanel>
        <TabPanel value="modules"><OngletModules :organisation="organisation" :etablissement="etablissement" :enregistrement="enregistrement" @enregistrer="enregistrer" /></TabPanel>
        <TabPanel value="integrations"><OngletIntegrations :organisation="organisation" :etablissement="etablissement" :enregistrement="enregistrement" @enregistrer="enregistrer" /></TabPanel>
        <TabPanel value="personnels"><OngletPersonnels :organisation="organisation" :etablissement="etablissement" /></TabPanel>
        <TabPanel value="avance"><OngletAvance :organisation="organisation" :etablissement="etablissement" :enregistrement="enregistrement" @enregistrer="enregistrer" /></TabPanel>
      </TabPanels>
    </Tabs>
  </div>
</template>
