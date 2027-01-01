// @vitest-environment jsdom
import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { createApp, h, nextTick, ref } from 'vue';
import { createPinia } from 'pinia';
import PrimeVue from 'primevue/config';

const api = vi.hoisted(() => ({ get: vi.fn() }));
vi.mock('@helpers/axios', () => ({ default: api }));
const router = vi.hoisted(() => ({ push: vi.fn(), getRoutes: () => [], resolve: () => ({ matched: [{ path: '/x' }], meta: {} }) }));
vi.mock('vue-router', () => ({ useRouter: () => router }));
vi.mock('@utils/permissions', () => ({ hasPermission: () => true }));
vi.mock('@stores', () => ({
  useUsersStore: () => ({ isPersonnel: false }),
  useSecurity: () => ({ hasPackage: () => true }),
  useAccessibiliteStore: () => ({ panneauOuvert: false }),
}));
window.matchMedia ??= (q) => ({ matches: false, media: q, addEventListener() {}, removeEventListener() {}, addListener() {}, removeListener() {} });

import RechercheGlobale from './RechercheGlobale.vue';
import { CLE_BUNDLES } from '@utils/distribution.js';

const etudiant = (id) => ({ type: 'etudiant', id, titre: `Alice Martin ${id}`, sousTitre: 'MMI', icone: 'pi pi-user', lien: `/intranet/trombinoscope?fiche=etudiant-${id}` });
const reponse = (total, nombre) => ({ data: { groupes: [{ type: 'etudiant', libelle: 'Étudiants', total, resultats: Array.from({ length: nombre }, (_, i) => etudiant(i + 1)) }] } });

const attendre = async (ms = 0) => { for (let i = 0; i < 5; i++) { await nextTick(); await vi.advanceTimersByTimeAsync(i === 0 ? ms : 0); } };

let app;
let visible;
const monter = async () => {
  const conteneur = document.createElement('div');
  document.body.appendChild(conteneur);
  visible = ref(false);
  app = createApp({ render: () => h(RechercheGlobale, { visible: visible.value, 'onUpdate:visible': (v) => { visible.value = v; } }) });
  app.config.warnHandler = () => {};
  app.provide(CLE_BUNDLES, [{ name: 'intranet', menu: { label: 'Intranet', items: [{ label: 'Agenda Martin', to: '/intranet/agenda' }] } }]);
  app.use(createPinia()).use(PrimeVue);
  app.mount(conteneur);
  await attendre();
};

const ctrlK = async () => { document.dispatchEvent(new KeyboardEvent('keydown', { key: 'k', ctrlKey: true })); await attendre(); };
const champ = () => document.querySelector('[role="combobox"]');
const saisir = async (texte) => { champ().value = texte; champ().dispatchEvent(new Event('input')); await attendre(300); };
const touche = async (key) => { champ().dispatchEvent(new KeyboardEvent('keydown', { key })); await attendre(); };
const options = () => [...document.querySelectorAll('[role="option"]')];
const active = () => document.getElementById(champ().getAttribute('aria-activedescendant'));
const annonce = () => document.querySelector('[data-test="recherche-annonce"]').textContent;

beforeEach(() => {
  vi.useFakeTimers();
  vi.clearAllMocks();
  document.body.innerHTML = '';
  api.get.mockResolvedValue(reponse(8, 5));
});
afterEach(() => { app.unmount(); vi.useRealTimers(); });

