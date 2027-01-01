<script setup>
import { ref, computed } from 'vue';
import { useRouter } from 'vue-router';
import Button from 'primevue/button';
import IconField from 'primevue/iconfield';
import InputIcon from 'primevue/inputicon';
import InputText from 'primevue/inputtext';
import Select from 'primevue/select';
import { useToast } from 'primevue/usetoast';
import { DocumentTextIcon, BanknotesIcon, ClockIcon, ShoppingBagIcon, PlusIcon } from '@heroicons/vue/24/outline';
import { HeaderComponent, Kpi, Card, EmptyState, ErrorState, ActionButtonVertical, DepartementSelect, DepartementBadge } from '@components';
import CustomDataTable from '@/components/CustomDataTable.vue';
import { hasPermission } from '@utils/permissions';
import { getFinanceIndicateursService, exportFinanceBonsCommandeExcelService, telechargerBlob } from '@/service/financeService';
import Tag from 'primevue/tag';
import { formatDate, formatMontant, nomPersonne, estFinalisee, anciennete, messageErreurApi } from '@/utils/finance';
import { STATUS_WORKFLOW_MAP } from '@/utils/workflowConstants';
import PdfApercuDialog from '@/components/PdfApercuDialog.vue';
import StatutTag from '@/components/StatutTag.vue';
import DetailLigneDemande from '@/components/DetailLigneDemande.vue';

const router = useRouter();
const toast = useToast();

// Tableau paginé côté serveur : filtres, tri, indicateurs et export portent sur toutes les demandes visibles
// (FinanceTableauCriteres côté API), pas seulement sur la page affichée.
const erreurChargement = ref(false);
const perimetre = ref('toutes'); // 'toutes' | 'a_traiter' | 'miennes' | 'en_cours'
const departement = ref(null);
const lignesOuvertes = ref({});
const apercu = ref(false);
const apercuId = ref(null);
const tableau = ref(null);
const exportEnCours = ref(false);
const recherche = ref(null);
const total = ref(0);
const indicateurs = ref(null);
const chargementIndicateurs = ref(true);

const PERIMETRES = [
    { valeur: 'toutes', libelle: 'Toutes les demandes visibles' },
    { valeur: 'a_traiter', libelle: 'À traiter par moi' },
    { valeur: 'miennes', libelle: 'Mes demandes' },
    { valeur: 'en_cours', libelle: 'En cours' },
];

const peutCreer = computed(() => hasPermission('canCreateFinanceDemande'));
const statutOptions = Object.entries(STATUS_WORKFLOW_MAP).map(([valeur, info]) => ({ valeur, libelle: info.label }));

/** Critères du parent transmis au tableau (un changement recharge la première page). */
const criteres = computed(() => ({
    ...(perimetre.value !== 'toutes' ? { perimetre: perimetre.value } : {}),
    ...(departement.value ? { departement: departement.value } : {}),
}));

/** Départements des demandes visibles, fournis par le serveur avec les indicateurs. */
const departements = computed(() => indicateurs.value?.departements ?? []);

// `param` : nom du critère côté API ; `sortField` : clé de tri acceptée par l'API.
const colonnes = computed(() => [
    { field: 'numeroBonCommande', key: 'reference', filterField: 'reference', sortField: 'reference', header: 'Référence', sortable: true, filter: { type: 'text', placeholder: 'BC, n°, CF…', param: 'reference' } },
    { field: 'objetDemande', header: 'Objet', sortable: true, filter: { type: 'text', placeholder: 'Objet…', param: 'objet' } },
    { field: 'fournisseurLibelle', sortField: 'fournisseur', header: 'Fournisseur', sortable: true, filter: { type: 'text', placeholder: 'Fournisseur…', param: 'fournisseur' } },
    { field: 'structureLibelle', key: 'structure', sortField: 'structure', header: 'Département / Service', sortable: true, filter: { type: 'text', placeholder: 'Dpt, service…', param: 'structure' } },
    { field: 'demandeurNom', sortField: 'demandeur', header: 'Demandeur', sortable: true, filter: { type: 'text', placeholder: 'Nom…', param: 'demandeur' } },
    { field: 'montantTtc', header: 'Montant TTC', sortable: true, bodyClass: 'text-right', headerClass: 'text-right' },
    { field: 'statut', header: 'Statut', filter: { type: 'select', options: statutOptions, optionLabel: 'libelle', optionValue: 'valeur', placeholder: 'Tous' } },
    { field: 'dateDemande', header: 'Demandée le', sortable: true },
    { field: null, key: 'actions', header: 'Actions', bodyClass: 'text-center' },
]);

/** Critères courants du tableau sans le tri, et le tri à part (forme attendue par l'export). */
function criteresCourants() {
    const parametres = tableau.value?.parametresRequete() ?? { ...criteres.value };
    const sansTri = {};
    const order = {};
    Object.entries(parametres).forEach(([cle, valeur]) => {
        const tri = /^order\[(.+)]$/.exec(cle);
        if (tri) order[tri[1]] = valeur;
        else sansTri[cle] = valeur;
    });
    return { sansTri, order };
}

