// @vitest-environment jsdom
// Zone « Supprimer l’établissement » : inventaire, confirmation par le libellé exact, renvoi vers la console au-delà du seuil.
import { describe, it, expect, vi, afterEach } from 'vitest';
import { createApp, defineComponent, h, nextTick } from 'vue';
import PrimeVue from 'primevue/config';

const api = vi.hoisted(() => ({ get: vi.fn(), delete: vi.fn() }));
const push = vi.hoisted(() => vi.fn());
vi.mock('@helpers/axios', () => ({ default: api }));
vi.mock('vue-router', () => ({ useRouter: () => ({ push }) }));
vi.mock('@components', () => ({ ListSkeleton: defineComponent({ setup: () => () => h('div') }) }));

import SuppressionEtablissement from '../views/configuration/etablissements/SuppressionEtablissement.vue';

const inventaire = (total = 12) => ({
    libelle: 'Campus test', total, seuil: 20000, commande: 'php bin/console app:etablissement:supprimer 6', autorise: true, raison: null,
    supprimes: [{ table: 'structure_departement', libelle: 'Départements', nombre: 2 }],
    conserves: [{ cle: 'personnels_detaches', libelle: 'Personnels conservés', nombre: 1 }],
});
const attendre = async () => { for (let i = 0; i < 4; i++) { await nextTick(); await new Promise(r => setTimeout(r)); } };

let montages = [];
const monter = async (etablissement) => {
    const el = document.createElement('div');
    document.body.appendChild(el);
    const app = createApp({ render: () => h(SuppressionEtablissement, { etablissement }) });
    app.use(PrimeVue);
    app.mount(el);
    montages.push({ app, el });
    await nextTick();
    return el;
};
afterEach(() => { montages.forEach(({ app, el }) => { app.unmount(); el.remove(); }); montages = []; document.body.innerHTML = ''; vi.clearAllMocks(); });

const saisir = async (valeur) => {
    const input = document.querySelector('#confirmation-suppression');
    input.value = valeur;
    input.dispatchEvent(new Event('input'));
    await nextTick();
};
const bouton = () => document.querySelector('[data-test="confirmer-suppression"]');

describe('suppression d’un établissement', () => {
    it('demande de désactiver un établissement actif avant de le supprimer', async () => {
        const el = await monter({ id: 6, libelle: 'Campus test', actif: true });
        expect(el.querySelector('[data-test="ouvrir-suppression"]')).toBeNull();
        expect(el.textContent).toContain('désactivez-le d’abord');
    });

    it('n’active la suppression qu’avec le libellé exact', async () => {
        api.get.mockResolvedValue({ data: inventaire() });
        api.delete.mockResolvedValue({ status: 204 });
        const el = await monter({ id: 6, libelle: 'Campus test', actif: false });
        el.querySelector('[data-test="ouvrir-suppression"]').click();
        await attendre();
        expect(api.get).toHaveBeenCalledWith('/api/organisation/etablissements/6/suppression');
        expect(document.body.textContent).toContain('Départements');
        expect(bouton().disabled).toBe(true);
        await saisir('campus test');
        expect(bouton().disabled).toBe(true);
        await saisir('Campus test');
        expect(bouton().disabled).toBe(false);
        bouton().click();
        await attendre();
        expect(api.delete).toHaveBeenCalledWith('/api/etablissements/6', { params: { confirmation: 'Campus test' } });
        expect(push).toHaveBeenCalledWith('/auth/configuration/etablissements');
    });

    it('propose la commande console au-delà du seuil, sans bouton de suppression', async () => {
        api.get.mockResolvedValue({ data: inventaire(25000) });
        const el = await monter({ id: 6, libelle: 'Campus test', actif: false });
        el.querySelector('[data-test="ouvrir-suppression"]').click();
        await attendre();
        expect(document.querySelector('[data-test="commande-console"]').textContent).toContain('app:etablissement:supprimer 6');
        expect(bouton()).toBeNull();
    });
});
