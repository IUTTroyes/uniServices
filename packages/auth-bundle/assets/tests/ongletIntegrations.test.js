// @vitest-environment jsdom
// Onglet « Intégrations » de la fiche établissement : une saisie ne doit pas annuler une autre.
import { describe, it, expect, vi, afterEach } from 'vitest';
import { createApp, h, nextTick, reactive } from 'vue';
import PrimeVue from 'primevue/config';

vi.mock('@components', async () => ({
    ValidatedInput: (await import('./validatedInputStub.js')).default,
    validationRules: (await import('@components/utils/formValidation')).validationRules,
    Card: (await import('@components/components/Card.vue')).default,
}));

// Super administrateur par défaut ; `droits.superAdmin = false` simule un administrateur d'établissement.
const droits = vi.hoisted(() => ({ superAdmin: true }));
vi.mock('@utils/permissions', () => ({ hasPermission: (p) => p === 'isSuperAdmin' && droits.superAdmin }));

import OngletIntegrations from '../views/configuration/etablissements/OngletIntegrations.vue';

const organisation = (settings = {}, chiffrementDisponible = true) => reactive({
    integrations: {
        edusign: {
            libelle: 'Edusign',
            description: 'Émargement',
            champs: {
                enabled: { type: 'booleen', libelle: 'Activer Edusign', defaut: false },
                scope: { type: 'choix_multiples', libelle: 'Périmètre', options: ['FI', 'FC'], defaut: [] },
                apiUrl: { type: 'url', libelle: 'URL de l’API', defaut: null },
                apiKey: { type: 'secret', libelle: 'Clé API', defaut: null },
            },
        },
    },
    masqueSecret: '__secret_defini__',
    chiffrementDisponible,
    instance: { settings: {} },
    etablissements: [{ id: 1, settings }],
});

let montages = [];
const monter = async (settings, chiffrementDisponible) => {
    const org = organisation(settings, chiffrementDisponible);
    const enregistrements = [];
    const el = document.createElement('div');
    document.body.appendChild(el);
    // Comme EtablissementFicheView : l'établissement est lu dans l'objet réactif de l'organisation.
    const app = createApp({ render: () => h(OngletIntegrations, { organisation: org, etablissement: org.etablissements[0], onEnregistrer: (d) => enregistrements.push(d) }) });
    app.use(PrimeVue);
    app.mount(el);
    montages.push({ app, el });
    await nextTick();
    return { el, enregistrements };
};
afterEach(() => { montages.forEach(({ app, el }) => { app.unmount(); el.remove(); }); montages = []; droits.superAdmin = true; });

const activer = async (el) => { el.querySelector('#integration-edusign-enabled').click(); await nextTick(); };
const saisir = async (el, id, valeur) => {
    const input = el.querySelector(`#${id}`);
    input.value = valeur;
    input.dispatchEvent(new Event('input'));
    await nextTick();
};
const enregistrer = async (el) => {
    [...el.querySelectorAll('button')].find(b => b.textContent.includes('Enregistrer les intégrations')).click();
    await nextTick();
};

describe('onglet Intégrations', () => {
    it('conserve l’activation après la saisie de l’URL', async () => {
        const { el, enregistrements } = await monter();
        await activer(el);
        await saisir(el, 'integration-edusign-apiUrl', 'https://edusign.test');
        expect(el.querySelector('#integration-edusign-enabled').checked).toBe(true);
        await enregistrer(el);
        expect(enregistrements.at(-1).settings.integrations.edusign).toMatchObject({ enabled: true, apiUrl: 'https://edusign.test' });
    });

    it('conserve l’URL après l’activation', async () => {
        const { el, enregistrements } = await monter();
        await saisir(el, 'integration-edusign-apiUrl', 'https://edusign.test');
        await activer(el);
        await enregistrer(el);
        expect(enregistrements.at(-1).settings.integrations.edusign).toMatchObject({ enabled: true, apiUrl: 'https://edusign.test' });
    });

    it('conserve l’activation quand le serveur renvoie une intégration vide sous forme de tableau', async () => {
        const { el, enregistrements } = await monter({ integrations: { edusign: [] } });
        await activer(el);
        await saisir(el, 'integration-edusign-apiUrl', 'https://edusign.test');
        expect(el.querySelector('#integration-edusign-enabled').checked).toBe(true);
        await enregistrer(el);
        expect(enregistrements.at(-1).settings.integrations.edusign).toEqual({ enabled: true, apiUrl: 'https://edusign.test' });
    });

    it('bloque l’enregistrement tant que l’URL est invalide', async () => {
        const { el, enregistrements } = await monter();
        await saisir(el, 'integration-edusign-apiUrl', 'edusign');
        const bouton = [...el.querySelectorAll('button')].find(x => x.textContent.includes('Enregistrer les intégrations'));
        expect(el.textContent).toContain('Veuillez entrer une URL valide');
        expect(bouton.disabled).toBe(true);
        await enregistrer(el);
        expect(enregistrements).toHaveLength(0);
        await saisir(el, 'integration-edusign-apiUrl', 'http://localhost:8000/api');
        expect(bouton.disabled).toBe(false);
        await enregistrer(el);
        expect(enregistrements.at(-1).settings.integrations.edusign).toMatchObject({ apiUrl: 'http://localhost:8000/api' });
    });

    it('propose les choix multiples au format attendu par ValidatedInput', async () => {
        const { el } = await monter();
        expect(JSON.parse(el.querySelector('#integration-edusign-scope').dataset.options))
            .toEqual([{ label: 'FI', value: 'FI' }, { label: 'FC', value: 'FC' }]);
    });

    it('explique comment configurer APP_SETTINGS_KEY et désactive la saisie des clés si elle manque', async () => {
        const { el } = await monter({}, false);
        const message = el.querySelector('[data-test="chiffrement-indisponible"]');
        expect(message.textContent).toContain('APP_SETTINGS_KEY');
        expect(message.textContent).toContain('app:configuration:chiffrer-secrets');
        expect(el.querySelector('#integration-edusign-apiKey').disabled).toBe(true);
    });

    it('n’affiche pas l’explication quand le chiffrement est disponible', async () => {
        const { el } = await monter();
        expect(el.querySelector('[data-test="chiffrement-indisponible"]')).toBeNull();
        expect(el.querySelector('#integration-edusign-apiKey').disabled).toBe(false);
    });

    it('conserve l’activation après la saisie de la clé API', async () => {
        const { el, enregistrements } = await monter();
        await activer(el);
        await saisir(el, 'integration-edusign-apiKey', 'cle-secrete');
        expect(el.querySelector('#integration-edusign-enabled').checked).toBe(true);
        await enregistrer(el);
        expect(enregistrements.at(-1).settings.integrations.edusign).toMatchObject({ enabled: true, apiKey: 'cle-secrete' });
    });

    it('administrateur d’établissement : active l’intégration, mais URL et clé restent verrouillées', async () => {
        droits.superAdmin = false;
        const { el, enregistrements } = await monter({ integrations: { edusign: { apiUrl: 'https://edusign.test' } } });
        expect(el.querySelector('#integration-edusign-apiUrl').disabled).toBe(true);
        expect(el.querySelector('#integration-edusign-apiKey')).toBeNull();
        expect([...el.querySelectorAll('button')].some(b => b.textContent.includes('Revenir à la valeur commune'))).toBe(false);
        await activer(el);
        await enregistrer(el);
        expect(enregistrements.at(-1).settings.integrations.edusign).toEqual({ apiUrl: 'https://edusign.test', enabled: true });
    });
});
