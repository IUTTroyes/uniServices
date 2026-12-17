// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createApp, h, nextTick, reactive } from 'vue';
import PrimeVue from 'primevue/config';

window.matchMedia ??= () => ({
  matches: false,
  addEventListener() {},
  removeEventListener() {},
  addListener() {},
  removeListener() {},
});

const securityStore = reactive({
  currentDepartment: null,
  departments: [],
});

vi.mock('@stores', () => ({
  useSecurity: () => securityStore,
  useUsersStore: () => ({ departements: [] }),
  useEtablissementStore: () => ({ etablissement: null }),
}));

vi.mock('@requests', () => ({
  getAllDepartementsService: vi.fn(),
}));

import TopbarDepartementSelect from './DepartementSelect.vue';

let montages = [];
let avertissements = [];
const originalLocation = window.location;
let reloadMock;

const attendre = async () => {
  for (let i = 0; i < 4; i++) {
    await nextTick();
    await new Promise((r) => setTimeout(r, 0));
  }
};

const monter = async () => {
  const el = document.createElement('div');
  document.body.appendChild(el);
  const app = createApp({
    render: () => h(TopbarDepartementSelect),
  });
  app.use(PrimeVue);
  app.config.warnHandler = (msg) => avertissements.push(msg);
  app.mount(el);
  montages.push({ app, el });
  await attendre();
  return el;
};

beforeEach(() => {
  avertissements = [];
  sessionStorage.clear();
  securityStore.currentDepartment = null;
  securityStore.departments = [];
  reloadMock = vi.fn();
  Object.defineProperty(window, 'location', {
    configurable: true,
    value: { ...originalLocation, reload: reloadMock },
  });
});

afterEach(() => {
  montages.forEach(({ app, el }) => {
    app.unmount();
    el.remove();
  });
  montages = [];
  document.body.innerHTML = '';
  Object.defineProperty(window, 'location', {
    configurable: true,
    value: originalLocation,
  });
  expect(avertissements).toEqual([]);
});

describe('Topbar DepartementSelect', () => {
  it('utilise Structure/DepartementSelect avec pastille de couleur et enregistre le changement', async () => {
    securityStore.currentDepartment = { id: 1, libelle: 'MMI', couleur: '#ec4899' };
    securityStore.departments = [
      { id: 1, libelle: 'MMI', couleur: '#ec4899' },
      { id: 2, libelle: 'Informatique', couleur: '3b82f6' },
    ];

    const el = await monter();
    expect(el.textContent).toContain('MMI');
    expect(el.querySelector('span.rounded-full').style.backgroundColor).toBe('rgb(236, 72, 153)');

    el.querySelector('.p-select').click();
    await attendre();
    const options = [...document.body.querySelectorAll('.p-select-option')];
    expect(options).toHaveLength(2);
    expect(options[1].querySelector('span.rounded-full').style.backgroundColor).toBe('rgb(59, 130, 246)');

    options[1].dispatchEvent(new MouseEvent('mousedown', { bubbles: true }));
    await attendre();

    expect(sessionStorage.getItem('uniservices.departement')).toBe('2');
    expect(reloadMock).toHaveBeenCalledTimes(1);
  });

  it('affiche le département unique avec sa pastille de couleur sans liste déroulante', async () => {
    securityStore.currentDepartment = { id: 4, libelle: 'GEA', couleur: '#16a34a' };
    securityStore.departments = [{ id: 4, libelle: 'GEA', couleur: '#16a34a' }];

    const el = await monter();
    expect(el.querySelector('.p-select')).toBeNull();
    expect(el.textContent).toContain('GEA');
    expect(el.querySelector('span.rounded-full').style.backgroundColor).toBe('rgb(22, 163, 74)');
  });
});