describe('RechercheGlobale', () => {
  it('s’ouvre avec Ctrl+K, nomme son champ et n’appelle rien sous deux caractères', async () => {
    await monter();
    expect(champ()).toBeNull();
    await ctrlK();

    expect(champ().getAttribute('aria-label')).toBe('Rechercher dans l’application');
    await saisir('m');
    expect(api.get).not.toHaveBeenCalled();
    expect(options()).toHaveLength(0);
  });

  it('groupe les pages et les personnes, annonce le nombre et propose « Voir tout »', async () => {
    await monter();
    await ctrlK();
    await saisir('martin');

    expect(api.get).toHaveBeenCalledWith('/api/recherche', { params: { q: 'martin' } });
    expect([...document.querySelectorAll('[role="group"]')].map((g) => g.getAttribute('aria-labelledby')))
      .toEqual(['recherche-groupe-page', 'recherche-groupe-etudiant']);
    expect(options()).toHaveLength(7);
    expect(options().at(-1).textContent).toContain('Voir tout : Étudiants (8)');
    expect(annonce()).toBe('9 résultats');
  });

  it('se parcourt au clavier : « Voir tout » déplie, Entrée ouvre la fiche', async () => {
    await monter();
    await ctrlK();
    await saisir('martin');
    expect(active().textContent).toContain('Agenda Martin');

    await touche('ArrowUp');
    expect(active().textContent).toContain('Voir tout');
    api.get.mockResolvedValue(reponse(8, 8));
    await touche('Enter');
    await attendre(10);
    expect(api.get).toHaveBeenLastCalledWith('/api/recherche', { params: { q: 'martin', type: 'etudiant' } });
    expect(options()).toHaveLength(9);
    expect(options().at(-1).textContent).toContain('Revenir');

    await touche('ArrowDown');
    await touche('Enter');
    expect(router.push).toHaveBeenCalledWith('/intranet/trombinoscope?fiche=etudiant-2');
    expect(visible.value).toBe(false);
  });

  it('ignore la réponse d’une saisie dépassée', async () => {
    let repondre;
    api.get.mockImplementationOnce(() => new Promise((resolve) => { repondre = resolve; })).mockResolvedValue({ data: { groupes: [] } });
    await monter();
    await ctrlK();
    await saisir('martin');
    await saisir('zzzz');
    repondre(reponse(1, 1));
    await attendre();

    expect(options()).toHaveLength(0);
    expect(annonce()).toBe('Aucun résultat');
    expect(document.body.textContent).toContain('Aucun résultat');
  });

  it('garde les pages et signale l’échec du serveur', async () => {
    vi.spyOn(console, 'error').mockImplementation(() => {});
    api.get.mockRejectedValue(new Error('réseau'));
    await monter();
    await ctrlK();
    await saisir('martin');

    expect(options()).toHaveLength(1);
    expect(document.querySelector('[role="alert"]').textContent).toContain('a échoué');
    expect(annonce()).toContain('a échoué');
  });

  it('indique la limite au département et permet de l’élargir', async () => {
    api.get.mockResolvedValue({ data: { groupes: [], departement: { libelle: 'MMI', limite: true, elargissement: 'tous' } } });
    await monter();
    await ctrlK();
    await saisir('zzzz');
    expect(document.body.textContent).toContain('Résultats du département MMI');
    expect(active().textContent).toContain('Chercher dans tous les départements');

    api.get.mockResolvedValue({ data: { groupes: [], departement: { libelle: 'MMI', limite: false, elargissement: 'tous' } } });
    await touche('Enter');
    await attendre(10);
    expect(api.get).toHaveBeenLastCalledWith('/api/recherche', { params: { q: 'zzzz', portee: 'tous' } });
    expect(active().textContent).toContain('Limiter au département MMI');
  });

  it('nomme le département de chaque résultat, avec sa couleur, au-delà d’un seul département', async () => {
    const resultat = { ...etudiant(1), departements: [{ libelle: 'GEA', couleur: 'ff8800' }] };
    const groupes = [{ type: 'etudiant', libelle: 'Étudiants', total: 1, resultats: [resultat] }];
    api.get.mockResolvedValue({ data: { groupes, departement: { libelle: 'MMI', limite: false, elargissement: 'mes' } } });
    await monter();
    await ctrlK();
    await saisir('alice');

    const option = options().find((o) => o.textContent.includes('Alice'));
    expect(option.textContent).toContain('GEA');
    expect(document.body.textContent).toContain('Résultats de vos départements');
    expect(option.querySelector('[aria-hidden="true"].rounded-full').style.backgroundColor).toBe('rgb(255, 136, 0)');
    expect(document.body.textContent).toContain('Limiter au département MMI');
  });
});
