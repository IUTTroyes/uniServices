<script setup>
import { computed, onMounted, ref } from 'vue';
import Chart from 'primevue/chart';
import { addDays, startOfMonth, subMonths } from 'date-fns';
import { Card, EmptyState, ErrorState, Kpi, ListSkeleton, ValidatedInput, validationRules, validateField } from '@components';
import { showDanger } from '@helpers/toast.js';
import { enregistrerParcautoService, exporterParcautoService, getTableauBordService } from '../service/parcautoService';
import { libelleOrdreMission } from './ordreMission';
import { dateHeure, erreurLocale, instant, jourLocal, messageErreur } from './parcautoDates';

const props = defineProps({ vehicules: Array });
const choixVehicules = computed(() => props.vehicules.map(v => ({
  value: v.id, label: v.immatriculation + ' · ' + v.libelle,
})));
const obligatoire = [validationRules.required];
const periode = ref({ debut: jourLocal(startOfMonth(subMonths(new Date(), 11))), fin: jourLocal(addDays(new Date(), 1)) });
const rapport = ref(null);
const periodeChargee = ref(null);
const recherche = ref({ vehicule: null, date: '' });
const resultats = ref(null);
const chargement = ref(false);
const exportEnCours = ref(false);
const rechercheEnCours = ref(false);
const erreur = ref('');
const erreurRecherche = ref('');
const hasError = ref(false);
const hasErrorRecherche = ref(false);
const euros = new Intl.NumberFormat('fr-FR', { style: 'currency', currency: 'EUR' });
const total = (champ) => rapport.value?.vehicules.reduce((somme, v) => somme + v[champ], 0) ?? 0;
const colonnes = [
  ['vehicule', 'Véhicule'], ['immatriculation', 'Immatriculation'], ['dernierDepart', 'Dernier départ avant la fin de période'],
  ['utilisation', 'Utilisation (%)'], ['missions', 'Missions'], ['kilometres', 'Distance (km)'],
  ['litres', 'Carburant (L)'], ['consommation', 'L/100 km'], ['depenses', 'Dépenses (€)'],
  ['coutTotal', 'Coût de possession estimé (€)'], ['coutKm', '€/km'], ['reforme', 'Réforme estimée'], ['alertes', 'Alertes'],
];
const statuts = { demandee: 'Demandées', validee: 'Autorisées', en_cours: 'En cours', refusee: 'Refusées', annulee: 'Annulées', terminee: 'Terminées' };
const graphique = computed(() => {
  const mois = rapport.value?.activiteMensuelle ?? [];
  return {
    labels: mois.map(m => new Date(m.mois + '-01T12:00:00').toLocaleDateString('fr-FR', { month: 'short', year: '2-digit' })),
    datasets: [
      { label: 'Trajets classiques', data: mois.map(m => m.classiques), backgroundColor: '#2563eb' },
      { label: 'Urgences', data: mois.map(m => m.urgences), backgroundColor: '#d97706' },
    ],
  };
});
const indicateurs = [
  { champ: 'consommation', titre: 'Consommation', axe: 'Consommation moyenne (L/100 km)', couleur: '#2563eb' },
  { champ: 'entretien', titre: 'Entretien', axe: 'Dépenses d’entretien enregistrées (€)', couleur: '#0f766e' },
  { champ: 'coutTotal', titre: 'Coût total', axe: 'Coût de possession estimé (€)', couleur: '#7c3aed' },
];
const onglet = ref('consommation');
const indicateur = computed(() => indicateurs.find(i => i.champ === onglet.value));
const comparaison = computed(() => {
  const champ = indicateur.value.champ;
  return {
    labels: champ === 'consommation' ? [] : rapport.value.mois.map(mois => new Date(mois + '-01T12:00:00').toLocaleDateString('fr-FR', { month: 'short', year: 'numeric' })),
    datasets: rapport.value.vehicules.map((v, index) => {
      const couleur = ['#2563eb', '#0f766e', '#9333ea', '#c2410c'][index % 4];
      return {
        label: v.vehicule + ' · ' + v.immatriculation,
        data: champ === 'consommation'
          ? rapport.value.intervallesPleins[v.immatriculation].map(p => ({ ...p, x: Date.parse(p.fin), y: p.consommation }))
          : rapport.value.courbes[v.immatriculation].map(point => point[champ]),
        borderColor: couleur, backgroundColor: couleur, pointRadius: 4, spanGaps: false,
      };
    }),
  };
});
const datePlein = date => new Date(date).toLocaleDateString('fr-FR', { timeZone: 'Europe/Paris' });
const optionsComparaison = computed(() => ({
  ...(onglet.value === 'consommation' && {
    plugins: { tooltip: { callbacks: {
      title: items => datePlein(items[0].raw.fin),
      afterLabel: ({ raw }) => 'Du ' + datePlein(raw.debut) + ' au ' + datePlein(raw.fin) + ' · ' + raw.distance + ' km',
    } } },
  }),
  responsive: true, maintainAspectRatio: false, locale: 'fr-FR',
  scales: {
    y: { beginAtZero: true },
    x: onglet.value === 'consommation' ? {
      type: 'linear', min: Date.parse(periodeChargee.value.debut + 'T00:00:00'),
      max: Date.parse(periodeChargee.value.fin + 'T00:00:00') - 1,
      ticks: { maxTicksLimit: 8, callback: valeur => datePlein(valeur) },
    } : { type: 'category' },
  },
}));
const optionsGraphique = {
  responsive: true, maintainAspectRatio: false,
  scales: { x: { stacked: true }, y: { stacked: true, beginAtZero: true, ticks: { precision: 0 } } },
};
const urgences = computed(() => rapport.value?.activiteMensuelle.reduce((n, m) => n + m.urgences, 0) ?? 0);
const departs = computed(() => rapport.value?.activiteMensuelle.reduce((n, m) => n + m.classiques + m.urgences, 0) ?? 0);
const exportDisponible = computed(() => rapport.value?.vehicules.length && !chargement.value);

