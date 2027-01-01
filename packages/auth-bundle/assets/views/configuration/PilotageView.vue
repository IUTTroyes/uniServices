<script setup>
import { computed, onMounted, ref } from 'vue';
import Column from 'primevue/column';
import DataTable from 'primevue/datatable';
import Message from 'primevue/message';
import Tag from 'primevue/tag';
import {
  ActionButtonVertical,
  Card,
  EmptyState,
  ErrorState,
  HeaderComponent,
  Kpi,
  ListSkeleton,
  SimpleSkeleton
} from '@components';
import {
  getPilotageAlertesService,
  getPilotageServiceService,
  getPilotageServicesService,
  getPilotageTachesService
} from '@/service/pilotageService';

const ETATS_SERVICE = {
  ok: { libelle: 'Opérationnel', severity: 'success' },
  avertissement: { libelle: 'À surveiller', severity: 'warn' },
  erreur: { libelle: 'En erreur', severity: 'danger' },
  neutre: { libelle: 'Non vérifié', severity: 'secondary' }
};
const ETATS_TACHE = {
  succes: { libelle: 'Réussie', severity: 'success' },
  echec: { libelle: 'En échec', severity: 'danger' },
  retard: { libelle: 'En retard', severity: 'danger' },
  invalide: { libelle: 'Récurrence invalide', severity: 'danger' },
  jamais: { libelle: 'Jamais exécutée', severity: 'warn' },
  inconnu: { libelle: 'Résultat inconnu', severity: 'secondary' },
  inactive: { libelle: 'Inactive', severity: 'secondary' }
};

// Chaque bloc a son propre chargement : un service lent ne retarde pas le reste de la page.
const bloc = () => ref({ isLoading: true, hasError: false, data: null });
const services = bloc();
const taches = bloc();
const alertes = bloc();
const resultats = ref({});

const charger = async (etat, lecture) => {
  etat.value = { isLoading: true, hasError: false, data: null };
  try {
    etat.value = { isLoading: false, hasError: false, data: await lecture() };
  } catch (e) {
    etat.value = { isLoading: false, hasError: true, data: null };
  }
};

const controler = async ({ cle }) => {
  delete resultats.value[cle];
  try {
    resultats.value[cle] = await getPilotageServiceService(cle);
  } catch (e) {
    resultats.value[cle] = { etat: 'erreur', message: 'Le contrôle n\'a pas pu être effectué.' };
  }
};

// Indicateurs de synthèse : « — » tant que la donnée manque, pour ne pas annoncer un faux zéro.
const nbAlertes = computed(() => alertes.value.data
  ? alertes.value.data.alertes.length + alertes.value.data.indisponibles.length
  : '—');
const controlesTermines = computed(() => !!services.value.data
  && services.value.data.every(service => resultats.value[service.cle]));
const nbServicesASurveiller = computed(() => controlesTermines.value
  ? Object.values(resultats.value).filter(r => ['erreur', 'avertissement'].includes(r.etat)).length
  : '—');
const nbTachesEnAnomalie = computed(() => taches.value.data
  ? taches.value.data.filter(t => ['echec', 'retard', 'invalide'].includes(t.etat)).length
  : '—');
const couleur = valeur => valeur === 0 ? 'emerald' : valeur === '—' ? 'gray' : 'amber';

const actualiser = () => {
  charger(alertes, getPilotageAlertesService);
  charger(taches, getPilotageTachesService);
  charger(services, getPilotageServicesService).then(() => services.value.data?.forEach(controler));
};

const formaterDate = date => date ? new Date(date).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' }) : '—';

onMounted(actualiser);
</script>

