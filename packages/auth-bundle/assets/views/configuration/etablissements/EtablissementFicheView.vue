<script setup>
import { computed, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { HeaderComponent, ListSkeleton } from '@components';
import Tabs from 'primevue/tabs';
import TabList from 'primevue/tablist';
import Tab from 'primevue/tab';
import TabPanels from 'primevue/tabpanels';
import TabPanel from 'primevue/tabpanel';
import Message from 'primevue/message';
import api from '@helpers/axios';
import OngletIdentite from './OngletIdentite.vue';
import OngletStructures from './OngletStructures.vue';
import OngletModules from './OngletModules.vue';
import OngletIntegrations from './OngletIntegrations.vue';
import OngletPersonnels from './OngletPersonnels.vue';
import OngletAvance from './OngletAvance.vue';

/** Fiche d'un établissement, ou configuration commune (route « commune »). Super administrateur uniquement. */
const route = useRoute();
const commune = computed(() => route.params.id === 'commune');
const organisation = ref(null), chargement = ref(true), enregistrement = ref(false), erreur = ref(''), succes = ref('');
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
  erreur.value = '';
  try { organisation.value = (await api.get('/api/organisation/administration')).data; }
  catch (e) { erreur.value = e.response?.data?.detail || 'Chargement impossible.'; }
  finally { chargement.value = false; }
};
onMounted(charger);

/** Enregistrement partiel : seules les clés envoyées sont modifiées par le serveur. */
const enregistrer = async (donnees) => {
  enregistrement.value = true; erreur.value = ''; succes.value = '';
  try {
    if (commune.value) await api.put('/api/organisation/instance', donnees);
    else await api.put(`/api/organisation/etablissements/${etablissement.value.id}`, donnees);
    succes.value = 'Configuration enregistrée.';
    await charger();
  } catch (e) { erreur.value = e.response?.data?.detail || 'Enregistrement impossible.'; }
  finally { enregistrement.value = false; }
};
</script>

<template>
  <HeaderComponent :titre="commune ? 'Configuration commune' : (etablissement?.libelle ?? 'Établissement')"
    :description="commune ? 'Valeurs appliquées à tous les établissements, sauf choix contraire' : 'Configuration de l’établissement'"
    icon="pi pi-building" color="blue" back-url="/auth/configuration/etablissements" />
  <ListSkeleton v-if="chargement" />
  <Message v-else-if="!organisation || (!commune && !etablissement)" severity="error" :closable="false">{{ erreur || 'Établissement introuvable.' }}</Message>
  <div v-else class="card flex flex-col gap-4">
    <Message v-if="erreur" severity="error" :closable="false">{{ erreur }}</Message>
    <Message v-if="succes" severity="success" :closable="false" :life="4000">{{ succes }}</Message>
    <Tabs v-model:value="onglet" lazy>
      <TabList>
        <Tab v-for="o in onglets" :key="o.valeur" :value="o.valeur">{{ o.libelle }}</Tab>
      </TabList>
      <TabPanels>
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
