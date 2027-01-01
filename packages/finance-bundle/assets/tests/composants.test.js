// @vitest-environment jsdom
// Rendu des composants du package Finances avec une API simulée ; tout avertissement Vue fait échouer le test.
import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { createApp, defineComponent, h, nextTick, reactive } from 'vue';
import PrimeVue from 'primevue/config';
import ToastService from 'primevue/toastservice';
import Tooltip from 'primevue/tooltip';
import Skeleton from 'primevue/skeleton';
import Select from 'primevue/select';
import Textarea from 'primevue/textarea';

const route = { params: { id: '42' }, query: {}, meta: {} };
const gardes = [];
const router = { push: vi.fn(), replace: vi.fn() };
vi.mock('vue-router', () => ({ useRoute: () => route, useRouter: () => router, onBeforeRouteLeave: (g) => gardes.push(g), onBeforeRouteUpdate: () => {} }));

vi.mock('@components', async () => ({
    Card: (await import('@components/components/Card.vue')).default,
    ButtonDelete: defineComponent({ props: ['tooltip', 'label', 'message'], emits: ['confirm-delete'], setup: (p, { emit }) => () => h('button', { 'aria-label': p.tooltip, onClick: () => emit('confirm-delete') }, p.label) }),
    ValidatedInput: (await import('@components/components/Forms/ValidatedInput.vue')).default,
    validationRules: (await import('@components/utils/formValidation.js')).validationRules,
    validateField: (await import('@components/utils/formValidation.js')).validateField,
    Kpi: defineComponent({ props: ['label', 'value'], setup: (p) => () => h('div', { class: 'kpi' }, `${p.label}: ${p.value}`) }),
    ActionButtonVertical: defineComponent({ props: ['label'], emits: ['click'], setup: (p, { emit }) => () => h('button', { onClick: () => emit('click') }, p.label) }),
    EmptyState: (await import('@components/components/EmptyState.vue')).default,
    DepartementBadge: (await import('@components/components/Structure/DepartementBadge.vue')).default,
    ListSkeleton: (await import('@components/loader/ListSkeleton.vue')).default,
    ErrorState: defineComponent({ props: ['message'], setup: (p) => () => h('div', { class: 'erreur' }, p.message) }),
    ErrorView: defineComponent({ props: ['message'], setup: (p) => () => h('div', { class: 'erreur' }, p.message) }),
    HeaderComponent: defineComponent({ props: ['titre', 'description', 'icon', 'color', 'showBack', 'backUrl'], setup: (p, { slots }) => () => h('header', [h('h1', p.titre), slots.actions?.()]) }),
    DepartementSelect: (await import('@components/components/Structure/DepartementSelect.vue')).default,
}));
vi.mock('@stores', () => ({ useUsersStore: () => ({ user: { id: 5 }, departements: [], departementDefaut: { id: 1 } }) }));
vi.mock('@utils/permissions', () => ({ hasPermission: () => true }));
vi.mock('@requests', () => ({ getAllDepartementsService: vi.fn(async () => ({ data: [] })) }));

// jsdom n'a pas de canvas : le graphique est remplacé par ses libellés.
vi.mock('primevue/chart', () => ({ default: { props: ['data'], setup: (p) => () => h('div', { class: 'graphique' }, p.data.labels.join(' | ')) } }));

// Confirmation PrimeVue (ConfirmDialog global du shell) : acceptée d'office dans les tests.
vi.mock('primevue/useconfirm', () => ({ useConfirm: () => ({ require: (options) => options.accept() }) }));

const api = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn(), patch: vi.fn(), delete: vi.fn() }));
vi.mock('@helpers/axios', () => ({ default: api }));
// Toasts des services (apiCall) : sans effet dans les tests.
vi.mock('@helpers/toast.js', () => ({ showSuccess: vi.fn(), showDanger: vi.fn(), showInfo: vi.fn(), showWarn: vi.fn() }));

import EtapeVerification from '../components/demande/EtapeVerification.vue';
import EtapeDemande from '../components/demande/EtapeDemande.vue';
import BonCommandeWorkflowTimeline from '../components/BonCommandeWorkflowTimeline.vue';
import DemandeAchatDetailView from '../views/DemandeAchatDetailView.vue';
import StatutTag from '../components/StatutTag.vue';
import { estFinalisee } from '../utils/finance';
import FinanceDashboardView from '../views/FinanceDashboardView.vue';
import FinanceConfigurationView from '../views/Configuration/FinanceConfigurationView.vue';
import EtapeServiceFait from '../components/demande/EtapeServiceFait.vue';
import EtapeFacture from '../components/demande/EtapeFacture.vue';
import ActionWorkflowDialog from '../components/ActionWorkflowDialog.vue';
import FournisseursView from '../views/FournisseursView.vue';
import FinanceAnalyseView from '../views/FinanceAnalyseView.vue';
import BudgetsView from '../views/BudgetsView.vue';
import HistoriqueDemande from '../components/HistoriqueDemande.vue';
import { anciennete } from '../utils/finance';

// jsdom ne fournit pas ResizeObserver (onglets PrimeVue) ni matchMedia (tableaux paginés).
globalThis.matchMedia ??= (query) => ({ matches: false, media: query, addEventListener() {}, removeEventListener() {}, addListener() {}, removeListener() {} });
globalThis.ResizeObserver ??= class { observe() {} unobserve() {} disconnect() {} };

let avertissements = [];
let montages = [];

