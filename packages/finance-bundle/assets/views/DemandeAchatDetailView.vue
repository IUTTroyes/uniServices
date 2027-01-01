<script setup>
import { ref, computed, onMounted, onBeforeUnmount, watch } from 'vue';
import { useRoute, useRouter, onBeforeRouteLeave, onBeforeRouteUpdate } from 'vue-router';
import Button from 'primevue/button';
import Message from 'primevue/message';
import Tabs from 'primevue/tabs';
import TabList from 'primevue/tablist';
import Tab from 'primevue/tab';
import TabPanels from 'primevue/tabpanels';
import TabPanel from 'primevue/tabpanel';
import { useToast } from 'primevue/usetoast';
import { HeaderComponent, Card, ListSkeleton, ErrorState, ButtonDelete } from '@components';
import { useConfirmation } from '@composables/useConfirmation';
import { useUsersStore } from '@stores';
import { hasPermission } from '@utils/permissions';
import { getAllDepartementsService } from '@requests';
import {
    getFinanceBonCommandeDetailService,
    createFinanceBonCommandeService,
    updateFinanceBonCommandeService,
    deleteFinanceBonCommandeService,
    transitionFinanceBonCommandeService,
    updateFinanceReceptionService,
    uploadFinanceSignedPdfService,
    getFinanceSignedPdfBlobService,
    getFinancePdfBlobService,
    getFinanceTauxTvaService,
    getStructureServicesService,
    telechargerBlob,
} from '@/service/financeService';
import { ETAPES, etapeCourante, etapeTerminee, montantApi, iri, dateSaisie, formatMontant, messageErreurApi } from '@/utils/finance';
import HistoriqueDemande from '@/components/HistoriqueDemande.vue';
import BonCommandeWorkflowTimeline from '@/components/BonCommandeWorkflowTimeline.vue';
import PdfApercuDialog from '@/components/PdfApercuDialog.vue';
import ActionWorkflowDialog from '@/components/ActionWorkflowDialog.vue';
import EtapeDemande from '@/components/demande/EtapeDemande.vue';
import ResumeDemande from '@/components/demande/ResumeDemande.vue';
import EtapeVerification from '@/components/demande/EtapeVerification.vue';
import EtapeEngagement from '@/components/demande/EtapeEngagement.vue';
import EtapeServiceFait from '@/components/demande/EtapeServiceFait.vue';
import EtapeFacture from '@/components/demande/EtapeFacture.vue';

/**
 * Demande d'achat : création, saisie par étape et circuit de validation.
 * Les droits (actions possibles, champs modifiables) viennent du serveur avec la demande.
 */
const route = useRoute();
const router = useRouter();
const toast = useToast();
const { confirmer } = useConfirmation();
const userStore = useUsersStore();

/** Champs saisissables à la création (identique à FinanceWorkflow::champsCreation côté serveur). */
const CHAMPS_CREATION = ['prestation', 'objetDemande', 'montantHt', 'montantTtc', 'tauxTva', 'noteExplicative', 'centreFinancier', 'fournisseur', 'fournisseurPropose', 'departement', 'service'];
const CHAMPS_DATE = ['dateBonCommande', 'dateArriveeFacture', 'datePaiement'];
/** Champs saisis dans chaque onglet : « Enregistrer » n'apparaît en bas que si l'un d'eux est modifiable. */
const CHAMPS_ONGLET = {
    1: ['prestation', 'objetDemande', 'montantHt', 'montantTtc', 'tauxTva', 'noteExplicative', 'centreFinancier', 'fournisseur', 'fournisseurPropose'],
    2: ['fournisseur', 'numeroBonCommande', 'centreFinancier', 'colisAttendu', 'commandeSurMarche', 'dateLivraisonRenseignee', 'pjSurSifac'],
    3: ['dateBonCommande'],
    5: ['dateArriveeFacture', 'datePaiement', 'factureFinale'],
};
const ROLES_CREATION = ['ROLE_FINANCE_DEMANDEUR', 'ROLE_FINANCE_MANAGER'];

