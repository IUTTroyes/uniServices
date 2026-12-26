// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createApp, defineComponent, h, nextTick } from 'vue';
import PrimeVue from 'primevue/config';

const mocks = vi.hoisted(() => ({ etat: vi.fn(), liste: vi.fn(), creer: vi.fn(), supprimer: vi.fn() }));
vi.mock('@/service/jetonMcpService.js', () => ({
    getEtatMcpService: mocks.etat, getJetonsMcpService: mocks.liste, createJetonMcpService: mocks.creer, deleteJetonMcpService: mocks.supprimer,
}));
vi.mock('@helpers/toast', () => ({ showSuccess: vi.fn(), showWarn: vi.fn() }));
vi.mock('@components', async () => {
    const boite = (nom) => defineComponent({ props: ['title', 'message'], setup: (p, { slots }) => () => h('section', { 'data-composant': nom }, [p.title, p.message, slots.default?.()]) });
    return {
        ValidatedInput: (await import('./validatedInputStub.js')).default,
        validationRules: (await import('@components/utils/formValidation')).validationRules,
        Card: boite('card'), EmptyState: boite('vide'), ErrorState: boite('erreur'), HeaderComponent: boite('entete'), ListSkeleton: boite('attente'),
        ButtonDelete: defineComponent({ props: ['tooltip'], emits: ['confirm-delete'], setup: (p, { emit }) => () => h('button', { type: 'button', 'data-test': 'revoquer', onClick: () => emit('confirm-delete') }, p.tooltip) }),
    };
});

import JetonsMcpView from '../views/JetonsMcpView.vue';

const jeton = (id, libelle, extra = {}) => ({ id, libelle, creeLe: '2026-12-01T10:00:00+00:00', expireLe: '2999-01-01T10:00:00+00:00', utiliseLe: null, ...extra });
const attendre = async () => { for (let i = 0; i < 6; i += 1) { await Promise.resolve(); await nextTick(); } };
let app;
const monter = async () => {
    const el = document.createElement('div');
    document.body.appendChild(el);
    app = createApp(JetonsMcpView);
    app.use(PrimeVue).mount(el);
    await attendre();
    return el;
};

describe('Accès MCP', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        mocks.etat.mockResolvedValue({ actif: true, adresse: 'http://localhost/mcp' });
        mocks.liste.mockResolvedValue([jeton(1, 'Bureau'), jeton(2, 'Ancien', { expireLe: '2020-01-01T10:00:00+00:00' })]);
    });
    afterEach(() => { app.unmount(); document.body.innerHTML = ''; });

    it('affiche le jeton créé jusqu’à ce que la personne confirme l’avoir copié', async () => {
        mocks.creer.mockResolvedValue({ ...jeton(3, 'VS Code'), jeton: 'usmcp_secret' });
        const el = await monter();
        expect(el.querySelector('button[type=submit]').disabled).toBe(true);
        const champ = el.querySelector('#libelle');
        champ.value = 'VS Code';
        champ.dispatchEvent(new Event('input'));
        await attendre();
        el.querySelector('form').dispatchEvent(new Event('submit'));
        await attendre();

        expect(mocks.creer).toHaveBeenCalledWith({ libelle: 'VS Code', dureeJours: 30 });
        expect(el.querySelector('#mcp-jeton').value).toBe('usmcp_secret');
        [...el.querySelectorAll('button')].find((b) => b.textContent.includes('J’ai copié')).click();
        await attendre();
        expect(el.querySelector('#mcp-jeton')).toBeNull();
    });

    it('garde le nouveau jeton à l’écran quand la liste ne se recharge pas', async () => {
        mocks.creer.mockResolvedValue({ ...jeton(3, 'VS Code'), jeton: 'usmcp_secret' });
        const el = await monter();
        mocks.liste.mockRejectedValueOnce(new Error('panne'));
        const champ = el.querySelector('#libelle');
        champ.value = 'VS Code';
        champ.dispatchEvent(new Event('input'));
        await attendre();
        el.querySelector('form').dispatchEvent(new Event('submit'));
        await attendre();

        expect(el.querySelector('#mcp-jeton').value).toBe('usmcp_secret');
        expect(el.querySelector('[role="alert"]').textContent).toContain('n’a pas pu être actualisée');
        [...el.querySelectorAll('button')].find((b) => b.textContent.includes('Réessayer')).click();
        await attendre();
        expect(el.querySelector('[role="alert"]')).toBeNull();
        expect(el.querySelectorAll('[data-test="jeton"]')).toHaveLength(2);
    });

    it('signale un jeton expiré et recharge la liste après une révocation', async () => {
        const el = await monter();
        const lignes = el.querySelectorAll('[data-test="jeton"]');
        expect(lignes[0].textContent).not.toContain('Expiré');
        expect(lignes[1].textContent).toContain('Expiré');
        mocks.liste.mockResolvedValue([]);
        el.querySelector('[data-test="revoquer"]').click();
        await attendre();
        expect(mocks.supprimer).toHaveBeenCalledWith(1);
        expect(el.querySelectorAll('[data-test="jeton"]')).toHaveLength(0);
    });

    it('sans serveur MCP, n’offre pas de création mais permet encore de révoquer', async () => {
        mocks.etat.mockResolvedValue({ actif: false, adresse: null });
        const el = await monter();
        expect(el.querySelector('form')).toBeNull();
        expect(el.textContent).toContain('Serveur MCP non activé');
        expect(el.querySelectorAll('[data-test="revoquer"]')).toHaveLength(2);
    });
});