const monter = async (composant, props = {}, ecouteurs = {}) => {
    const el = document.createElement('div');
    document.body.appendChild(el);
    const app = createApp(defineComponent({ setup: () => () => h(composant, { ...props, ...ecouteurs }) }));
    // Select et Textarea sont enregistrés globalement dans l'application (vues utilisant <Select> sans import).
    app.use(PrimeVue).use(ToastService).directive('tooltip', Tooltip).component('Skeleton', Skeleton).component('Select', Select).component('Textarea', Textarea);
    app.config.warnHandler = (msg) => avertissements.push(msg);
    app.mount(el);
    montages.push({ app, el });
    await attendre();
    return el;
};
const attendre = async () => { for (let i = 0; i < 6; i++) { await nextTick(); await new Promise(r => setTimeout(r, 0)); } };
const bouton = (el, texte) => [...el.querySelectorAll('button')].find(b => b.textContent.includes(texte));
const saisir = async (champ, valeur) => { champ.value = valeur; champ.dispatchEvent(new Event('input')); await attendre(); };
/** Ouvre la liste PrimeVue (Select de ValidatedInput) dont le champ porte cet id et renvoie ses options, rendues dans body. */
const ouvrirListe = async (el, id) => {
    el.querySelector(`#${id}`).closest('.p-select').click();
    await attendre();
    return [...document.querySelectorAll('.p-select-option')];
};
/** Sélectionne une option de Select PrimeVue : la sélection se fait au mousedown (le clic est stoppé). */
const selectionner = async (option) => { option.dispatchEvent(new MouseEvent('mousedown', { bubbles: true })); await attendre(); };

const TAUX = [
    { id: 1, taux: '20.00', libelle: 'Taux normal (20 %)', actif: true, parDefaut: true },
    { id: 2, taux: '5.50', libelle: 'Taux réduit (5,5 %)', actif: true, parDefaut: false },
    { id: 3, taux: '19.60', libelle: 'Ancien taux (19,6 %)', actif: false, parDefaut: false },
];

const commande = (surcharge = {}) => ({
    id: 42, statut: 'SOUMIS', objetDemande: 'Vidéoprojecteur', prestation: 'Fournitures', montantHt: '1000.00', montantTtc: '1200.00', tauxTva: '20.00',
    departement: { id: 1, libelle: 'MMI' }, demandeur: { id: 5, prenom: 'Alice', nom: 'DUPONT' }, receptions: [], pdfSigne: false,
    droits: { actions: [], champs: [], supprimer: false, deposerDocument: false, gererReceptions: false },
    ...surcharge,
});

beforeEach(() => {
    avertissements = [];
    Object.values(api).forEach(f => f.mockReset());
    router.push.mockReset();
    router.replace.mockReset();
});
afterEach(() => {
    montages.forEach(({ app, el }) => { app.unmount(); el.remove(); });
    montages = [];
    expect(avertissements, avertissements.join('\n')).toEqual([]);
});

describe('EtapeDemande : montants HT / TTC', () => {
    const monterEtape = async (form) => monter(EtapeDemande, {
        form, nouvelle: true, modifiable: () => true, tauxTva: TAUX, departements: [{ id: 1, libelle: 'MMI' }],
    });

    const vierge = () => reactive({ prestation: 'Fournitures', objetDemande: '', montantHt: null, montantTtc: null, tauxTva: '20.00', departement: 1, fournisseur: null, fournisseurPropose: null });

    it('calcule le TTC depuis le HT', async () => {
        const form = vierge();
        const el = await monterEtape(form);
        await saisir(el.querySelector('#demande-ht'), '100');
        expect(form.montantTtc).toBe(120);
    });

    it('calcule le HT depuis le TTC', async () => {
        const form = vierge();
        const el = await monterEtape(form);
        await saisir(el.querySelector('#demande-ttc'), '211');
        expect(form.montantHt).toBeCloseTo(175.83, 2);
    });

    it('ne réécrit pas un montant saisi et signale l\'écart', async () => {
        const form = reactive({ prestation: 'Fournitures', objetDemande: '', montantHt: null, montantTtc: null, tauxTva: '20.00', departement: 1, fournisseur: null, fournisseurPropose: null });
        const el = await monterEtape(form);
        await saisir(el.querySelector('#demande-ht'), '100');
        await saisir(el.querySelector('#demande-ttc'), '119');
        await saisir(el.querySelector('#demande-ht'), '200');
        expect(form.montantTtc).toBe('119');
        expect(el.textContent).toContain('ne correspond pas');
        bouton(el, 'Recalculer le TTC').click();
        await attendre();
        expect(form.montantTtc).toBe(240);
    });

    it('ne propose pas les taux désactivés', async () => {
        const form = reactive({ prestation: 'Fournitures', objetDemande: '', montantHt: null, montantTtc: null, tauxTva: '20.00', departement: 1, fournisseur: null, fournisseurPropose: null });
        const el = await monterEtape(form);
        const options = (await ouvrirListe(el, 'demande-taux')).map(o => o.textContent.trim());
        expect(options).toContain('Taux réduit (5,5 %)');
        expect(options).not.toContain('Ancien taux (19,6 %)');
    });
});

describe('Frise des étapes', () => {
    it('suit le statut', async () => {
        const el = await monter(BonCommandeWorkflowTimeline, { commande: commande({ statut: 'SERVICE_FAIT_CERTIFIE', dateDemande: '2026-10-01' }) });
        expect(el.querySelectorAll('.pi-check').length).toBe(4);
        expect(el.querySelector('[aria-current="step"]').textContent).toContain('Facture');
    });
});