<template>
  <div class="space-y-6">
    <HeaderComponent
      titre="Pilotage"
      description="État des services, tâches planifiées et anomalies signalées par les applications."
      icon="pi pi-gauge"
      color="blue"
      back-url="/auth/configuration"
    >
      <template #actions>
        <ActionButtonVertical icon="pi pi-refresh" label="Actualiser" @click="actualiser" />
      </template>
    </HeaderComponent>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
      <Kpi label="Alertes" :value="nbAlertes" icon="pi pi-bell" :color="couleur(nbAlertes)" :loading="alertes.isLoading" />
      <Kpi
        label="Services à surveiller"
        :value="nbServicesASurveiller"
        icon="pi pi-server"
        :color="couleur(nbServicesASurveiller)"
        :loading="services.isLoading || (!!services.data && !controlesTermines)"
      />
      <Kpi
        label="Tâches en anomalie"
        :value="nbTachesEnAnomalie"
        icon="pi pi-calendar"
        :color="couleur(nbTachesEnAnomalie)"
        :loading="taches.isLoading"
      />
    </div>

    <Card title="Alertes des applications" icon="pi pi-bell" color="amber" body-class="flex flex-col gap-3">
      <SimpleSkeleton v-if="alertes.isLoading" />
      <ErrorState v-else-if="alertes.hasError" compact />
      <template v-else>
        <Message v-for="libelle in alertes.data.indisponibles" :key="libelle" severity="error" :closable="false">
          Contrôle indisponible : {{ libelle }}.
        </Message>
        <Message
          v-for="alerte in alertes.data.alertes"
          :key="alerte.titre"
          :severity="alerte.niveau === 'erreur' ? 'error' : 'warn'"
          :closable="false"
        >
          <p class="font-semibold">{{ alerte.titre }}</p>
          <p class="text-sm">{{ alerte.message }}</p>
          <ul v-if="alerte.elements.length" class="mt-2 list-disc pl-5 text-sm max-h-48 overflow-y-auto">
            <li v-for="(element, index) in alerte.elements" :key="index">{{ element }}</li>
          </ul>
          <router-link v-if="alerte.lien" :to="alerte.lien" class="mt-2 inline-block text-sm underline">Corriger</router-link>
        </Message>
        <EmptyState
          v-if="!alertes.data.alertes.length && !alertes.data.indisponibles.length"
          compact
          title="Aucune alerte"
          description="Aucune application ne signale d'anomalie."
          icon="pi pi-check-circle"
          color="emerald"
        />
      </template>
    </Card>

    <Card title="Services" icon="pi pi-server" color="blue">
      <ListSkeleton v-if="services.isLoading" />
      <ErrorState v-else-if="services.hasError" compact />
      <div v-else class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
        <div
          v-for="service in services.data"
          :key="service.cle"
          class="flex flex-col gap-2 rounded-xl border border-surface-200 dark:border-surface-700 p-4"
        >
          <div class="flex items-start justify-between gap-2">
            <span class="text-sm font-semibold">{{ service.libelle }}</span>
            <Tag
              v-if="resultats[service.cle]"
              class="shrink-0"
              :severity="ETATS_SERVICE[resultats[service.cle].etat]?.severity"
              :value="ETATS_SERVICE[resultats[service.cle].etat]?.libelle"
            />
          </div>
          <p v-if="resultats[service.cle]" class="text-sm text-muted-color">{{ resultats[service.cle].message }}</p>
          <SimpleSkeleton v-else />
        </div>
      </div>
    </Card>

    <Card title="Tâches planifiées" icon="pi pi-calendar" color="indigo" body-class="flex flex-col gap-3">
      <template #header-actions>
        <router-link to="/auth/configuration/scheduler" class="text-sm underline">Ouvrir le planificateur</router-link>
      </template>
      <ListSkeleton v-if="taches.isLoading" />
      <ErrorState v-else-if="taches.hasError" compact />
      <template v-else>
        <Message v-if="taches.data.some(t => t.etat === 'retard')" severity="warn" :closable="false">
          Des tâches sont en retard : vérifiez que le worker (<code>messenger:consume scheduler_default</code>) est démarré.
        </Message>
        <DataTable :value="taches.data" data-key="id" striped-rows responsive-layout="scroll">
          <template #empty>
            <EmptyState compact title="Aucune tâche planifiée enregistrée" icon="pi pi-calendar-times" />
          </template>
          <Column field="nom" header="Tâche" sortable />
          <Column field="etat" header="État" sortable>
            <template #body="{ data }">
              <Tag :severity="ETATS_TACHE[data.etat]?.severity" :value="ETATS_TACHE[data.etat]?.libelle" />
            </template>
          </Column>
          <Column field="derniereExecution" header="Dernière exécution" sortable>
            <template #body="{ data }">{{ formaterDate(data.derniereExecution) }}</template>
          </Column>
          <Column field="dernierEchec" header="Dernier échec" sortable>
            <template #body="{ data }">{{ formaterDate(data.dernierEchec) }}</template>
          </Column>
        </DataTable>
      </template>
    </Card>
  </div>
</template>
