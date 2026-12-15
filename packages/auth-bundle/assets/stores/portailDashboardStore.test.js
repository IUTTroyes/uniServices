import { describe, it, expect, vi, beforeEach } from 'vitest';
import { createPinia, setActivePinia } from 'pinia';

const api = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn(), patch: vi.fn(), delete: vi.fn() }));
vi.mock('@helpers/axios', () => ({ default: api }));
vi.mock('@helpers/toast.js', () => ({ showSuccess: vi.fn(), showDanger: vi.fn() }));

import { usePortailDashboardStore } from '@/stores/portailDashboardStore';

const catalogue = (overrides = {}) => ({
  status: 200,
  data: {
    espace: { cle: 'srv:4', type: 'service', libelle: 'Informatique' },
    espaces: [{ cle: 'dep:1', type: 'departement', libelle: 'GEA' }, { cle: 'srv:4', type: 'service', libelle: 'Informatique' }],
    autresEspaces: 1,
    layoutId: null,
    personnalise: false,
    widgets: [{ code: 'a', colSpan: 2, rowSpan: 1, label: 'A' }],
    ...overrides,
  },
});

beforeEach(() => {
  setActivePinia(createPinia());
  sessionStorage.clear();
  vi.clearAllMocks();
});

describe('usePortailDashboardStore', () => {
  it('transmet l’espace choisi et retient celui que le serveur a affiché', async () => {
    sessionStorage.setItem('uniservices.portail.espace', 'srv:99');
    api.get.mockResolvedValue(catalogue());
    const store = usePortailDashboardStore();

    await store.chargerAffiches();

    expect(api.get).toHaveBeenCalledWith('/api/widgets/catalog', { params: { espace: 'srv:99' } });
    expect(store.espace.cle).toBe('srv:4');
    expect(sessionStorage.getItem('uniservices.portail.espace')).toBe('srv:4');
    expect(store.widgets).toHaveLength(1);
  });

  it('crée la disposition de l’espace, puis la modifie d’un seul envoi', async () => {
    api.get.mockResolvedValue(catalogue());
    api.post.mockResolvedValue({ status: 201, data: { id: 7 } });
    api.patch.mockResolvedValue({ status: 200, data: { id: 7 } });
    const store = usePortailDashboardStore();
    await store.chargerAffiches();

    await store.enregistrer([{ code: 'a', colSpan: 2, rowSpan: 1, label: 'A' }], false);
    expect(api.post).toHaveBeenCalledWith('/api/dashboard_layouts',
      { dashboardCode: 'portail', espace: 'srv:4', widgets: [{ code: 'a', colSpan: 2, rowSpan: 1 }] },
      { headers: { 'Content-Type': 'application/ld+json' } });
    expect(store.layoutId).toBe(7);

    await store.enregistrer([{ code: 'b', colSpan: 1, rowSpan: 1 }, { code: 'a', colSpan: 2, rowSpan: 1 }], false);
    expect(api.patch).toHaveBeenCalledTimes(1);
    expect(api.patch.mock.calls[0][0]).toBe('/api/dashboard_layouts/7');
    expect(api.patch.mock.calls[0][1]).toEqual({ widgets: [{ code: 'b', colSpan: 1, rowSpan: 1 }, { code: 'a', colSpan: 2, rowSpan: 1 }] });
  });

  it('enregistre la disposition affichée avant de la copier vers les autres espaces', async () => {
    api.get.mockResolvedValue(catalogue());
    api.post.mockResolvedValueOnce({ status: 201, data: { id: 9 } }).mockResolvedValueOnce({ status: 200, data: { espaces: [] } });
    const store = usePortailDashboardStore();
    await store.chargerAffiches();

    await store.copierVersAutresEspaces();

    expect(api.post.mock.calls[0][0]).toBe('/api/dashboard_layouts');
    expect(api.post.mock.calls[1][0]).toBe('/api/dashboard_layouts/9/copier');
  });

  it('revient à la disposition par défaut', async () => {
    api.get.mockResolvedValue(catalogue({ layoutId: 3, personnalise: true }));
    api.delete.mockResolvedValue({ status: 204, data: null });
    const store = usePortailDashboardStore();
    await store.chargerAffiches();

    await store.reinitialiser();

    expect(api.delete).toHaveBeenCalledWith('/api/dashboard_layouts/3');
    expect(store.layoutId).toBeNull();
    expect(store.personnalise).toBe(false);
  });
});