describe('DemandeAchatDetailView', () => {
    const repondre = (c) => {
        api.get.mockImplementation(async (url) => {
            if (url === '/api/finance_taux_tvas') return { data: { member: TAUX, totalItems: TAUX.length } };
            if (url === '/api/finance_bon_commandes/42') return { data: c };
            if (url === '/api/mini/structure_services') return { data: { member: [] } };
            throw new Error('URL inattendue ' + url);
        });
    };

    it('affiche les seules actions fournies par le serveur et envoie la transition après confirmation', async () => {
        repondre(commande({
            droits: { actions: [{ action: 'avis_favorable', libelle: 'Avis favorable', severite: 'primary', commentaire: false, confirmer: true }], champs: [], supprimer: false, deposerDocument: false, gererReceptions: false },
        }));
        api.post.mockResolvedValue({ data: { statut: 'VERIFICATION_FINANCIERE', statutLibelle: 'Vérification financière' } });
        const el = await monter(DemandeAchatDetailView);

        expect(bouton(el, 'Avis favorable')).toBeTruthy();
        expect(bouton(el, 'Enregistrer')).toBeFalsy();
        expect(el.querySelector('#demande-objet').disabled).toBe(true);

        bouton(el, 'Avis favorable').click();
        await attendre();
        expect(api.post).toHaveBeenCalledWith('/api/finance_bon_commandes/42/transitions/avis_favorable', {});
        expect(api.patch).not.toHaveBeenCalled();
    });

    it('n\'envoie que les champs permis et modifiés', async () => {
        repondre(commande({
            statut: 'BROUILLON',
            droits: { actions: [], champs: ['objetDemande', 'montantHt', 'montantTtc', 'tauxTva', 'noteExplicative', 'prestation', 'centreFinancier', 'fournisseur', 'fournisseurPropose'], supprimer: true, deposerDocument: true, gererReceptions: false },
        }));
        api.patch.mockResolvedValue({ data: {} });
        const el = await monter(DemandeAchatDetailView);

        const objet = el.querySelector('#demande-objet');
        objet.value = 'Deux vidéoprojecteurs';
        objet.dispatchEvent(new Event('input'));
        await attendre();
        bouton(el, 'Enregistrer').click();
        await attendre();
        expect(api.patch).toHaveBeenCalledWith('/api/finance_bon_commandes/42', { objetDemande: 'Deux vidéoprojecteurs' }, expect.anything());
    });
});

describe('EtapeDemande : PDF à faire signer', () => {
    const monterSoumise = (surcharge, ecouteurs = {}) => monter(EtapeDemande, {
        form: reactive({ prestation: 'Fournitures', objetDemande: 'x', montantHt: '100', montantTtc: '120', tauxTva: '20.00', departement: 1, service: null }),
        commande: commande({ statut: 'SOUMIS', ...surcharge }), modifiable: () => false, tauxTva: TAUX, peutDeposer: true,
    }, ecouteurs);

    it('met en avant le PDF à signer tant que la demande soumise n\'a pas de document signé', async () => {
        const telecharger = vi.fn();
        const el = await monterSoumise({ pdfSigne: false }, { onTelechargerPdf: telecharger });
        expect(el.querySelector('#pdf-a-signer-titre')?.textContent).toContain('faire signer la demande');
        bouton(el, 'Télécharger le PDF à signer').click();
        expect(telecharger).toHaveBeenCalledWith(1);
        expect(bouton(el, 'Déposer le PDF signé')).toBeTruthy();
    });

    it('disparaît une fois le document déposé, ou en brouillon', async () => {
        expect((await monterSoumise({ pdfSigne: true })).querySelector('#pdf-a-signer-titre')).toBeNull();
        expect((await monterSoumise({ statut: 'BROUILLON' })).querySelector('#pdf-a-signer-titre')).toBeNull();
    });
});

describe('EtapeDemande : imputation département ou service', () => {
    const vierge = () => reactive({ prestation: 'Fournitures', objetDemande: '', montantHt: null, montantTtc: null, tauxTva: '20.00', departement: 1, service: null, fournisseur: null, fournisseurPropose: null });
    const choisir = async (el, valeur) => {
        const radio = el.querySelector(`input[name="demande-imputation"][value="${valeur}"]`);
        radio.checked = true;
        radio.dispatchEvent(new Event('change'));
        await attendre();
    };

    it('pré-remplit le département et bascule sur un service sans garder les deux', async () => {
        const form = vierge();
        const el = await monter(EtapeDemande, {
            form, nouvelle: true, modifiable: () => true, tauxTva: TAUX,
            departements: [{ id: 1, libelle: 'MMI' }], services: [{ id: 7, libelle: 'Informatique' }],
        });
        expect(el.querySelector('#demande-departement').textContent).toContain('MMI');
        expect(el.querySelector('#demande-service')).toBeNull();

        await choisir(el, 'service');
        expect(form.departement).toBeNull();
        await selectionner((await ouvrirListe(el, 'demande-service')).find(o => o.textContent.includes('Informatique')));
        expect(form.service).toBe(7);
        expect(el.textContent).toContain('validée par le service financier');

        await choisir(el, 'departement');
        expect(form.service).toBeNull();
        expect(form.departement).toBe(1);
    });

    it('sans département, impose un service', async () => {
        const form = reactive({ ...vierge(), departement: null });
        const el = await monter(EtapeDemande, { form, nouvelle: true, modifiable: () => true, tauxTva: TAUX, departements: [], services: [{ id: 7, libelle: 'Informatique' }] });
        expect(el.querySelector('#demande-service')).not.toBeNull();
        expect(el.querySelector('input[value="departement"]').disabled).toBe(true);
    });
});