const nouvelle = computed(() => !route.params.id);
const chargement = ref(false);
const erreur = ref('');
const enregistrement = ref(false);
const envoi = ref(null);
const depot = ref(false);
const receptionEnregistree = ref(null);
const commande = ref(null);
const form = ref({});
const tauxTva = ref([]);
const departements = ref([]);
const services = ref([]);
const onglet = ref('1');
const apercu = ref(false);
const etapePdf = ref(5);
const actionEnCours = ref(null);
const dialogueAction = ref(false);

const droits = computed(() => commande.value?.droits ?? { actions: [], champs: [], supprimer: false, deposerDocument: false, gererReceptions: false, decisionDocument: false, bonsLivraison: false, viserReceptions: false });
const champsModifiables = computed(() => (nouvelle.value ? CHAMPS_CREATION : droits.value.champs));
const modifiable = (champ) => champsModifiables.value.includes(champ);
const statut = computed(() => commande.value?.statut ?? 'BROUILLON');
const enregistrable = (etape) => CHAMPS_ONGLET[etape].some(modifiable);
const atteinte = (etape) => etape === 1 || etapeTerminee(statut.value, etape - 1);
/** Montant commandé non encore constaté par une réception. */
const resteAReceptionner = computed(() => {
    const total = Number(commande.value?.montantTtc);
    if (!total) return null;
    const recu = (commande.value.receptions ?? []).reduce((s, r) => s + Number(r.montantTtcConstate || 0), 0);
    return Math.max(0, total - recu).toFixed(2);
});
const peutDupliquer = computed(() => hasPermission('canCreateFinanceDemande'));
const titre = computed(() => (nouvelle.value ? 'Nouvelle demande d\'achat' : `Demande d'achat : ${commande.value?.objetDemande || '#' + route.params.id}`));

/** Formulaire à partir de la demande reçue (ou vierge). */
function formulaireDepuis(c) {
    const parDefaut = tauxTva.value.find(t => t.parDefaut && t.actif);
    return {
        prestation: c?.prestation ?? 'Fournitures',
        objetDemande: c?.objetDemande ?? '',
        montantHt: c?.montantHt ?? null,
        montantTtc: c?.montantTtc ?? null,
        tauxTva: c ? (c.tauxTva ?? null) : (parDefaut?.taux ?? null),
        noteExplicative: c?.noteExplicative ?? '',
        centreFinancier: c?.centreFinancier ?? '',
        fournisseur: c?.fournisseur ?? null,
        fournisseurPropose: c?.fournisseurPropose ?? null,
        departement: c ? (c.departement?.id ?? null) : (departements.value.length === 1 ? departements.value[0].id : (userStore.departementDefaut?.id ?? null)),
        service: c?.service?.id ?? null,
        commandeSurMarche: Boolean(c?.commandeSurMarche),
        numeroBonCommande: c?.numeroBonCommande ?? '',
        dateBonCommande: dateSaisie(c?.dateBonCommande),
        dateLivraisonRenseignee: Boolean(c?.dateLivraisonRenseignee),
        pjSurSifac: Boolean(c?.pjSurSifac),
        colisAttendu: c?.colisAttendu ?? '',
        dateArriveeFacture: dateSaisie(c?.dateArriveeFacture),
        datePaiement: dateSaisie(c?.datePaiement),
        factureFinale: Boolean(c?.factureFinale),
    };
}

/** Valeur d'un champ telle que l'API l'attend. */
function valeurApi(champ, valeur) {
    if (champ === 'fournisseur') return iri('finance_fournisseurs', valeur);
    if (champ === 'departement') return iri('structure_departements', valeur);
    if (champ === 'service') return iri('structure_services', valeur);
    if (champ === 'montantHt' || champ === 'montantTtc') return montantApi(valeur);
    if (champ === 'tauxTva') return valeur === null || valeur === '' ? null : String(valeur);
    if (CHAMPS_DATE.includes(champ)) return valeur || null;
    if (typeof valeur === 'string') return valeur.trim() === '' ? null : valeur;
    return valeur;
}

/** Corps de la requête : uniquement les champs permis, et en modification uniquement ceux qui ont changé. */
function corps() {
    const reference = nouvelle.value ? null : formulaireDepuis(commande.value);
    const resultat = {};
    for (const champ of champsModifiables.value) {
        if (!(champ in form.value)) continue;
        const valeur = valeurApi(champ, form.value[champ]);
        if (reference && JSON.stringify(valeur) === JSON.stringify(valeurApi(champ, reference[champ]))) continue;
        resultat[champ] = valeur;
    }
    if (nouvelle.value && resultat.objetDemande === null) delete resultat.objetDemande;
    return resultat;
}