// Indicateurs recalculés quand les critères changent (pas à chaque changement de page ou de tri).
let derniersCriteres = null;
async function chargerIndicateurs(forcer = false) {
    const { sansTri } = criteresCourants();
    const cle = JSON.stringify(sansTri);
    if (!forcer && cle === derniersCriteres) return;
    derniersCriteres = cle;
    chargementIndicateurs.value = true;
    try {
        indicateurs.value = await getFinanceIndicateursService(sansTri);
    } catch {
        indicateurs.value = null;
    } finally {
        chargementIndicateurs.value = false;
    }
}

function surChargement({ totalRecords }) {
    erreurChargement.value = false;
    total.value = totalRecords;
    chargerIndicateurs();
}

function surErreur() {
    erreurChargement.value = true;
    chargementIndicateurs.value = false;
}

function actualiser() {
    erreurChargement.value = false;
    tableau.value?.recharger();
    chargerIndicateurs(true);
}

const ouvrir = (id) => router.push({ name: 'finance_detail', params: { id } });
const creer = () => router.push({ name: 'finance_demande_new' });
function voirPdf(id) {
    apercuId.value = id;
    apercu.value = true;
}

/** Export xlsx de toutes les demandes qui répondent aux critères du tableau (toutes pages), dans l'ordre affiché. */
async function exporter() {
    if (!total.value) {
        toast.add({ severity: 'info', summary: 'Export', detail: 'Aucune demande à exporter.', life: 3000 });
        return;
    }
    const { sansTri, order } = criteresCourants();
    exportEnCours.value = true;
    try {
        const { blob, nom } = await exportFinanceBonsCommandeExcelService({ ...sansTri, order });
        telechargerBlob(blob, nom);
    } catch (e) {
        toast.add({ severity: 'error', summary: 'Export impossible', detail: messageErreurApi(e, 'Impossible de générer le fichier Excel.'), life: 5000 });
    } finally {
        exportEnCours.value = false;
    }
}
</script>

