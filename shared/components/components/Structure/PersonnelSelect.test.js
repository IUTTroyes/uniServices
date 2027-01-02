// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createApp, h, nextTick } from 'vue';
import PrimeVue from 'primevue/config';

window.matchMedia ??= () => ({ matches: false, addEventListener() {}, removeEventListener() {}, addListener() {}, removeListener() {} });

const requetes = vi.hoisted(() => ({ getPersonnelsService: vi.fn(), getPersonnelService: vi.fn() }));
vi.mock('@requests/user_services/personnelService', () => requetes);
vi.mock('@stores', () => ({
  useUsersStore: () => ({ departementDefaut: { id: 7 }, user: { '@id': '/api/personnels/1', prenom: 'Moi', nom: 'MEME' } }),
}));

import PersonnelSelect from './PersonnelSelect.vue';

const attendre = async () => {
  for (let i = 0; i < 6; i++) {
    await nextTick();
    await new Promise((r) => setTimeout(r, 0));
  }
};

const monter = async (props) => {
  const el = document.createElement('div');
  document.body.appendChild(el);
  createApp({ render: () => h(PersonnelSelect, props) }).use(PrimeVue).mount(el);
  await attendre();
  return el;
};

describe('PersonnelSelect', () => {
  beforeEach(() => {
    vi.clearAllMocks();
    requetes.getPersonnelsService.mockResolvedValue([{ '@id': '/api/personnels/2', id: 2, prenom: 'Ada', nom: 'LOVELACE', civilite: 'Mme' }]);
    requetes.getPersonnelService.mockResolvedValue({ id: 9, prenom: 'Alan', nom: 'TURING' });
  });

  it('charge les personnels du département du bandeau et affiche le nom sans civilité', async () => {
    const el = await monter({ modelValue: '/api/personnels/2' });
    expect(requetes.getPersonnelsService).toHaveBeenCalledWith({ pagination: false, departement: 7 });
    expect(el.textContent).toContain('Ada LOVELACE');
    expect(el.textContent).not.toContain('Mme');
  });

  it('charge tout l’établissement et filtre par catégorie', async () => {
    await monter({ perimetre: 'tous', categorie: 'enseignant' });
    expect(requetes.getPersonnelsService).toHaveBeenCalledWith({ pagination: false, enseignant: true });
  });

  it('garde le nom d’une personne choisie hors du périmètre', async () => {
    const el = await monter({ modelValue: '/api/personnels/9', departement: 3 });
    expect(requetes.getPersonnelService).toHaveBeenCalledWith(9);
    expect(el.textContent).toContain('Alan TURING');
  });
});