async function charger() {
    erreur.value = '';
    if (nouvelle.value) {
        commande.value = null;
        form.value = formulaireDepuis(null);
        if (route.query?.depuis) await reprendre(route.query.depuis);
        initial = JSON.stringify(form.value);
        return;
    }
    chargement.value = true;
    try {
        commande.value = await getFinanceBonCommandeDetailService(route.params.id);
        form.value = formulaireDepuis(commande.value);
        onglet.value = String(Math.max(1, etapeCourante(statut.value)));
    } catch (e) {
        erreur.value = messageErreurApi(e, 'Impossible de charger la demande.');
    } finally {
        chargement.value = false;
    }
}

/** Duplication : la nouvelle demande reprend la saisie d'une demande existante, sans rien de son circuit. */
async function reprendre(id) {
    try {
        const source = formulaireDepuis(await getFinanceBonCommandeDetailService(id));
        const tauxActif = tauxTva.value.some(t => t.actif && Number(t.taux) === Number(source.tauxTva));
        const repris = { ...form.value };
        for (const champ of CHAMPS_CREATION) {
            if (champ === 'departement' && !departements.value.some(d => d.id === source.departement)) continue;
            if (champ === 'tauxTva' && !tauxActif) continue;
            repris[champ] = source[champ];
        }
        if (source.service) repris.departement = null;
        // Nouvel objet : l'étape se recale sur l'imputation reprise.
        form.value = repris;
    } catch (e) {
        toast.add({ severity: 'warn', summary: 'Duplication impossible', detail: messageErreurApi(e), life: 5000 });
    }
}

const dupliquer = () => router.push({ name: 'finance_demande_new', query: { depuis: route.params.id } });

/** Saisie non enregistrée : on prévient avant de quitter la demande ou la page. */
let initial = '';
function saisieEnCours() {
    if (nouvelle.value) return initial !== '' && JSON.stringify(form.value) !== initial;
    return Boolean(commande.value) && Object.keys(corps()).length > 0;
}
const confirmerSortie = async () => !saisieEnCours() || confirmer({
    titre: 'Saisie non enregistrée',
    message: 'Quitter sans enregistrer ? Les modifications seront perdues.',
    libelle: 'Quitter sans enregistrer',
    danger: true,
});
onBeforeRouteLeave(confirmerSortie);
onBeforeRouteUpdate(confirmerSortie);
function avantDechargement(event) {
    if (!saisieEnCours()) return;
    event.preventDefault();
    event.returnValue = '';
}
window.addEventListener('beforeunload', avantDechargement);
onBeforeUnmount(() => window.removeEventListener('beforeunload', avantDechargement));

/** Enregistre la saisie ; renvoie false en cas d'échec. */
async function enregistrer({ silencieux = false } = {}) {
    const donnees = corps();
    if (!nouvelle.value && Object.keys(donnees).length === 0) return true;
    enregistrement.value = true;
    try {
        if (nouvelle.value) {
            const creee = await createFinanceBonCommandeService(donnees);
            initial = '';
            await router.replace({ name: 'finance_detail', params: { id: creee.id } });
            return true;
        }
        // Enregistrement silencieux avant une action : pas de toast de succès, l'erreur reste signalée ci-dessous.
        await updateFinanceBonCommandeService(route.params.id, donnees, !silencieux);
        await charger();
        return true;
    } catch (e) {
        if (silencieux) toast.add({ severity: 'error', summary: 'Enregistrement impossible', detail: messageErreurApi(e), life: 6000 });
        return false;
    } finally {
        enregistrement.value = false;
    }
}

/** Action du circuit : saisie complémentaire si besoin, confirmation, enregistrement préalable de la saisie. */
async function executer(action) {
    actionEnCours.value = action;
    if (action.commentaire || ['constater_service_fait', 'recevoir_facture', 'payer'].includes(action.action)) {
        dialogueAction.value = true;
        return;
    }
    if (action.confirmer && !(await confirmer({
        titre: action.libelle,
        message: `Confirmer « ${action.libelle} » ? Cette étape sera enregistrée à votre nom.`,
        libelle: action.libelle,
        danger: action.severite === 'danger',
    }))) return;
    await envoyerAction(action, {});
}