describe('Service fait : bons de livraison et visa par réception', () => {
    const reception = (surcharge = {}) => ({
        id: 31, typeReception: 'TOTALE', prestationsConformes: true, dateEffectiveReception: '2026-11-03', montantTtcConstate: '1200.00',
        receptionnaire: { id: 5, prenom: 'Alice', nom: 'DUPONT' }, numerosMigo: [], visee: false, dateVisa: null, viseur: null,
        documents: [{ id: 7, nomFichier: 'BL-2026-118.pdf', dateDepot: '2026-11-03T10:00:00+01:00' }],
        ...surcharge,
    });
    const monterEtape = (receptions, droits = {}) => monter(EtapeServiceFait, {
        commande: commande({ statut: 'SERVICE_FAIT_CONSTATE', receptions }), atteinte: true, ...droits,
    });

    it('le service financier vise une réception avec ses numéros MIGO', async () => {
        api.post.mockResolvedValue({ data: { certifie: true, statut: 'SERVICE_FAIT_CERTIFIE' } });
        const el = await monterEtape([reception()], { gererReceptions: true, viserReceptions: true });
        expect(el.textContent).toContain('BL-2026-118.pdf');
        expect(el.textContent).toContain('1 réception(s) à viser');

        await saisir(el.querySelector('#migo-31'), '5000412345');
        bouton(el, 'Ajouter').click();
        await attendre();
        bouton(el, 'Viser cette réception').click();
        await attendre();
        expect(api.post).toHaveBeenCalledWith('/api/finance_receptions/31/viser', { numerosMigo: ['5000412345'] });
    });

    it('pas de visa sans bon de livraison', async () => {
        const el = await monterEtape([reception({ documents: [] })], { gererReceptions: true, viserReceptions: true });
        expect(el.textContent).toContain('doit être déposé avant le visa');
        expect(bouton(el, 'Viser cette réception').disabled).toBe(true);
    });

    it('le demandeur ajoute un bon de livraison tant que la réception n\'est pas visée', async () => {
        const el = await monterEtape([reception(), reception({ id: 32, visee: true, dateVisa: '2026-11-04', viseur: { id: 9, prenom: 'Max', nom: 'MAISTRE' } })], { bonsLivraison: true });
        expect(el.querySelector('#bl-ajout-31')).not.toBeNull();
        expect(el.querySelector('#bl-ajout-32')).toBeNull();
        expect(bouton(el, 'Viser cette réception')).toBeUndefined();
        expect(el.textContent).toContain('MAISTRE');
    });
});

describe('EtapeFacture : dates saisies dans l\'étape', () => {
    const ACTIONS = {
        recevoir_facture: { action: 'recevoir_facture', libelle: 'Facture reçue', severite: 'primary' },
        rejeter_facture: { action: 'rejeter_facture', libelle: 'Rejeter la facture', severite: 'danger', commentaire: true },
        payer: { action: 'payer', libelle: 'Paiement effectué', severite: 'primary' },
    };
    const monterFacture = (statut, actions, ecouteurs = {}) => monter(EtapeFacture, {
        form: reactive({ dateArriveeFacture: '', datePaiement: '', factureFinale: true }),
        commande: commande({ statut }), modifiable: () => false, atteinte: true, actions,
    }, ecouteurs);

    it('enregistre l\'arrivée de la facture avec sa date', async () => {
        const envoyer = vi.fn();
        const el = await monterFacture('SERVICE_FAIT_CERTIFIE', [ACTIONS.recevoir_facture], { onEnvoyer: envoyer });
        expect(el.querySelector('#facture-arrivee').tagName).toBe('SPAN');
        await saisir(el.querySelector('#facture-arrivee-saisie'), '2026-11-02');
        el.querySelector('#facture-arrivee-saisie').form.dispatchEvent(new Event('submit'));
        await attendre();
        expect(envoyer).toHaveBeenCalledWith(ACTIONS.recevoir_facture, { date: '2026-11-02' });
        expect(bouton(el, 'Facture reçue')).toBeUndefined();
    });

    it('enregistre le paiement ; le rejet de facture reste un bouton', async () => {
        const envoyer = vi.fn();
        const el = await monterFacture('FACTURE_RECUE', [ACTIONS.rejeter_facture, ACTIONS.payer], { onEnvoyer: envoyer });
        expect(bouton(el, 'Rejeter la facture')).toBeTruthy();
        await saisir(el.querySelector('#facture-paiement-saisie'), '2026-11-05');
        // Case PrimeVue : l'événement change bascule la valeur (cochée par défaut).
        el.querySelector('#facture-finale-saisie').dispatchEvent(new Event('change'));
        await attendre();
        bouton(el, 'Enregistrer le paiement').click();
        await attendre();
        expect(envoyer).toHaveBeenCalledWith(ACTIONS.payer, { date: '2026-11-05', factureFinale: false });
    });
});

describe('ActionWorkflowDialog : constatation du service fait', () => {
    it('exige au moins un bon de livraison en PDF', async () => {
        const valider = vi.fn();
        await monter(ActionWorkflowDialog, { visible: true, action: { action: 'constater_service_fait', libelle: 'Constater le service fait' }, montantTtc: '1200.00' }, { onValider: valider });
        const envoyer = [...document.querySelectorAll('button[type="submit"]')].find(b => b.textContent.includes('Constater'));
        expect(envoyer.disabled).toBe(true);

        const champ = document.querySelector('#sf-bl');
        const pdf = new File(['%PDF-1.4'], 'BL.pdf', { type: 'application/pdf' });
        const image = new File(['x'], 'photo.png', { type: 'image/png' });
        Object.defineProperty(champ, 'files', { value: [pdf, image], configurable: true });
        champ.dispatchEvent(new Event('change'));
        await attendre();
        expect(document.body.textContent).toContain('« photo.png » n\'est pas un PDF.');
        expect(envoyer.disabled).toBe(false);

        document.querySelector('#form-action-workflow').dispatchEvent(new Event('submit'));
        await attendre();
        expect(valider).toHaveBeenCalledWith(expect.objectContaining({ typeReception: 'TOTALE', bonsLivraison: [pdf] }));
    });
});