async function charger() {
  const dates = { ...periode.value };
  if (!Object.values(dates).every(date => validateField(date, obligatoire).isValid)) {
    erreur.value = 'Renseignez les deux dates du rapport.';
    return;
  }
  chargement.value = true;
  erreur.value = '';
  hasError.value = false;
  try {
    rapport.value = await getTableauBordService(dates);
    periodeChargee.value = dates;
  } catch (e) {
    rapport.value = null;
    console.error('Erreur lors du chargement du tableau de bord :', e);
    hasError.value = true;
  } finally {
    chargement.value = false;
  }
}

async function exporter() {
  exportEnCours.value = true;
  try {
    await exporterParcautoService(periodeChargee.value);
  } catch (e) {
    // Export sans toast côté service : le résultat d'une action passe par un toast.
    showDanger(messageErreur(e));
  } finally {
    exportEnCours.value = false;
  }
}

async function rechercher() {
  resultats.value = null;
  if (!Object.values(recherche.value).every(valeur => validateField(valeur, obligatoire).isValid)) {
    erreurRecherche.value = 'Renseignez le véhicule, la date et l’heure de l’infraction.';
    return;
  }
  rechercheEnCours.value = true;
  erreurRecherche.value = '';
  hasErrorRecherche.value = false;
  try {
    resultats.value = await enregistrerParcautoService('/infractions', {
      vehicule: recherche.value.vehicule,
      date: instant(recherche.value.date),
    }, false, false);
  } catch (e) {
    erreurRecherche.value = erreurLocale(e);
    if (!erreurRecherche.value) {
      console.error('Erreur lors de la recherche du conducteur :', e);
      hasErrorRecherche.value = true;
    }
  } finally {
    rechercheEnCours.value = false;
  }
}