<template>
    <div class="space-y-6">
        <HeaderComponent
            icon="pi pi-wallet"
            color="emerald"
            titre="Finances & Achats"
            description="Suivez les demandes d'achat : avis, engagement, service fait et paiement."
            :show-back="false"
        >
            <template v-if="peutCreer" #actions>
                <ActionButtonVertical :icon="PlusIcon" label="Nouvelle demande" severity="success" @click="creer" />
            </template>
        </HeaderComponent>

        <section aria-label="Indicateurs" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <Kpi label="Demandes" :value="indicateurs?.total ?? '—'" :icon="DocumentTextIcon" color="blue" :loading="chargementIndicateurs" />
            <Kpi label="Montant engagé (TTC)" :value="indicateurs ? formatMontant(indicateurs.montantEngage) : '—'" :icon="BanknotesIcon" color="teal" description="Commandes validées ou payées" :loading="chargementIndicateurs" />
            <Kpi label="En instruction" :value="indicateurs?.enInstruction ?? '—'" :icon="ClockIcon" color="amber" description="Avis, vérification, visa" :loading="chargementIndicateurs" />
            <Kpi label="Service fait à constater" :value="indicateurs?.attenteServiceFait ?? '—'" :icon="ShoppingBagIcon" color="purple" description="Commande validée, pas encore certifiée" :loading="chargementIndicateurs" />
        </section>

        <Card title="Demandes d'achat" :subtitle="`${total} demande(s)`" icon="pi pi-list" color="emerald">
            <template #header-actions>
                <div class="flex flex-wrap items-center gap-2">
                    <!-- Filtres de liste : Select PrimeVue / DepartementSelect (hors ValidatedInput, voir ruleset.md). -->
                    <Select v-model="perimetre" :options="PERIMETRES" option-label="libelle" option-value="valeur" input-id="finance-perimetre" aria-label="Périmètre" size="small" />
                    <DepartementSelect v-if="departements.length > 1" v-model="departement" :departements="departements" input-id="finance-departement" aria-label="Département" placeholder="Tous les départements" show-clear filter size="small" />
                    <IconField>
                        <InputIcon class="pi pi-search" />
                        <InputText v-model="recherche" aria-label="Rechercher" placeholder="Rechercher…" />
                    </IconField>
                    <Button icon="pi pi-file-excel" label="Exporter" severity="secondary" outlined size="small" aria-label="Exporter le tableau au format Excel" :loading="exportEnCours" @click="exporter" />
                    <Button icon="pi pi-refresh" severity="secondary" text rounded aria-label="Actualiser" @click="actualiser" />
                </div>
            </template>

            <ErrorState v-if="erreurChargement" compact />
            <!-- Le tableau reste monté en cas d'erreur pour que « Actualiser » puisse relancer la requête. -->
            <CustomDataTable
                v-show="!erreurChargement"
                ref="tableau"
                v-model:expanded-rows="lignesOuvertes"
                v-model:global-filter="recherche"
                api-endpoint="/api/finance_bon_commandes"
                search-parameter="recherche"
                :params="criteres"
                :default-order="{ id: 'desc' }"
                :columns="colonnes"
                :rows-per-page-options="[15, 30, 50]"
                @charge="surChargement"
                @erreur="surErreur"
                filter-display="row"
                expandable
                :show-header="false"
                :show-footer="false"
                table-class="ui-table-compact"
            >
                <template #empty>
                    <EmptyState
                        title="Aucune demande d'achat"
                        description="Aucune demande ne correspond à ces critères."
                        icon="pi pi-inbox"
                        compact
                        :action-label="peutCreer ? 'Nouvelle demande' : ''"
                        action-icon="pi pi-plus"
                        @action="creer"
                    />
                </template>

                <template #body-reference="{ data }">
                    <div class="flex flex-col">
                        <span class="font-mono font-semibold">{{ data.numeroBonCommande ? `BC ${data.numeroBonCommande}` : `Demande n° ${data.id}` }}</span>
                        <span v-if="data.centreFinancier" class="text-sm text-gray-500 dark:text-gray-400">CF {{ data.centreFinancier }}</span>
                    </div>
                </template>
                <template #body-objetDemande="{ data }">
                    <div class="flex flex-col">
                        <span class="font-semibold line-clamp-1" :title="data.objetDemande">{{ data.objetDemande || 'Sans objet' }}</span>
                        <span v-if="data.prestation" class="text-sm text-gray-500 dark:text-gray-400">{{ data.prestation }}</span>
                    </div>
                </template>
                <template #body-fournisseurLibelle="{ data }">
                    <div v-if="data.fournisseur?.nomFournisseur" class="flex flex-col">
                        <span>{{ data.fournisseur.nomFournisseur }}</span>
                        <span v-if="data.fournisseur.numeroFournisseur" class="text-sm text-gray-500 dark:text-gray-400">{{ data.fournisseur.numeroFournisseur }}</span>
                    </div>
                    <span v-else-if="data.fournisseurPropose" class="italic text-gray-600 dark:text-gray-300" :title="'Fournisseur proposé, non encore référencé'">{{ data.fournisseurPropose }} <span class="text-xs">(proposé)</span></span>
                    <span v-else class="text-gray-400">—</span>
                </template>
                <template #body-structure="{ data }">
                    <div v-if="data.service" class="flex flex-col">
                        <span>{{ data.service.libelle }}</span>
                        <span class="text-sm text-gray-500 dark:text-gray-400">Service</span>
                    </div>
                    <DepartementBadge v-else-if="data.departement" :departement="data.departement" />
                    <span v-else class="text-gray-400">—</span>
                </template>
                <template #body-demandeurNom="{ data }">{{ nomPersonne(data.demandeur) }}</template>
                <template #body-montantTtc="{ data }">
                    <div class="flex flex-col items-end">
                        <span class="font-semibold">{{ formatMontant(data.montantTtc ?? data.montantHt) }}</span>
                        <span v-if="data.montantHt" class="text-sm text-gray-500 dark:text-gray-400">{{ formatMontant(data.montantHt) }} HT</span>
                    </div>
                </template>
                <template #body-statut="{ data }">
                    <div class="flex flex-col items-start gap-1">
                        <StatutTag :statut="data.statut" :finalisee="estFinalisee(data)" />
                        <template v-if="anciennete(data)">
                            <Tag v-if="anciennete(data).severite !== 'secondary'" icon="pi pi-clock" :severity="anciennete(data).severite" :value="`En retard : ${anciennete(data).jours} j`" />
                            <span v-else class="text-xs text-gray-500 dark:text-gray-400">depuis {{ anciennete(data).jours }} j</span>
                        </template>
                    </div>
                </template>
                <template #body-dateDemande="{ data }">{{ formatDate(data.dateDemande) }}</template>
                <template #body-actions="{ data }">
                    <div class="flex justify-center gap-1">
                        <Button icon="pi pi-folder-open" severity="secondary" text rounded :aria-label="`Ouvrir la demande ${data.id}`" @click.stop="ouvrir(data.id)" />
                        <Button icon="pi pi-file-pdf" severity="secondary" text rounded :aria-label="`Aperçu PDF de la demande ${data.id}`" @click.stop="voirPdf(data.id)" />
                    </div>
                </template>
                <template #expansion="{ data }">
                    <DetailLigneDemande :commande="data" @ouvrir="ouvrir(data.id)" @apercu="voirPdf(data.id)" />
                </template>
            </CustomDataTable>
        </Card>

        <PdfApercuDialog v-model:visible="apercu" :commande-id="apercuId" :choix-etape="false" />
    </div>
</template>
