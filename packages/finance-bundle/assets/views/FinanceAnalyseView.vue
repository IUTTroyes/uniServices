<script setup>
import { useRouter } from 'vue-router';
import { ref, computed, onMounted } from 'vue';
import Select from 'primevue/select';
import DataTable from 'primevue/datatable';
import Column from 'primevue/column';
import { BanknotesIcon, ClockIcon, CheckCircleIcon, CalculatorIcon } from '@heroicons/vue/24/outline';
import { HeaderComponent, Kpi, Card, EmptyState, ErrorState, ListSkeleton, DepartementSelect, ActionButtonVertical } from '@components';
import { getFinanceAnalyseService } from '@/service/financeService';
import { formatMontant, messageErreurApi } from '@/utils/finance';
import RepartitionAnalyse from '@/components/RepartitionAnalyse.vue';
import StatutTag from '@/components/StatutTag.vue';

/**
 * Analyse et suivi des demandes d'achat. Les agrégats sont calculés par le serveur sur les seules demandes que la
 * personne connectée a le droit de voir.
 */
const router = useRouter();
const chargement = ref(true);
const erreur = ref('');
const analyse = ref(null);
const annee = ref(null); // null au premier appel : le serveur choisit l'année la plus récente
const departement = ref(null);

let demande = 0; // seule la dernière réponse est affichée
async function charger() {
    const numero = ++demande;
    erreur.value = '';
    chargement.value = true;
    try {
        const reponse = await getFinanceAnalyseService({
            ...(annee.value ? { annee: annee.value } : {}),
            ...(departement.value ? { departement: departement.value } : {}),
        });
        if (numero !== demande) return;
        analyse.value = reponse;
        annee.value = reponse.annee ?? 'toutes';
    } catch (e) {
        if (numero === demande) erreur.value = messageErreurApi(e, 'Impossible de charger l\'analyse.');
    } finally {
        if (numero === demande) chargement.value = false;
    }
}

const synthese = computed(() => analyse.value?.synthese ?? {});
const annees = computed(() => [
    { label: 'Toutes les années', value: 'toutes' },
    ...(analyse.value?.annees ?? []).map(a => ({ label: String(a), value: a })),
]);
const montant = (v) => (v === null || v === undefined ? '—' : formatMontant(v));
const nombre = (v, unite) => (v === null || v === undefined ? '—' : `${v.toLocaleString('fr-FR')} ${unite}`);

const mensuel = computed(() => (analyse.value?.mensuel ?? []).map(m => ({
    ...m,
    libelle: new Date(`${m.mois}-01T12:00:00`).toLocaleDateString('fr-FR', { month: 'short', year: '2-digit' }),
})));
const structures = computed(() => (analyse.value?.structures ?? []).map(s => ({ ...s, detail: s.type })));
const fournisseurs = computed(() => (analyse.value?.fournisseurs ?? []).map(f => ({ ...f, detail: f.numero })));

const indicateursSuivi = computed(() => [
    { libelle: 'Délai moyen de la demande au visa d\'engagement', valeur: nombre(synthese.value.delaiEngagement, 'j') },
    { libelle: 'Délai moyen de la facture au paiement', valeur: nombre(synthese.value.delaiPaiement, 'j') },
    { libelle: 'Part des montants engagés sur marché', valeur: nombre(synthese.value.partMarche, '%') },
    { libelle: 'Poids des 5 premiers fournisseurs', valeur: nombre(synthese.value.partCinqFournisseurs, '%') },
    { libelle: 'Demandes rejetées', valeur: nombre(synthese.value.tauxRejet, '%') },
]);

onMounted(charger);
</script>