onMounted(charger);
</script>

<template>
  <div class="grid w-full min-w-0 grid-cols-1 gap-5 [&>*]:min-w-0">
    <Card title="Tableau de bord du parc" icon="pi pi-chart-bar">
      <template #header-actions>
        <Button label="Exporter en CSV" icon="pi pi-download" severity="secondary" :loading="exportEnCours" :disabled="!exportDisponible" @click="exporter" />
      </template>
      <form class="mb-4 grid min-w-0 grid-cols-1 gap-3 sm:flex sm:flex-wrap sm:items-end" @submit.prevent="charger">
        <ValidatedInput v-model="periode.debut" name="pilotage-du" label="Du" type="native-date" :rules="obligatoire" />
        <ValidatedInput v-model="periode.fin" name="pilotage-au" label="Au (exclu)" type="native-date" :rules="obligatoire" />
        <Button type="submit" label="Actualiser" :loading="chargement" />
      </form>
      <Message v-if="erreur" severity="error">{{ erreur }}</Message>
      <ErrorState v-if="hasError" compact :show-navigation="false" />
      <ListSkeleton v-else-if="chargement" />
      <template v-else-if="rapport">
        <div class="mb-5 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
          <Kpi label="Missions terminées" :value="total('missions')" icon="pi pi-calendar" color="violet" />
          <Kpi label="Kilomètres parcourus" :value="total('kilometres')" icon="pi pi-map" color="blue" />
          <Kpi label="Dépenses enregistrées" :value="euros.format(total('depenses'))" icon="pi pi-wallet" color="blue" />
          <Kpi label="Coût de possession estimé" :value="rapport.vehicules.some(v => v.coutTotal == null) ? 'Amortissement inconnu' : euros.format(total('coutTotal'))" icon="pi pi-euro" color="emerald" />
        </div>
        <section class="mb-5">
          <h3 class="mb-2 font-semibold">Comparatif des véhicules</h3>
          <Tabs v-model:value="onglet" scrollable>
            <TabList><Tab v-for="i in indicateurs" :key="i.champ" :value="i.champ">{{ i.titre }}</Tab></TabList>
            <TabPanels>
              <TabPanel v-for="i in indicateurs" :key="i.champ" :value="i.champ">
                <template v-if="onglet === i.champ">
                  <p class="mb-2 font-medium">{{ i.axe }}</p>
                  <Chart v-if="comparaison.datasets.length" type="line" :data="comparaison" :options="optionsComparaison"
                         :aria-label="i.axe" class="relative h-60 w-full min-w-0 sm:h-72" />
                  <p v-if="i.champ === 'consommation'" class="text-sm text-muted-color">Chaque point indique la consommation depuis le plein précédent. Survolez-le pour voir les dates et la distance.</p>
                  <p v-for="serie in comparaison.datasets.filter(s => i.champ === 'coutTotal' && s.data.every(valeur => valeur == null))" :key="serie.label" class="text-sm text-muted-color">
                    {{ serie.label }} · Amortissement inconnu
                  </p>
                  <EmptyState v-if="!rapport.vehicules.length" title="Aucun véhicule à comparer" compact />
                </template>
              </TabPanel>
            </TabPanels>
          </Tabs>
        </section>
        <h3 class="mb-2 font-semibold">Réservations par statut · départ prévu sur la période</h3>
        <div class="mb-5 flex flex-wrap gap-2">
          <Tag v-for="(libelle, statut) in statuts" :key="statut" severity="secondary" :value="libelle + ' · ' + (rapport.statuts[statut] ?? 0)" />
        </div>
        <div class="grid gap-2 md:hidden">
          <EmptyState v-if="!rapport.vehicules.length" title="Aucun véhicule dans le rapport" compact />
          <details v-for="v in rapport.vehicules" :key="v.immatriculation" class="rounded-lg border border-surface-200 p-3 dark:border-surface-700">
            <summary class="cursor-pointer py-1 font-semibold">{{ v.vehicule }} · {{ v.immatriculation }}</summary>
            <dl class="mt-2 grid gap-2 text-sm">
              <div v-for="[champ, label] in colonnes.slice(2)" :key="champ" class="grid grid-cols-2 gap-2">
                <dt class="text-muted-color">{{ label }}</dt>
                <dd class="break-words">{{ v[champ] ?? 'Non disponible' }}<template v-if="champ === 'alertes' && !v.alertes">Aucune alerte détectée</template></dd>
              </div>
            </dl>
          </details>
        </div>
        <DataTable class="hidden max-w-full md:block" :pt="{ tableContainer: { class: 'max-w-full overflow-x-auto' } }" :value="rapport.vehicules" data-key="immatriculation" paginator :rows="10">
          <template #empty><EmptyState title="Aucun véhicule dans le rapport" icon="pi pi-chart-bar" compact /></template>
          <Column v-for="[champ, label] in colonnes" :key="champ" :field="champ" :header="label" sortable>
            <template #body="{ data }">
              <span v-if="champ === 'consommation' && data.consommation == null" class="text-sm text-muted-color">
                <i class="pi pi-info-circle" aria-hidden="true" />
                Deux pleins avec un kilométrage croissant sont nécessaires sur la période.
              </span>
              <span v-else-if="champ === 'alertes' && !data.alertes" class="text-sm text-muted-color">
                Aucune alerte détectée
              </span>
              <Tag v-else-if="champ === 'alertes'" severity="warn" :value="data.alertes" />
              <span v-else-if="champ === 'dernierDepart' && !data.dernierDepart">Aucun départ enregistré</span>
              <template v-else>{{ data[champ] }}</template>
            </template>
          </Column>
        </DataTable>
      </template>
    </Card>
    <Card v-if="rapport" title="Trajets commencés sur 12 mois" icon="pi pi-chart-bar">
      <p class="mb-3">{{ urgences }} en urgence sur {{ departs }} trajet(s) · jusqu’au {{ new Date(periodeChargee.fin + 'T00:00:00').toLocaleDateString('fr-FR') }} exclu</p>
      <Chart type="bar" :data="graphique" :options="optionsGraphique" class="relative h-60 w-full min-w-0 sm:h-72" aria-label="Départs mensuels classiques et urgents" />
    </Card>
    <Card title="Identifier un conducteur" icon="pi pi-search">
      <form class="mb-4 grid min-w-0 grid-cols-1 gap-3 sm:flex sm:flex-wrap sm:items-end" @submit.prevent="rechercher">
        <ValidatedInput v-model="recherche.vehicule" name="vehicule-infraction" label="Véhicule" type="select"
                        :options="choixVehicules" :rules="obligatoire" filter />
        <ValidatedInput v-model="recherche.date" name="date-infraction" label="Date et heure de l’infraction"
                        type="datetime-local" :step="1" :rules="obligatoire" />
        <Button type="submit" label="Rechercher" :loading="rechercheEnCours" />
      </form>
      <Message v-if="erreurRecherche" severity="error">{{ erreurRecherche }}</Message>
      <ErrorState v-if="hasErrorRecherche" compact :show-navigation="false" />
      <EmptyState v-else-if="resultats && !resultats.length" title="Aucun départ enregistré pour cet instant" icon="pi pi-search" compact />
      <ul v-else-if="resultats" class="grid gap-2">
        <li v-for="mission in resultats" :key="mission.id">
          <strong>{{ mission.nomConducteur }}</strong> · {{ libelleOrdreMission(mission) }} · {{ dateHeure(mission.departLe) }}
          – {{ mission.retourLe ? dateHeure(mission.retourLe) : 'retour en attente' }}
        </li>
      </ul>
    </Card>
  </div>
</template>