describe('FinanceDashboardView', () => {
    const liste = [
        commande({ id: 1, statut: 'SOUMIS', demandeur: { id: 5, prenom: 'Alice', nom: 'DUPONT' }, montantTtc: '120.00', montantHt: '100.00' }),
        commande({ id: 2, statut: 'PAYE', demandeur: { id: 9, prenom: 'Bob', nom: 'MARTIN' }, objetDemande: 'Ordinateurs', montantTtc: '2400.00', montantHt: '2000.00' }),
    ];
    const INDICATEURS = { total: 2, montantEngage: 2400, enInstruction: 1, attenteServiceFait: 0, parStatut: {}, departements: [] };
    const URL_LISTE = '/api/finance_bon_commandes';
    const URL_INDICATEURS = '/api/finance_bon_commandes/indicateurs';
    /** API simulée : la liste (pagination et filtres faits par le serveur) et les indicateurs. */
    const simulerApi = (membres, indicateurs = INDICATEURS) => api.get.mockImplementation(async (url) => (url === URL_INDICATEURS
        ? { status: 200, data: indicateurs }
        : { status: 200, data: { member: membres, totalItems: membres.length } }));
    const appels = (url) => api.get.mock.calls.filter(([u]) => u === url).map(([, config]) => config?.params ?? {});
    const dernierAppel = (url) => appels(url).at(-1);
    /** Délai des filtres texte du tableau (400 ms). */
    const apresDelai = async () => { await new Promise(r => setTimeout(r, 450)); await attendre(); };

    it('affiche les statuts en Tag et les indicateurs du serveur, et transmet le périmètre', async () => {
        api.get.mockReset();
        simulerApi(liste);
        const el = await monter(FinanceDashboardView);

        expect(el.querySelectorAll('.p-tag').length).toBe(2);
        expect(el.textContent).toContain('Demande soumise');
        expect(el.textContent).toContain('Payée');
        expect(el.textContent).toContain('Demandes: 2');
        expect(el.textContent).toContain('Montant engagé (TTC): 2');
        expect(dernierAppel(URL_LISTE)).toEqual(expect.objectContaining({ page: 1, itemsPerPage: 15, 'order[id]': 'desc' }));

        await selectionner((await ouvrirListe(el, 'finance-perimetre')).find(o => o.textContent.includes('Mes demandes')));
        expect(dernierAppel(URL_LISTE)).toEqual(expect.objectContaining({ perimetre: 'miennes', page: 1 }));
        expect(dernierAppel(URL_INDICATEURS)).toEqual({ perimetre: 'miennes' });
    });

    it('déroule le détail d\'une demande : cinq blocs aux couleurs des étapes', async () => {
        simulerApi([liste[1]]);
        const el = await monter(FinanceDashboardView);
        expect(el.querySelector('section[aria-label^="Étape"]')).toBeNull();

        el.querySelector('button.p-datatable-row-toggle-button, .p-datatable-row-toggle-button').click();
        await attendre();
        const blocs = [...el.querySelectorAll('section[aria-label^="Étape"]')];
        expect(blocs).toHaveLength(5);
        expect(blocs.map(b => b.className.match(/border-l-(\w+)-/)[1])).toEqual(['blue', 'amber', 'purple', 'teal', 'pink']);
        expect(blocs.map(b => b.querySelector('i').className.match(/text-(\w+)-600/)[1])).toEqual(['blue', 'amber', 'purple', 'teal', 'pink']);
        expect(el.textContent).toContain('Facture finale');
        expect(bouton(el, 'Ouvrir la demande')).toBeTruthy();
    });

    it('affiche le département ou le service d\'imputation et filtre côté serveur', async () => {
        api.get.mockReset();
        simulerApi([
            commande({ id: 1, objetDemande: 'Papier' }),
            commande({ id: 2, objetDemande: 'Serveur', departement: null, service: { id: 7, libelle: 'Informatique' } }),
        ]);
        const el = await monter(FinanceDashboardView);
        expect([...el.querySelectorAll('thead th')].map(th => th.textContent.trim())).toContain('Département / Service');
        expect(el.textContent).toContain('MMI');
        expect(el.textContent).toContain('Informatique');

        await saisir(el.querySelector('input[aria-label="Filtrer par Département / Service"]'), 'info');
        await apresDelai();
        expect(dernierAppel(URL_LISTE)).toEqual(expect.objectContaining({ structure: 'info', page: 1 }));
        expect(dernierAppel(URL_INDICATEURS)).toEqual({ structure: 'info' });
    });

    it('affiche le fournisseur référencé ou proposé et transmet la recherche', async () => {
        api.get.mockReset();
        simulerApi([
            commande({ id: 1, objetDemande: 'Papier', fournisseur: { id: 3, nomFournisseur: 'Bureau Vallée' } }),
            commande({ id: 2, objetDemande: 'Câbles', fournisseur: null, fournisseurPropose: 'LDLC' }),
        ]);
        const el = await monter(FinanceDashboardView);

        const entetes = [...el.querySelectorAll('thead th')].map(th => th.textContent.trim());
        expect(entetes).toContain('Fournisseur');
        expect(el.textContent).toContain('Bureau Vallée');
        expect(el.textContent).toContain('LDLC');

        await saisir(el.querySelector('input[aria-label="Rechercher"]'), 'câbles ldlc');
        await apresDelai();
        expect(dernierAppel(URL_LISTE)).toEqual(expect.objectContaining({ recherche: 'câbles ldlc' }));
    });

    it('exporte en xlsx toutes les demandes répondant aux critères (toutes pages)', async () => {
        simulerApi([
            commande({ id: 2, objetDemande: 'Câbles', fournisseur: null, fournisseurPropose: 'LDLC' }),
            commande({ id: 3, objetDemande: 'Souris', fournisseur: null, fournisseurPropose: 'LDLC Pro' }),
        ]);
        api.post.mockResolvedValue({ status: 200, data: 'xlsx', headers: { 'content-disposition': 'attachment; filename="demandes_achat_20261109.xlsx"' } });
        const creerUrl = vi.fn(() => 'blob:x');
        globalThis.URL.createObjectURL = creerUrl;
        globalThis.URL.revokeObjectURL = () => {};
        const clic = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {});
        const el = await monter(FinanceDashboardView);

        await saisir(el.querySelector('input[aria-label="Filtrer par Fournisseur"]'), 'ldlc');
        await apresDelai();
        bouton(el, 'Exporter').click();
        await attendre();

        expect(api.post).toHaveBeenCalledWith('/api/finance_bon_commandes/export-excel', { criteres: { fournisseur: 'ldlc', order: { id: 'desc' } } }, { responseType: 'blob' });
        expect(creerUrl).toHaveBeenCalled();
        expect(clic).toHaveBeenCalled();
        clic.mockRestore();
    });

    it('affiche un état vide sans demande', async () => {
        simulerApi([], { ...INDICATEURS, total: 0 });
        const el = await monter(FinanceDashboardView);
        expect(el.textContent).toContain('Aucune demande d\'achat');
    });

    it('affiche le total du serveur, pas la taille de la page', async () => {
        api.get.mockImplementation(async (url) => (url === URL_INDICATEURS
            ? { status: 200, data: { ...INDICATEURS, total: 1234 } }
            : { status: 200, data: { member: liste, totalItems: 1234 } }));
        const el = await monter(FinanceDashboardView);
        expect(el.textContent).toContain('1234 demande(s)');
        expect(el.textContent).toContain('Demandes: 1234');
    });

    it('filtre par département avec DepartementSelect dès qu\'il y en a plusieurs', async () => {
        api.get.mockReset();
        simulerApi(liste, { ...INDICATEURS, departements: [
            { id: 1, libelle: 'MMI', couleur: '#ec4899' },
            { id: 2, libelle: 'Informatique', couleur: '#3b82f6' },
        ] });
        const el = await monter(FinanceDashboardView);

        expect(el.querySelector('#finance-departement')).not.toBeNull();
        await selectionner((await ouvrirListe(el, 'finance-departement')).find(o => o.textContent.includes('Informatique')));
        expect(dernierAppel(URL_LISTE)).toEqual(expect.objectContaining({ departement: 2, page: 1 }));
    });
});

