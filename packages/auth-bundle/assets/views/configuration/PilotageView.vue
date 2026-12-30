<script setup>
import { onMounted, ref } from 'vue';
import Button from 'primevue/button';
import Column from 'primevue/column';
import DataTable from 'primevue/datatable';
import Message from 'primevue/message';
import Tag from 'primevue/tag';
import { EmptyState, ErrorState, ListSkeleton, SimpleSkeleton } from '@components';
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

const actualiser = () => {
  charger(alertes, getPilotageAlertesService);
  charger(taches, getPilotageTachesService);
  charger(services, getPilotageServicesService).then(() => services.value.data?.forEach(controler));
};

const formaterDate = date => date ? new Date(date).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' }) : '—';

onMounted(actualiser);
</script>

<template>
  <div class="card flex flex-col gap-8">
    <div class="flex flex-wrap items-center justify-between gap-4">
      <div>
        <h1 class="text-2xl font-bold">Pilotage</h1>
        <p class="text-muted-color">État des services, tâches planifiées et anomalies signalées par les applications.</p>
      </div>
      <Button label="Actualiser" icon="pi pi-refresh" severity="secondary" @click="actualiser" />
    </div>

    <section class="flex flex-col gap-3">
      <h2 class="text-lg font-semibold">Alertes des applications</h2>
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
          title="Aucune alerte."
          icon="pi pi-check-circle"
        />
      </template>
    </section>

    <section class="flex flex-col gap-3">
      <h2 class="text-lg font-semibold">Services</h2>
      <SimpleSkeleton v-if="services.isLoading" />
      <ErrorState v-else-if="services.hasError" compact />
      <div v-else class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        <div
          v-for="service in services.data"
          :key="service.cle"
          class="flex flex-col gap-2 rounded-xl border border-surface-200 dark:border-surface-700 p-4"
        >
          <div class="flex items-start justify-between gap-2">
            <h3 class="font-semibold">{{ service.libelle }}</h3>
            <Tag
              v-if="resultats[service.cle]"
              :severity="ETATS_SERVICE[resultats[service.cle].etat]?.severity"
              :value="ETATS_SERVICE[resultats[service.cle].etat]?.libelle"
            />
          </div>
          <p v-if="resultats[service.cle]" class="text-sm text-muted-color">{{ resultats[service.cle].message }}</p>
          <SimpleSkeleton v-else />
        </div>
      </div>
    </section>

    <section class="flex flex-col gap-3">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-lg font-semibold">Tâches planifiées</h2>
        <router-link to="/auth/configuration/scheduler" class="text-sm underline">Ouvrir le planificateur</router-link>
      </div>
      <ListSkeleton v-if="taches.isLoading" />
      <ErrorState v-else-if="taches.hasError" compact />
      <template v-else>
        <Message v-if="taches.data.some(t => t.etat === 'retard')" severity="warn" :closable="false">
          Des tâches sont en retard : vérifiez que le worker (<code>messenger:consume scheduler_default</code>) est démarré.
        </Message>
        <DataTable :value="taches.data" data-key="id" responsive-layout="scroll">
          <template #empty>
            <EmptyState compact title="Aucune tâche planifiée enregistrée." icon="pi pi-calendar-times" />
          </template>
          <Column field="nom" header="Tâche" />
          <Column header="État">
            <template #body="{ data }">
              <Tag :severity="ETATS_TACHE[data.etat]?.severity" :value="ETATS_TACHE[data.etat]?.libelle" />
            </template>
          </Column>
          <Column header="Dernière exécution">
            <template #body="{ data }">{{ formaterDate(data.derniereExecution) }}</template>
          </Column>
          <Column header="Dernier échec">
            <template #body="{ data }">{{ formaterDate(data.dernierEchec) }}</template>
          </Column>
        </DataTable>
      </template>
    </section>
  </div>
</template>
