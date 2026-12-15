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

const anneeUnivStore = reactive({
  anneesUniv: [],
  selectedAnneeUniv: null,
  getAllAnneesUniv: vi.fn(),
  setSelectedAnneeUniv: vi.fn(),
});

vi.mock('@stores', () => ({
  useAnneeUnivStore: () => anneeUnivStore,
  useUsersStore: () => ({ user: null }),
}));

const contexte = vi.hoisted(() => ({ id: null }));
vi.mock('@helpers/contexteAnnuel.js', () => ({
  getSelectedAnneeUniversitaireId: () => contexte.id,
}));

import AnneeUniversitaireSelect from './AnneeUniversitaireSelect.vue';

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
  const app = createApp({ render: () => h(AnneeUniversitaireSelect) });
  app.use(PrimeVue);
  app.config.warnHandler = (msg) => avertissements.push(msg);
  app.mount(el);
  montages.push({ app, el });
  await attendre();
  return el;
};

beforeEach(() => {
  avertissements = [];
  contexte.id = null;
  anneeUnivStore.anneesUniv = [];
  anneeUnivStore.selectedAnneeUniv = null;
  anneeUnivStore.getAllAnneesUniv.mockReset();
  anneeUnivStore.setSelectedAnneeUniv.mockReset();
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
  Object.defineProperty(window, 'location', { configurable: true, value: originalLocation });
  expect(avertissements).toEqual([]);
});

describe('Topbar AnneeUniversitaireSelect', () => {
  it('liste les années de la plus récente à la plus ancienne et recharge après changement', async () => {
    contexte.id = 1;
    anneeUnivStore.anneesUniv = [
      { id: 1, libelle: '2024-2025', actif: false },
      { id: 2, libelle: '2025-2026', actif: true },
    ];

    const el = await monter();
    expect(el.textContent).toContain('Année universitaire');
    expect(el.querySelector('.p-select').textContent).toContain('2024-2025');

    el.querySelector('.p-select').click();
    await attendre();
    const options = [...document.body.querySelectorAll('.p-select-option')];
    expect(options.map((o) => o.textContent.trim())).toEqual(['2025-2026en cours', '2024-2025']);

    options[0].dispatchEvent(new MouseEvent('mousedown', { bubbles: true }));
    await attendre();

    expect(anneeUnivStore.setSelectedAnneeUniv).toHaveBeenCalledWith({ id: 2, libelle: '2025-2026', actif: true });
    expect(reloadMock).toHaveBeenCalledTimes(1);
  });

  it('affiche l’année unique sans liste déroulante', async () => {
    contexte.id = 3;
    anneeUnivStore.anneesUniv = [{ id: 3, libelle: '2025-2026', actif: true }];

    const el = await monter();
    expect(el.querySelector('.p-select')).toBeNull();
    expect(el.textContent).toContain('2025-2026');
    expect(reloadMock).not.toHaveBeenCalled();
  });
});