async function envoyerAction(action, donnees) {
    if (champsModifiables.value.length && !(await enregistrer({ silencieux: true }))) return;
    envoi.value = action.action;
    try {
        const resultat = await transitionFinanceBonCommandeService(route.params.id, action.action, donnees, false);
        toast.add({ severity: 'success', summary: action.libelle, detail: `Statut : ${resultat.statutLibelle}`, life: 3000 });
        dialogueAction.value = false;
        await charger();
    } catch (e) {
        toast.add({ severity: 'error', summary: 'Action impossible', detail: messageErreurApi(e), life: 6000 });
    } finally {
        envoi.value = null;
    }
}

async function supprimer() {
    try {
        await deleteFinanceBonCommandeService(route.params.id);
        commande.value = null;
        router.push({ name: 'finance_dashboard' });
    } catch {
        // Erreur affichée par apiCall.
    }
}

/** Dépôt du document signé ; avec `decision`, il vaut avis (favorable) ou refus, sans ressaisie. */
async function deposer({ fichier, decision = null, commentaire = '' }) {
    if (decision === 'favorable' && !(await confirmer({
        titre: 'Avis favorable',
        message: 'Le document signé vaut avis favorable : la demande passera à la vérification du service financier.',
        libelle: 'Confirmer l\'avis favorable',
    }))) return;
    const donnees = new FormData();
    if (fichier) donnees.append('file', fichier);
    if (decision) donnees.append('decision', decision);
    if (commentaire) donnees.append('commentaire', commentaire);
    depot.value = true;
    try {
        const resultat = await uploadFinanceSignedPdfService(route.params.id, donnees, false);
        const detail = decision === 'favorable' ? 'Avis favorable enregistré : la demande passe au service financier.'
            : (decision === 'defavorable' ? 'Refus enregistré : la demande est rejetée.' : 'Le PDF signé est enregistré.');
        toast.add({ severity: 'success', summary: decision ? 'Décision enregistrée' : 'Document déposé', detail, life: 3500 });
        if (resultat.statut) await charger();
    } catch (e) {
        toast.add({ severity: 'error', summary: 'Dépôt impossible', detail: messageErreurApi(e), life: 6000 });
    } finally {
        depot.value = false;
    }
}

async function consulterDocument() {
    try {
        const url = window.URL.createObjectURL(await getFinanceSignedPdfBlobService(route.params.id));
        window.open(url, '_blank', 'noopener');
        setTimeout(() => window.URL.revokeObjectURL(url), 60000);
    } catch (e) {
        toast.add({ severity: 'error', summary: 'Document indisponible', detail: messageErreurApi(e), life: 5000 });
    }
}

async function telechargerPdf(etape) {
    try {
        telechargerBlob(await getFinancePdfBlobService(route.params.id, etape), `demande_achat_${route.params.id}_etape_${etape}.pdf`);
    } catch (e) {
        toast.add({ severity: 'error', summary: 'PDF indisponible', detail: messageErreurApi(e), life: 5000 });
    }
}

async function enregistrerReception(id, donnees) {
    receptionEnregistree.value = id;
    try {
        await updateFinanceReceptionService(id, donnees);
        await charger();
    } catch {
        // Erreur affichée par apiCall.
    } finally {
        receptionEnregistree.value = null;
    }
}

/**
 * Départements où l'on peut créer une demande (le serveur le vérifie de toute façon).
 * SUPER_ADMIN est un rôle global, absent des permissions de département : il voit tous les départements.
 */
async function chargerDepartements() {
    const miens = (userStore.departements || []).filter(d => (d.departementPersonnel?.permissions || []).some(p => ROLES_CREATION.includes(p)));
    if (hasPermission('isSuperAdmin')) {
        try {
            const tous = await getAllDepartementsService();
            departements.value = Array.isArray(tous) ? tous : [];
            return;
        } catch { /* repli sur ses départements */ }
    }
    departements.value = miens;
}
// Accès direct à l'URL : les départements de la personne connectée arrivent parfois après le montage.
watch(() => [userStore.isLoaded, userStore.departements], () => { if (nouvelle.value) chargerDepartements(); });

