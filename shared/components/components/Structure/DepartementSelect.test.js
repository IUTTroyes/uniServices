// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createApp, h, nextTick, ref } from 'vue';
import PrimeVue from 'primevue/config';

window.matchMedia ??= () => ({
  matches: false,
  addEventListener() {},
  removeEventListener() {},
  addListener() {},
  removeListener() {},
});

const requestsMock = vi.hoisted(() => ({
  getAllDepartementsService: vi.fn(),
}));

const storesMock = vi.hoisted(() => ({
  usersStore: { departements: [] },
  etablissementStore: { etablissement: { libelle: 'IUT de Troyes' }, getEtablissement: vi.fn() },
}));

vi.mock('@requests', () => requestsMock);
vi.mock('@stores', () => ({
  useUsersStore: () => storesMock.usersStore,
  useEtablissementStore: () => storesMock.etablissementStore,
}));

import DepartementSelect from './DepartementSelect.vue';
import { DepartementSelect as ExportedDepartementSelect } from '@components';

let montages = [];
let avertissements = [];

const attendre = async () => {
  for (let i = 0; i < 4; i++) {
    await nextTick();
    await new Promise((r) => setTimeout(r, 0));
  }
};

const monter = async (props = {}, valeurInitiale = null) => {
  const modele = ref(valeurInitiale);
  const evenements = { change: [], loaded: [] };
  const el = document.createElement('div');
  document.body.appendChild(el);

  const app = createApp({
    render: () =>
      h(DepartementSelect, {
        ...props,
        modelValue: modele.value,
        'onUpdate:modelValue': (v) => {
          modele.value = v;
        },
        onChange: (e) => evenements.change.push(e),
        onLoaded: (list) => evenements.loaded.push(list),
      }),
  });

  app.use(PrimeVue);
  app.config.warnHandler = (msg) => avertissements.push(msg);
  app.mount(el);
  montages.push({ app, el });
  await attendre();
  return { el, modele, evenements };
};

beforeEach(() => {
  avertissements = [];
  requestsMock.getAllDepartementsService.mockReset();
  storesMock.usersStore.departements = [];
  storesMock.etablissementStore.etablissement = { libelle: 'IUT de Troyes' };
  storesMock.etablissementStore.getEtablissement.mockReset();
});

afterEach(() => {
  montages.forEach(({ app, el }) => {
    app.unmount();
    el.remove();
  });
  montages = [];
  document.body.innerHTML = '';
  expect(avertissements).toEqual([]);
});