<template>
    <div class="space-y-6">
        <HeaderComponent
            icon="pi pi-chart-pie"
            color="emerald"
            titre="Analyse des achats"
            description="Montants TTC (HT à défaut) des demandes que vous pouvez consulter, hors brouillons et demandes rejetées."
            :back-url="{ name: 'finance_dashboard' }"
        >
            <template #actions>
                <ActionButtonVertical icon="pi pi-money-bill" label="Budgets" @click="router.push({ name: 'finance_budgets' })" />
            </template>
        </HeaderComponent>

        <!-- Filtres de page : Select PrimeVue / DepartementSelect (hors ValidatedInput, voir ruleset.md). -->
        <div v-if="analyse" class="flex flex-wrap gap-2">
            <Select v-model="annee" :options="annees" option-label="label" option-value="value" aria-label="Année de la demande" size="small" @change="charger" />
            <DepartementSelect v-if="analyse.departements.length > 1" v-model="departement" :departements="analyse.departements" aria-label="Département" placeholder="Tous les départements" show-clear filter size="small" @update:model-value="charger" />
        </div>

        <ListSkeleton v-if="chargement && !analyse" />
        <ErrorState v-else-if="erreur" :message="erreur" />
        <EmptyState v-else-if="analyse && !synthese.demandes" title="Aucune demande à analyser" description="Aucune demande déposée sur cette sélection." icon="pi pi-chart-pie" />

        <div v-else-if="analyse" class="space-y-6" :class="{ 'opacity-60': chargement }">
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
                <Kpi label="Montant engagé" :value="montant(synthese.montantEngage)" :icon="BanknotesIcon" color="blue" description="Commandes validées et au-delà" />
                <Kpi label="En instruction" :value="montant(synthese.montantInstruction)" :icon="ClockIcon" color="amber" description="Avis, vérification, visa" />
                <Kpi label="Montant payé" :value="montant(synthese.montantPaye)" :icon="CheckCircleIcon" color="emerald" description="Demandes payées ou clôturées" />
                <Kpi label="Montant moyen" :value="montant(synthese.montantMoyen)" :icon="CalculatorIcon" color="purple" :description="`${synthese.demandes} demande(s) déposée(s)`" />
            </div>

            <RepartitionAnalyse titre="Évolution mensuelle" sous-titre="Selon la date de la demande" icone="pi pi-calendar" entete="Mois" :lignes="mensuel" :horizontal="false" />

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 items-start">
                <RepartitionAnalyse titre="Par département et service" icone="pi pi-sitemap" entete="Département / Service" :lignes="structures" :limite="10" />
                <RepartitionAnalyse titre="Par fournisseur" sous-titre="10 premiers montants" icone="pi pi-building" entete="Fournisseur" :lignes="fournisseurs" :limite="10" />
                <RepartitionAnalyse titre="Par type de prestation" icone="pi pi-tags" entete="Type" :lignes="analyse.types" />

                <Card title="Suivi" subtitle="Délais et points de vigilance" icon="pi pi-stopwatch" color="emerald">
                    <dl class="divide-y divide-gray-100 dark:divide-gray-800 text-sm">
                        <div v-for="i in indicateursSuivi" :key="i.libelle" class="flex justify-between gap-3 py-2">
                            <dt class="text-gray-600 dark:text-gray-400">{{ i.libelle }}</dt>
                            <dd class="font-semibold whitespace-nowrap">{{ i.valeur }}</dd>
                        </div>
                    </dl>
                </Card>
            </div>

            <Card title="Où en sont les demandes" subtitle="Nombre et montant par étape du circuit" icon="pi pi-list-check" color="emerald">
                <DataTable :value="analyse.statuts" data-key="statut" class="ui-table-compact">
                    <Column header="Statut">
                        <template #body="{ data }"><StatutTag :statut="data.statut" /></template>
                    </Column>
                    <Column field="nombre" header="Demandes" body-class="text-right" header-class="text-right" />
                    <Column header="Montant" body-class="text-right" header-class="text-right">
                        <template #body="{ data }">{{ formatMontant(data.montant) }}</template>
                    </Column>
                </DataTable>
            </Card>
        </div>
    </div>
</template>