watch(() => route.params.id, async () => {
    // La vue est réutilisée entre une demande et le formulaire de création.
    if (nouvelle.value && !departements.value.length) await chargerDepartements();
    await charger();
});

onMounted(async () => {
    try {
        tauxTva.value = await getFinanceTauxTvaService();
    } catch {
        tauxTva.value = [];
    }
    if (nouvelle.value) await chargerDepartements();
    await charger();
    try {
        services.value = await getStructureServicesService();
    } catch {
        services.value = [];
    }
});
</script>

<template>
    <div class="space-y-6">
        <HeaderComponent
            icon="pi pi-wallet"
            color="emerald"
            :titre="titre"
            :description="nouvelle ? 'Renseignez l\'objet, les montants et le département, puis enregistrez.' : 'Circuit de la demande : avis, vérification, engagement, service fait et paiement.'"
            :back-url="{ name: 'finance_dashboard' }"
        >
            <template #actions>
                <div class="flex flex-wrap items-center gap-2">
                    <Button v-if="!nouvelle && commande && peutDupliquer" label="Dupliquer" icon="pi pi-copy" severity="secondary" outlined size="small" @click="dupliquer" />
                    <Button v-if="!nouvelle && commande" label="Aperçu PDF" icon="pi pi-file-pdf" severity="secondary" outlined size="small" @click="etapePdf = 5; apercu = true" />
                    <ButtonDelete v-if="droits.supprimer" label="Supprimer" tooltip="Supprimer la demande" message="Supprimer définitivement cette demande d'achat ?" @confirm-delete="supprimer" />
                </div>
            </template>
        </HeaderComponent>

        <ListSkeleton v-if="chargement && !commande" />
        <ErrorState v-else-if="erreur" :message="erreur" />

        <template v-else>
            <Message v-if="statut === 'REJETE'" severity="error" :closable="false">
                Demande rejetée<span v-if="commande?.motifRejet"> : {{ commande.motifRejet }}</span>
            </Message>
            <Message v-else-if="commande?.avisDirecteur === 'DEMANDE_INFO' && statut === 'BROUILLON'" severity="warn" :closable="false">
                Précisions demandées : {{ commande.avisDirecteurCommentaire }} — complétez la demande puis soumettez-la à nouveau.
            </Message>

            <Message v-if="commande?.budget" :severity="commande.budget.depassement ? 'warn' : 'info'" :closable="false">
                <template v-if="commande.budget.depassement">Enveloppe {{ commande.budget.annee }} dépassée si cette demande est engagée : il reste {{ formatMontant(commande.budget.reste) }} sur {{ formatMontant(commande.budget.enveloppe) }}.</template>
                <template v-else>Enveloppe {{ commande.budget.annee }} : {{ formatMontant(commande.budget.reste) }} disponibles sur {{ formatMontant(commande.budget.enveloppe) }}.</template>
            </Message>

            <Card v-if="!nouvelle && commande" body-class="p-4">
                <BonCommandeWorkflowTimeline :commande="commande" :selection="Number(onglet)" @select-step="onglet = String($event)" />
            </Card>

            <EtapeDemande
                v-if="nouvelle"
                :form="form"
                nouvelle
                :modifiable="modifiable"
                :taux-tva="tauxTva"
                :departements="departements"
                :services="services"
            >
                <template #pied>
                    <div class="ml-auto flex gap-2">
                        <Button label="Annuler" severity="secondary" outlined size="small" @click="router.push({ name: 'finance_dashboard' })" />
                        <Button label="Créer la demande" icon="pi pi-save" size="small" :loading="enregistrement" @click="enregistrer()" />
                    </div>
                </template>
            </EtapeDemande>

            <div v-else-if="commande" class="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_18rem] gap-6 items-start">
            <aside class="lg:order-2 space-y-4" aria-label="Résumé et historique de la demande">
                <ResumeDemande :commande="commande" />
                <HistoriqueDemande :historique="commande.historique ?? []" />
            </aside>
            <Tabs v-model:value="onglet" class="lg:order-1 min-w-0">
                <TabList>
                    <Tab v-for="e in ETAPES" :key="e.id" :value="String(e.id)">
                        <span class="flex items-center gap-2 text-sm">
                            <span class="w-2.5 h-2.5 rounded-full" :class="atteinte(e.id) ? e.fond : 'bg-gray-300 dark:bg-gray-600'" aria-hidden="true" />
                            {{ e.id }}. {{ e.titre }}
                            <i v-if="etapeTerminee(statut, e.id)" class="pi pi-check text-emerald-600" aria-label="terminée" />
                            <i v-else-if="!atteinte(e.id)" class="pi pi-lock text-gray-400" aria-label="pas encore ouverte" />
                        </span>
                    </Tab>
                </TabList>
                <TabPanels>
                    <TabPanel value="1">
                        <EtapeDemande
                            :form="form"
                            :commande="commande"
                            :modifiable="modifiable"
                            :taux-tva="tauxTva"
                            :services="services"
                            :actions="droits.actions"
                            :envoi="envoi"
                            :peut-deposer="droits.deposerDocument"
                            :peut-decider="droits.decisionDocument"
                            :peut-creer-fournisseur="droits.gererReceptions"
                            :depot-en-cours="depot"
                            @executer="executer"
                            @deposer="deposer"
                            @consulter-document="consulterDocument"
                            @telecharger-pdf="telechargerPdf"
                        >
                            <template #pied>
                                <Button v-if="enregistrable(1)" label="Enregistrer" icon="pi pi-save" severity="secondary" outlined size="small" :loading="enregistrement" @click="enregistrer()" />
                            </template>
                        </EtapeDemande>
                    </TabPanel>
                    <TabPanel value="2">
                        <EtapeVerification :form="form" :commande="commande" :modifiable="modifiable" :atteinte="atteinte(2)" :actions="droits.actions" :envoi="envoi" :peut-creer-fournisseur="droits.gererReceptions" @executer="executer">
                            <template #pied>
                                <Button v-if="enregistrable(2)" label="Enregistrer" icon="pi pi-save" severity="secondary" outlined size="small" :loading="enregistrement" @click="enregistrer()" />
                            </template>
                        </EtapeVerification>
                    </TabPanel>
                    <TabPanel value="3">
                        <EtapeEngagement :form="form" :commande="commande" :modifiable="modifiable" :atteinte="atteinte(3)" :actions="droits.actions" :envoi="envoi" @executer="executer">
                            <template #pied>
                                <Button v-if="enregistrable(3)" label="Enregistrer" icon="pi pi-save" severity="secondary" outlined size="small" :loading="enregistrement" @click="enregistrer()" />
                            </template>
                        </EtapeEngagement>
                    </TabPanel>
                    <TabPanel value="4">
                        <EtapeServiceFait :commande="commande" :atteinte="atteinte(4)" :gerer-receptions="droits.gererReceptions" :bons-livraison="droits.bonsLivraison" :viser-receptions="droits.viserReceptions" :actions="droits.actions" :envoi="envoi" :reception-enregistree="receptionEnregistree" @executer="executer" @enregistrer-reception="enregistrerReception" @recharger="charger" />
                    </TabPanel>
                    <TabPanel value="5">
                        <EtapeFacture :form="form" :commande="commande" :modifiable="modifiable" :atteinte="atteinte(5)" :actions="droits.actions" :envoi="envoi" @executer="executer" @envoyer="envoyerAction">
                            <template #pied>
                                <Button v-if="enregistrable(5)" label="Enregistrer" icon="pi pi-save" severity="secondary" outlined size="small" :loading="enregistrement" @click="enregistrer()" />
                            </template>
                        </EtapeFacture>
                    </TabPanel>
                </TabPanels>
            </Tabs>
            </div>
        </template>

        <PdfApercuDialog v-model:visible="apercu" :commande-id="route.params.id" :etape-initiale="etapePdf" />
        <ActionWorkflowDialog
            v-model:visible="dialogueAction"
            :action="actionEnCours"
            :montant-ttc="resteAReceptionner"
            :date-facture="commande?.dateArriveeFacture?.slice(0, 10) ?? ''"
            :envoi="envoi !== null"
            @valider="envoyerAction(actionEnCours, $event)"
        />
    </div>
</template>
