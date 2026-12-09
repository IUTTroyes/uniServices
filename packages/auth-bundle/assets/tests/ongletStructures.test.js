// @vitest-environment jsdom
// Onglet Structures : écriture par les opérations API Platform, direction par sa route, suppression confirmée.
import { describe, it, expect, vi, afterEach } from 'vitest';
import { createApp, defineComponent, h, nextTick } from 'vue';
import PrimeVue from 'primevue/config';

const requetes = vi.hoisted(() => ({
    getEtablissementStructuresService: vi.fn(), searchOrganisationPersonnelsService: vi.fn(), updateDirectionStructureService: vi.fn(),
    createDepartementService: vi.fn(), updateDepartementService: vi.fn(), deleteDepartementService: vi.fn(),
    createServiceService: vi.fn(), updateServiceService: vi.fn(), deleteServiceService: vi.fn(),
}));
const toast = vi.hoisted(() => ({ showDanger: vi.fn() }));
vi.mock('@requests', () => requetes);
vi.mock('@helpers/toast.js', () => toast);
vi.mock('@components', async () => ({
    ValidatedInput: (await import('./validatedInputStub.js')).default,
    validationRules: (await import('@components/utils/formValidation')).validationRules,
    ListSkeleton: defineComponent({ setup: () => () => h('div', { 'data-test': 'chargement' }) }),
    ErrorState: defineComponent({ props: ['message'], setup: (p) => () => h('div', { 'data-test': 'erreur' }, p.message) }),
    // La confirmation (ConfirmDialog) est celle du composant partagé : ici, le clic vaut confirmation.
    ButtonDelete: defineComponent({ props: ['tooltip'], emits: ['confirm-delete'], setup: (p, { emit }) => () => h('button', { 'data-test': 'supprimer', 'aria-label': p.tooltip, onClick: () => emit('confirm-delete') }) }),
}));
vi.mock('../views/configuration/etablissements/MembresStructure.vue', () => ({ default: defineComponent({ setup: () => () => h('div') }) }));

import OngletStructures from '../views/configuration/etablissements/OngletStructures.vue';

const attendre = async () => { for (let i = 0; i < 4; i++) { await nextTick(); await new Promise(r => setTimeout(r)); } };
const structures = () => ({
    departements: [{ id: 3, libelle: 'Informatique', actif: true, direction: [], membres: 0 }],
    services: [{ id: 4, libelle: 'Scolarité', actif: true, direction: [{ id: 7, libelle: 'Chef Test' }], membres: 2 }],
});

let montages = [];
const monter = async () => {
    const el = document.createElement('div');
    document.body.appendChild(el);
    const app = createApp({ render: () => h(OngletStructures, { etablissement: { id: 2, libelle: 'Campus' } }) });
    app.use(PrimeVue);
    app.mount(el);
    montages.push({ app, el });
    await attendre();
    return el;
};
afterEach(() => { montages.forEach(({ app, el }) => { app.unmount(); el.remove(); }); montages = []; document.body.innerHTML = ''; vi.clearAllMocks(); });

const saisir = async (selecteur, valeur) => {
    const input = document.querySelector(selecteur);
    input.value = valeur;
    input.dispatchEvent(new Event('input'));
    await nextTick();
};
const soumettre = async () => { document.querySelector('form').dispatchEvent(new Event('submit')); await attendre(); };

describe('onglet Structures', () => {
    it('crée un département par l’opération API Platform puis enregistre sa direction', async () => {
        requetes.getEtablissementStructuresService.mockResolvedValue(structures());
        requetes.createDepartementService.mockResolvedValue({ id: 11, libelle: 'GEA' });
        requetes.updateDirectionStructureService.mockResolvedValue([]);
        const el = await monter();
        expect(requetes.getEtablissementStructuresService).toHaveBeenCalledWith(2);
        [...el.querySelectorAll('button')].find(b => b.textContent.includes('Ajouter un département')).click();
        await attendre();
        await saisir('#structure-libelle', ' GEA ');
        await soumettre();
        expect(requetes.createDepartementService).toHaveBeenCalledWith({ libelle: 'GEA', actif: true, etablissement: '/api/etablissements/2' });
        expect(requetes.updateDirectionStructureService).toHaveBeenCalledWith('departements', 11, [], false);
        expect(requetes.getEtablissementStructuresService).toHaveBeenCalledTimes(2);
    });

    it('modifie un service sans changer son établissement et conserve sa direction', async () => {
        requetes.getEtablissementStructuresService.mockResolvedValue(structures());
        requetes.updateServiceService.mockResolvedValue({ id: 4 });
        requetes.updateDirectionStructureService.mockResolvedValue([]);
        const el = await monter();
        el.querySelector('[aria-label="Modifier Scolarité"]').click();
        await attendre();
        await soumettre();
        expect(requetes.updateServiceService).toHaveBeenCalledWith(4, { libelle: 'Scolarité', actif: true });
        expect(requetes.updateDirectionStructureService).toHaveBeenCalledWith('services', 4, [7], false);
    });

    it('n’envoie pas un libellé vide ou trop long', async () => {
        requetes.getEtablissementStructuresService.mockResolvedValue(structures());
        const el = await monter();
        [...el.querySelectorAll('button')].find(b => b.textContent.includes('Ajouter un service')).click();
        await attendre();
        await saisir('#structure-libelle', '   ');
        await soumettre();
        await saisir('#structure-libelle', 'x'.repeat(51));
        await soumettre();
        expect(document.body.textContent).toContain('50');
        expect(requetes.createServiceService).not.toHaveBeenCalled();
    });

    it('n’enregistre pas la direction si la structure est refusée', async () => {
        requetes.getEtablissementStructuresService.mockResolvedValue(structures());
        requetes.createServiceService.mockRejectedValue(new Error('422'));
        const el = await monter();
        [...el.querySelectorAll('button')].find(b => b.textContent.includes('Ajouter un service')).click();
        await attendre();
        await saisir('#structure-libelle', 'Scolarité');
        await soumettre();
        expect(requetes.updateDirectionStructureService).not.toHaveBeenCalled();
        expect(document.querySelector('#structure-libelle')).not.toBeNull();
    });

    it('supprime une structure après confirmation et recharge la liste', async () => {
        requetes.getEtablissementStructuresService.mockResolvedValue(structures());
        requetes.deleteServiceService.mockResolvedValue(undefined);
        const el = await monter();
        el.querySelector('[aria-label="Supprimer Scolarité"]').click();
        await attendre();
        expect(requetes.deleteServiceService).toHaveBeenCalledWith(4);
        expect(requetes.getEtablissementStructuresService).toHaveBeenCalledTimes(2);
    });

    it('signale un chargement impossible', async () => {
        requetes.getEtablissementStructuresService.mockRejectedValue(new Error('500'));
        const el = await monter();
        expect(el.querySelector('[data-test="erreur"]')).not.toBeNull();
    });
});