describe('FinanceConfigurationView', () => {
    it('liste les taux de TVA et crée un taux', async () => {
        api.get.mockImplementation(async (url) => (url === '/api/finance/droits'
            ? { data: { gererTauxTva: true } }
            : { data: { member: TAUX, totalItems: 3 } }));
        api.post.mockResolvedValue({ data: {} });
        const el = await monter(FinanceConfigurationView);

        expect(el.textContent).toContain('Taux normal (20 %)');
        expect(el.textContent).toContain('Désactivé');
        expect(el.textContent).toContain('Par défaut');

        bouton(el, 'Ajouter un taux').click();
        await attendre();
        const dialogue = document.body;
        await saisir(dialogue.querySelector('#taux-valeur'), '7');
        await saisir(dialogue.querySelector('#taux-libelle'), 'Taux test');
        dialogue.querySelector('button[type="submit"]').click();
        await attendre();
        expect(api.post).toHaveBeenCalledWith('/api/finance_taux_tvas', expect.objectContaining({ taux: '7', libelle: 'Taux test' }), expect.anything());
    });
});

describe('Tags de statut', () => {
    it('reprennent la couleur de l\'étape en cours', async () => {
        const cas = [
            ['SOUMIS', 'bg-blue-100!'],
            ['VERIFICATION_FINANCIERE', 'bg-amber-100!'],
            ['COMMANDE_VALIDEE', 'bg-teal-100!'],
            ['SERVICE_FAIT_CERTIFIE', 'bg-pink-100!'],
            ['PAYE', 'bg-pink-100!'],
            ['REJETE', 'bg-red-100!'],
            ['BROUILLON', 'bg-gray-100!'],
            ['CLOTURE', 'bg-emerald-100!'],
        ];
        for (const [statut, classe] of cas) {
            const el = await monter(StatutTag, { statut });
            expect(el.querySelector('.p-tag').className, statut).toContain(classe);
        }
    });
});

describe('Demande finalisée', () => {
    it('passe en vert quand tout est terminé (payée et soldée, ou clôturée)', async () => {
        const solde = await monter(StatutTag, { statut: 'PAYE', finalisee: true });
        expect(solde.querySelector('.p-tag').className).toContain('bg-emerald-100!');
        const partiel = await monter(StatutTag, { statut: 'PAYE', finalisee: false });
        expect(partiel.querySelector('.p-tag').className).toContain('bg-pink-100!');
        expect(estFinalisee({ statut: 'PAYE', factureFinale: true })).toBe(true);
        expect(estFinalisee({ statut: 'PAYE', factureFinale: false })).toBe(false);
        expect(estFinalisee({ statut: 'CLOTURE' })).toBe(true);
        expect(estFinalisee({ statut: 'SERVICE_FAIT_CERTIFIE', factureFinale: true })).toBe(false);
    });
});

