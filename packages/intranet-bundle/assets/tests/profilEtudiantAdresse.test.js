import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { createApp, h, nextTick } from 'vue';

const mocks = vi.hoisted(() => ({ get: vi.fn(), update: vi.fn() }));
vi.mock('@requests', () => ({ getEtudiantService: mocks.get, updateEtudiantService: mocks.update, getGroupesService: vi.fn() }));
vi.mock('@stores', () => ({ useUsersStore: () => ({ isEtudiant: true, user: { id: 4 } }) }));
vi.mock('primevue/usetoast', () => ({ useToast: () => ({ add: vi.fn() }) }));
vi.mock('@components', async () => {
    const { h } = await import('vue');
    const vide = { render: () => null };
    return {
        ValidatedInput: {
            props: ['modelValue', 'name'], emits: ['update:modelValue', 'validation'],
            setup: (props, { emit }) => () => h('input', { name: props.name, value: props.modelValue, onInput: e => emit('update:modelValue', e.target.value) }),
        },
        validationRules: {}, ErrorState: vide, PermissionGuard: vide, ApplicationBadge: vide, PhotoUser: vide, SimpleSkeleton: vide, ScolariteEtudiant: vide,
    };
});

import ProfilEtudiant from '../../../../shared/components/components/Etudiant/ProfilEtudiant/ProfilEtudiant.vue';

const attendre = async () => { for (let i = 0; i < 6; i += 1) { await Promise.resolve(); await nextTick(); } };
const adresse = { adresse: '1 rue du Test', complement1: null, complement2: null, ville: 'Troyes', codePostal: '10000', pays: 'France' };
let app;
let el;

beforeEach(async () => {
    vi.clearAllMocks();
    mocks.get.mockResolvedValue({ id: 4, prenom: 'Alice', nom: 'Test', tel1: '0600000000', adresseEtudiante: adresse, adresseParentale: null });
    mocks.update.mockResolvedValue({});
    el = document.createElement('div');
    app = createApp({ render: () => h(ProfilEtudiant, { etudiantId: 4 }) });
    app.component('Button', { inheritAttrs: false, setup: (_, { attrs, slots }) => () => h('button', attrs, slots.default?.()) });
    app.component('Message', { setup: (_, { slots }) => () => h('p', slots.default?.()) });
    app.directive('tooltip', {});
    app.mount(el);
    await attendre();
    el.querySelector('[aria-label="Editer mes informations personnelles"]').click();
    await attendre();
});
afterEach(() => app.unmount());

const saisir = (nom, valeur) => { const champ = el.querySelector(`[name="${nom}"]`); champ.value = valeur; champ.dispatchEvent(new Event('input')); };
const enregistrer = async () => { [...el.querySelectorAll('button')].find(b => b.textContent === 'Enregistrer').click(); await attendre(); };

it('envoie l’adresse complète quand un seul de ses champs change', async () => {
    saisir('etudiant-ville', 'Reims');
    await nextTick();
    await enregistrer();
    expect(mocks.update).toHaveBeenCalledWith(4, { adresseEtudiante: { ...adresse, complement1: '', complement2: '', ville: 'Reims' } });
});

it('n’envoie que le téléphone quand lui seul change', async () => {
    saisir('tel1', '0611111111');
    await nextTick();
    await enregistrer();
    expect(mocks.update).toHaveBeenCalledWith(4, { tel1: '0611111111' });
});
