// @vitest-environment jsdom
// Modale « Droits et affectations » : retrait d'un personnel d'un département (confirmé, confié à la vue parente) et
// abandon d'un département ajouté mais pas encore enregistré.
import { describe, it, expect, vi, afterEach } from 'vitest';
import { createApp, defineComponent, h, nextTick, reactive } from 'vue';
import PrimeVue from 'primevue/config';
import Dialog from 'primevue/dialog';
import Tabs from 'primevue/tabs';
import TabList from 'primevue/tablist';
import Tab from 'primevue/tab';
import TabPanels from 'primevue/tabpanels';
import TabPanel from 'primevue/tabpanel';
import Badge from 'primevue/badge';
import Message from 'primevue/message';
import Tag from 'primevue/tag';
import Button from 'primevue/button';
import Checkbox from 'primevue/checkbox';
import MultiSelect from 'primevue/multiselect';

vi.mock('@config/uniServices.js', () => ({ tools: [] }));
vi.mock('@utils', () => ({ CATEGORIES_PERSONNEL: [] }));
const droits = vi.hoisted(() => ({ superAdmin: false }));
vi.mock('@utils/permissions', () => ({ hasPermission: () => droits.superAdmin }));
vi.mock('@utils/roleCatalog', () => ({ moduleActif: () => true }));
vi.mock('@stores', () => ({ useUsersStore: () => ({ userId: 7 }) }));
vi.mock('@components', async () => {
    const vide = defineComponent({ setup: () => () => h('div') });
    return {
    ValidatedInput: (await import('./validatedInputStub.js')).default,
    ApplicationBadge: vide, HabilitationRoles: vide, ErrorState: vide, SimpleSkeleton: vide,
    // La confirmation (ConfirmDialog) est celle du composant partagé : ici, le clic vaut confirmation.
    ButtonDelete: defineComponent({
        props: ['tooltip', 'label', 'message'], emits: ['confirm-delete'],
        setup: (p, { emit, attrs }) => () => h('button', { ...attrs, 'data-message': p.message, onClick: () => emit('confirm-delete') }, p.label),
    }),
    };
});

import AccessPersonnelDialog from '../views/configuration/components/AccessPersonnelDialog.vue';

const departement = (id, departementId, libelle, defaut = false) => ({
    id, departementId, libelle, defaut, permissions: [], packages: [], diplomes: [], responsableParcoursDiplomes: [],
});

// jsdom n'a pas ResizeObserver, utilisé par TabList.
globalThis.ResizeObserver ??= class { observe() {} unobserve() {} disconnect() {} };

let montages = [];
const monter = async (personnel, onRetirer, autres = {}) => {
    const el = document.createElement('div');
    document.body.appendChild(el);
    const app = createApp({ render: () => h(AccessPersonnelDialog, { isVisible: true, personnel, onRetirerDepartement: onRetirer, ...autres }) });
    app.use(PrimeVue);
    for (const [nom, composant] of Object.entries({ Dialog, Tabs, TabList, Tab, TabPanels, TabPanel, Badge, Message, Tag, Button, Checkbox, MultiSelect })) {
        app.component(nom, composant);
    }
    app.mount(el);
    montages.push({ app, el });
    await nextTick();
    return el;
};
afterEach(() => { montages.forEach(({ app, el }) => { app.unmount(); el.remove(); }); montages = []; document.body.innerHTML = ''; droits.superAdmin = false; });

const personnel = (id, departements) => reactive({ id, nom: 'Martin', prenom: 'Alex', numeroHarpege: '1', departements, acces: null });

describe('retrait d’un personnel d’un département', () => {
    it('confie le retrait d’un département enregistré à la vue parente, après confirmation', async () => {
        const onRetirer = vi.fn();
        const p = personnel(12, [departement(5, 3, 'Informatique', true)]);
        await monter(p, onRetirer);
        const bouton = document.querySelector('[data-test="retrait-departement-5"]');
        expect(bouton.dataset.message).toContain('Informatique');
        expect(bouton.dataset.message).toContain('département par défaut');
        expect(bouton.dataset.message).not.toContain('votre propre compte');
        bouton.click();
        expect(onRetirer).toHaveBeenCalledWith(p.departements[0]);
        // La modale ne retire rien elle-même : la vue parente le fait une fois le serveur d'accord.
        expect(p.departements).toHaveLength(1);
    });

    it('prévient l’utilisateur qui se retire lui-même', async () => {
        await monter(personnel(7, [departement(5, 3, 'Informatique')]), vi.fn());
        expect(document.querySelector('[data-test="retrait-departement-5"]').dataset.message).toContain('votre propre compte');
    });

    it('ôte sans appel un département ajouté mais pas encore enregistré', async () => {
        const onRetirer = vi.fn();
        const p = personnel(12, [departement(5, 3, 'Informatique', true), { ...departement(null, 4, 'GEA'), nouveau: true }]);
        await monter(p, onRetirer);
        document.querySelector('[data-test="sous-onglet-departement-nouveau-4"]').click();
        await nextTick();
        expect(document.querySelector('[data-test="retrait-departement-nouveau-4"]')).toBeNull();
        document.querySelector('[data-test="annuler-departement-nouveau-4"]').click();
        await nextTick();
        expect(onRetirer).not.toHaveBeenCalled();
        expect(p.departements.map(d => d.departementId)).toEqual([3]);
        expect(document.querySelector('[data-test="annuler-departement-nouveau-4"]')).toBeNull();
    });
});

describe('révocation des jetons MCP', () => {
    const bouton = () => document.querySelector('[data-test="revoquer-jetons"]');

    it('est réservée au super administrateur, serveur MCP activé', async () => {
        await monter(personnel(12, []), vi.fn(), { mcpActif: true });
        expect(bouton()).toBeNull();
        droits.superAdmin = true;
        await monter(personnel(12, []), vi.fn(), { mcpActif: false });
        expect(bouton()).toBeNull();
    });

    it('nomme la personne et confie la révocation à la vue parente', async () => {
        droits.superAdmin = true;
        const onRevoquerJetons = vi.fn();
        await monter(personnel(12, []), vi.fn(), { mcpActif: true, onRevoquerJetons });
        expect(bouton().dataset.message).toContain('Alex Martin');
        bouton().click();
        expect(onRevoquerJetons).toHaveBeenCalledOnce();
    });
});