describe('Document signé : décision sans ressaisie', () => {
    const avecDecision = (c) => commande({ statut: 'BROUILLON', pdfSigne: false, ...c, droits: { actions: [], champs: [], supprimer: true, deposerDocument: true, decisionDocument: true, gererReceptions: false } });

    it('propose avis favorable / refus et envoie le refus avec son motif', async () => {
        api.get.mockImplementation(async (url) => (url === '/api/finance_taux_tvas' ? { data: { member: TAUX, totalItems: 3 } } : { data: avecDecision() }));
        api.post.mockResolvedValue({ data: { success: true, statut: 'REJETE', pdfSigne: false } });
        const el = await monter(DemandeAchatDetailView);

        expect(bouton(el, 'Avis favorable : déposer le document signé')).toBeTruthy();
        bouton(el, 'La demande est refusée').click();
        await attendre();
        await saisir(document.body.querySelector('#refus-motif'), 'Hors budget');
        document.body.querySelector('button[type="submit"][form="form-refus"]').click();
        await attendre();

        const [url, corps] = api.post.mock.calls.find(([u]) => u.endsWith('/upload-signed-pdf'));
        expect(url).toBe('/api/finance_bon_commandes/42/upload-signed-pdf');
        expect(corps.get('decision')).toBe('defavorable');
        expect(corps.get('commentaire')).toBe('Hors budget');
        expect(corps.has('file')).toBe(false);
    });

    it('sans droit de décision, seul le dépôt simple est proposé', async () => {
        api.get.mockImplementation(async (url) => (url === '/api/finance_taux_tvas' ? { data: { member: TAUX, totalItems: 3 } } : { data: commande({ droits: { actions: [], champs: [], supprimer: false, deposerDocument: true, decisionDocument: false, gererReceptions: true } }) }));
        const el = await monter(DemandeAchatDetailView);
        expect(bouton(el, 'Avis favorable : déposer le document signé')).toBeFalsy();
        expect(bouton(el, 'Déposer le PDF signé')).toBeTruthy();
    });
});

describe('Cases à cocher de la vérification', () => {
    it('une case ValidatedInput par contrôle, libellé à côté, valeur booléenne', async () => {
        const form = reactive({ fournisseur: null, fournisseurPropose: null, numeroBonCommande: '', centreFinancier: '', colisAttendu: '', commandeSurMarche: false, dateLivraisonRenseignee: false, pjSurSifac: false });
        const el = await monter(EtapeVerification, { form, commande: commande(), modifiable: () => true, atteinte: true });
        const cases = [...el.querySelectorAll('input[type="checkbox"]')];
        expect(cases).toHaveLength(3);
        expect(el.querySelector('label[for="verif-pjSurSifac"]').textContent).toContain('Pièces jointes rattachées dans SIFAC');
        el.querySelector('#verif-pjSurSifac').dispatchEvent(new Event('change'));
        await attendre();
        expect(form.pjSurSifac).toBe(true);
    });
});

describe('Référentiel des fournisseurs', () => {
    const simuler = (gererFournisseurs) => api.get.mockImplementation(async (url) => ({
        data: url === '/api/finance/droits'
            ? { gererFournisseurs }
            : { member: [{ id: 3, nomFournisseur: 'Bureau Vallée', numeroFournisseur: '1650' }], totalItems: 1 },
    }));

    it('est consultable sans action de modification', async () => {
        simuler(false);
        const el = await monter(FournisseursView);

        expect(el.textContent).toContain('Bureau Vallée');
        expect(el.textContent).toContain('1650');
        expect(bouton(el, 'Ajouter un fournisseur')).toBeFalsy();
        expect(el.querySelector('[aria-label="Modifier Bureau Vallée"]')).toBeNull();
    });

    it('propose ajout, modification et suppression au service financier', async () => {
        simuler(true);
        const el = await monter(FournisseursView);

        expect(bouton(el, 'Ajouter un fournisseur')).toBeTruthy();
        expect(el.querySelector('[aria-label="Modifier Bureau Vallée"]')).toBeTruthy();
        expect(el.querySelector('[aria-label="Supprimer Bureau Vallée"]')).toBeTruthy();
    });

    it('affiche le n° SIFAC du fournisseur à la vérification', async () => {
        const fournisseur = { id: 3, nomFournisseur: 'Bureau Vallée', numeroFournisseur: '1650' };
        const form = reactive({ fournisseur, fournisseurPropose: null, numeroBonCommande: '', centreFinancier: '', colisAttendu: '', commandeSurMarche: false, dateLivraisonRenseignee: false, pjSurSifac: false });
        const el = await monter(EtapeVerification, { form, commande: commande({ fournisseur }), modifiable: () => true, atteinte: true });

        expect(el.textContent).toContain('N° fournisseur SIFAC : 1650');
    });
});

describe('Analyse des achats', () => {
    const ligne = (libelle, engage) => ({ libelle, engage, instruction: 0, nombre: 1 });
    const reponse = {
        annee: 2026, annees: [2026], departements: [],
        synthese: { demandes: 12, montantEngage: 7800, montantInstruction: 0, montantPaye: 100, montantMoyen: 650, tauxRejet: 0, partMarche: null, partCinqFournisseurs: 50, delaiEngagement: 4.5, delaiPaiement: null },
        mensuel: [{ mois: '2026-03', engage: 7800, instruction: 0, nombre: 12 }],
        structures: [{ ...ligne('MMI', 7800), type: 'Département' }],
        fournisseurs: Array.from({ length: 12 }, (_, i) => ({ ...ligne(`F${i + 1}`, 1200 - i * 100), numero: null })),
        types: [ligne('Fournitures', 7800)],
        statuts: [{ statut: 'PAYE', nombre: 12, montant: 7800 }],
    };

    it('affiche les indicateurs et regroupe les fournisseurs au-delà de dix', async () => {
        api.get.mockResolvedValue({ data: reponse });
        const el = await monter(FinanceAnalyseView);

        expect(api.get).toHaveBeenCalledWith('/api/finance_bon_commandes/analyse', { params: {} });
        expect(el.textContent).toContain('4,5 j');
        expect(el.textContent).toContain('F10 | Autres (2)');
    });
});