describe('DepartementSelect', () => {
  it('est exporté depuis @components', () => {
    expect(ExportedDepartementSelect).toBe(DepartementSelect);
  });

  it('affiche le département sélectionné avec sa pastille de couleur normalisée (avec ou sans #)', async () => {
    const departements = [
      { id: 1, libelle: 'Informatique', couleur: '3B82F6' },
      { id: 2, libelle: 'GEA', couleur: '#16a34a' },
      { id: 3, libelle: 'GMP', couleur: null },
    ];

    const { el } = await monter({ departements }, 1);
    expect(requestsMock.getAllDepartementsService).not.toHaveBeenCalled();
    expect(el.textContent).toContain('Informatique');

    const dot = el.querySelector('span.rounded-full');
    expect(dot).not.toBeNull();
    expect(dot.style.backgroundColor).toBe('rgb(59, 130, 246)');
  });

  it('ouvre la liste des options avec les pastilles de couleur et met à jour le modèle au clic', async () => {
    const departements = [
      { id: 1, libelle: 'Informatique', couleur: '3B82F6' },
      { id: 2, libelle: 'GEA', couleur: '#16a34a' },
    ];

    const { el, modele, evenements } = await monter({ departements, placeholder: 'Choisir' }, null);
    expect(el.textContent).toContain('Choisir');

    el.querySelector('.p-select').click();
    await attendre();

    const options = [...document.body.querySelectorAll('.p-select-option')];
    expect(options).toHaveLength(2);
    expect(options[0].textContent).toContain('Informatique');
    expect(options[1].textContent).toContain('GEA');
    expect(options[1].querySelector('span.rounded-full').style.backgroundColor).toBe('rgb(22, 163, 74)');

    options[1].dispatchEvent(new MouseEvent('mousedown', { bubbles: true }));
    await attendre();

    expect(modele.value).toBe(2);
    expect(evenements.change).toHaveLength(1);
    expect(el.textContent).toContain('GEA');
  });

  it('gère includeGlobal avec valeur null (portée établissement par défaut)', async () => {
    const departements = [{ id: 1, libelle: 'Informatique', couleur: '#3b82f6' }];

    const { el } = await monter({ departements, includeGlobal: true }, null);
    expect(el.textContent).toContain('IUT de Troyes (tous départements)');
    const dot = el.querySelector('span.rounded-full');
    expect(dot.style.backgroundColor).toBe('rgb(100, 116, 139)');
  });

  it('gère includeAll et includeGlobal avec globalValue="global" sans masquer le placeholder quand null', async () => {
    const departements = [{ id: 1, libelle: 'Informatique', couleur: '#3b82f6' }];

    const { el } = await monter(
      {
        departements,
        includeAll: true,
        includeGlobal: true,
        globalValue: 'global',
        globalLabel: 'Tout l’établissement',
        placeholder: 'Tous',
      },
      null
    );
    expect(el.textContent).toContain('Tous');

    el.querySelector('.p-select').click();
    await attendre();
    const options = [...document.body.querySelectorAll('.p-select-option')];
    expect(options.map((o) => o.textContent.trim())).toEqual([
      'Tous les départements',
      'Tout l’établissement',
      'Informatique',
    ]);
  });

  it('supporte optionValue="iri"', async () => {
    const departements = [{ id: 7, libelle: 'MMI', couleur: '#ec4899' }];

    const { el, modele } = await monter({ departements, optionValue: 'iri' }, null);
    el.querySelector('.p-select').click();
    await attendre();
    document.body.querySelector('.p-select-option').dispatchEvent(new MouseEvent('mousedown', { bubbles: true }));
    await attendre();
    expect(modele.value).toBe('/api/structure_departements/7');
  });

  it('supporte optionValue="object"', async () => {
    const departements = [{ id: 7, libelle: 'MMI', couleur: '#ec4899' }];

    const { el, modele } = await monter({ departements, optionValue: 'object' }, null);
    el.querySelector('.p-select').click();
    await attendre();
    document.body.querySelector('.p-select-option').dispatchEvent(new MouseEvent('mousedown', { bubbles: true }));
    await attendre();
    expect(modele.value).toEqual(departements[0]);
  });

  it('charge automatiquement les départements quand la prop departements est omise et se replie sur userStore en cas d’erreur', async () => {
    requestsMock.getAllDepartementsService.mockResolvedValueOnce([
      { id: 10, libelle: 'TC', couleur: '#f59e0b' },
    ]);

    const { el, evenements } = await monter({}, 10);
    expect(requestsMock.getAllDepartementsService).toHaveBeenCalledWith('');
    expect(evenements.loaded).toEqual([[{ id: 10, libelle: 'TC', couleur: '#f59e0b' }]]);
    expect(el.textContent).toContain('TC');

    requestsMock.getAllDepartementsService.mockRejectedValueOnce(new Error('réseau'));
    storesMock.usersStore.departements = [{ id: 11, libelle: 'CS', couleur: '#10b981' }];
    const warnSpy = vi.spyOn(console, 'warn').mockImplementation(() => {});

    const fallbackMount = await monter({}, 11);
    expect(fallbackMount.el.textContent).toContain('CS');
    warnSpy.mockRestore();
  });

  it('utilise userStore sans appel API quand source="user"', async () => {
    storesMock.usersStore.departements = [{ id: 4, libelle: 'CJ', couleur: '#8b5cf6' }];
    const { el } = await monter({ source: 'user' }, 4);
    expect(requestsMock.getAllDepartementsService).not.toHaveBeenCalled();
    expect(el.textContent).toContain('CJ');
  });
});