describe('Suivi', () => {
    it('signale l\'ancienneté et le retard des demandes en attente seulement', () => {
        const maintenant = new Date('2027-01-31T12:00:00');
        const depuis = (jour, statut = 'SOUMIS') => anciennete({ statut, dateDernierMouvement: `2027-01-${jour}T12:00:00` }, maintenant);

        expect(depuis('30')).toEqual({ jours: 1, severite: 'secondary' });
        expect(depuis('20')).toEqual({ jours: 11, severite: 'warn' });
        expect(depuis('05')).toEqual({ jours: 26, severite: 'danger' });
        expect(depuis('05', 'CLOTURE')).toBeNull();
    });

    it('affiche l\'historique, le plus récent en tête', async () => {
        const historique = [
            { id: 1, libelle: 'Soumettre la demande', auteurNom: 'Camille Durand', date: '2027-01-01T09:00:00', commentaire: null },
            { id: 2, libelle: 'Avis favorable', auteurNom: 'Alex Martin', date: '2027-01-02T09:00:00', commentaire: 'Accord' },
        ];
        const el = await monter(HistoriqueDemande, { historique });

        expect([...el.querySelectorAll('li')].map(li => li.querySelector('span').textContent)).toEqual(['Avis favorable', 'Soumettre la demande']);
        expect(el.textContent).toContain('Accord');
    });

    const lignes = [
        { type: 'departement', id: 1, libelle: 'MMI', couleur: 'ff0000', budgetId: 7, enveloppe: 100, engage: 150, instruction: 0, reste: -50 },
        { type: 'service', id: 2, libelle: 'Informatique', couleur: null, budgetId: null, enveloppe: null, engage: 0, instruction: 20, reste: null },
    ];

    it('signale une enveloppe dépassée et réserve la saisie au service financier', async () => {
        api.get.mockResolvedValue({ data: { annee: 2027, gerable: false, lignes } });
        const el = await monter(BudgetsView);

        expect(el.textContent).toContain('Dépassé');
        expect(el.textContent).toContain('Pas d\'enveloppe');
        expect(el.querySelector('[aria-label="Définir l\'enveloppe de MMI"]')).toBeFalsy();
    });

    it('propose la saisie des enveloppes au service financier', async () => {
        api.get.mockResolvedValue({ data: { annee: 2027, gerable: true, lignes } });
        const el = await monter(BudgetsView);

        expect(el.querySelector('[aria-label="Définir l\'enveloppe de Informatique"]')).toBeTruthy();
    });
});

describe('Duplication et saisie non enregistrée', () => {
    const source = { id: 42, statut: 'BROUILLON', prestation: 'Services', objetDemande: 'Maintenance annuelle', montantHt: '100.00', montantTtc: '120.00', tauxTva: '20.00', service: { id: 3 }, droits: { actions: [], champs: ['objetDemande'], supprimer: false }, historique: [] };
    const simuler = () => api.get.mockImplementation(async (url) => {
        if (url === '/api/finance_taux_tvas') return { data: { member: [{ id: 1, taux: '20.00', actif: true, parDefaut: true, libelle: '20 %' }], totalItems: 1 } };
        if (url === '/api/finance_bon_commandes/42') return { data: source };
        return { data: { member: [] } };
    });

    afterEach(() => { route.params = { id: '42' }; route.query = {}; gardes.length = 0; });

    it('préremplit une nouvelle demande à partir d\'une demande existante', async () => {
        simuler();
        route.params = {};
        route.query = { depuis: '42' };
        const el = await monter(DemandeAchatDetailView);

        expect(el.querySelector('[name="demande-objet"], #demande-objet').value).toBe('Maintenance annuelle');
        await expect(Promise.resolve(gardes.at(-1)())).resolves.toBe(true);
    });

    it('demande confirmation avant de quitter une saisie non enregistrée', async () => {
        simuler();
        const el = await monter(DemandeAchatDetailView);
        await expect(Promise.resolve(gardes.at(-1)())).resolves.toBe(true);

        const evenement = () => { const e = new Event('beforeunload', { cancelable: true }); window.dispatchEvent(e); return e.defaultPrevented; };
        expect(evenement()).toBe(false);
        const objet = el.querySelector('[name="demande-objet"], #demande-objet');
        objet.value = 'Autre objet';
        objet.dispatchEvent(new Event('input'));
        await attendre();
        expect(evenement()).toBe(true);
    });
});

describe('Contrôles de saisie', () => {
    const saisir = async (el, nom, valeur) => {
        const champ = el.querySelector(`[name="${nom}"], #${nom}`);
        champ.value = valeur;
        champ.dispatchEvent(new Event('input'));
        champ.dispatchEvent(new Event('blur'));
        await attendre();
        return champ;
    };

    it('borne les dates de la facture et explique le refus', async () => {
        const props = { form: {}, commande: { statut: 'SERVICE_FAIT_CERTIFIE' }, modifiable: () => false, atteinte: true, actions: [{ action: 'recevoir_facture', libelle: 'Enregistrer la facture' }] };
        const el = await monter(EtapeFacture, props);
        const champ = await saisir(el, 'facture-arrivee-saisie', '2999-01-01');

        expect(champ.getAttribute('max')).toMatch(/^\d{4}-\d{2}-\d{2}$/);
        expect(el.textContent).toContain('La date ne peut pas être dans le futur.');
        expect(bouton(el, 'Enregistrer l\'arrivée de la facture').disabled).toBe(true);
    });
});

describe('Réglage des notifications', () => {
    it('liste les événements renvoyés par le serveur', async () => {
        api.get.mockImplementation(async (url) => {
            if (url === '/api/finance/droits') return { data: { gererTauxTva: true } };
            if (url === '/api/finance/notifications') return { data: [{ type: 'avis_rendu', libelle: 'Un avis est rendu', description: '', actif: true }] };
            return { data: { member: [], totalItems: 0 } };
        });
        const el = await monter(FinanceConfigurationView);

        expect(el.textContent).toContain('Notifications du circuit');
        expect(el.textContent).toContain('Un avis est rendu');
    });
});
