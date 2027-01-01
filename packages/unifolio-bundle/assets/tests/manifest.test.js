import { describe, it, expect, vi } from 'vitest';
import manifest from '../manifest';
import { getApplicationMeta } from '../../../../shared/utils/applicationColors';
import { unifolioSections } from '../navigation';

vi.mock('@components/components/layout/AppLayout.vue', () => ({ default: { name: 'AppLayout' } }));
vi.mock('@images/logo/logo_intranet_iut_troyes.svg', () => ({ default: 'logo.svg' }));
vi.mock('@components', () => ({ registerWidgetComponent: vi.fn() }));

describe('unifolio manifest', () => {
  const racine = manifest.routes.find((r) => r.path === '/unifolio');

  it('garde le nom et la couleur du bundle', () => {
    expect(manifest.name).toBe('unifolio');
    expect(getApplicationMeta(manifest.name).primaryColor).toBe('uni-folio');
    expect(typeof manifest.registerWidgets).toBe('function');
  });

  it('déclare une route par section, protégée par la même permission que le menu', () => {
    const items = unifolioSections.flatMap((s) => s.items);
    expect(racine).toBeDefined();
    const attendus = ['', ...items.flatMap((i) => [i.path, ...(i.sousRoutes ?? []).map((s) => s.path)])];
    expect(racine.children.map((c) => c.path)).toEqual(attendus);

    for (const item of items) {
      const route = racine.children.find((c) => c.path === item.path);
      const menu = manifest.menu.items.find((m) => m.to === item.to);
      expect(route.meta.permission).toEqual(item.permission);
      expect(menu.permission).toEqual(item.permission);
      expect(item.to).toBe(`/unifolio/${item.path}`);
    }
  });

  it('réserve les sections aux bons profils', () => {
    const byPath = Object.fromEntries(unifolioSections.flatMap((s) => s.items).map((i) => [i.path, i]));
    expect(byPath.traces.permission).toBe('isEtudiant');
    expect(byPath.traces.capacite).toBe('etudiant');
    expect(byPath['admin/grilles'].permission).toBe('isReferentPortfolio');
    expect(byPath.evaluations.capacite).toBe('correcteur');
    expect(byPath.moderation.capacite).toBe('moderateur');
  });

  it('protège les pages filles des traces comme la bibliothèque', () => {
    for (const path of ['traces/nouvelle', 'traces/:uuid', 'traces/:uuid/modifier']) {
      const route = racine.children.find((c) => c.path === path);
      expect(route, path).toBeDefined();
      expect(route.meta.permission).toBe('isEtudiant');
      expect(typeof route.component).toBe('function');
    }
  });

  it('déclare les écrans de campagne et d\'évaluation avec les bonnes permissions', () => {
    const route = (path) => racine.children.find((c) => c.path === path);

    for (const path of ['evaluations', 'evaluations/etudiants/:campagne/:etudiant', 'evaluations/bilans/:campagne/:etudiant', 'evaluations/traces/:uuid']) {
      expect(route(path), path).toBeDefined();
      expect(route(path).meta.permission).toContain('isEnseignant');
      expect(typeof route(path).component).toBe('function');
    }
    for (const path of ['admin/campagnes', 'admin/campagnes/:uuid']) {
      expect(route(path), path).toBeDefined();
      expect(route(path).meta.permission).toBe('isReferentPortfolio');
    }
  });

  it('a des noms de routes uniques', () => {
    const names = racine.children.map((c) => c.name);
    expect(new Set(names).size).toBe(names.length);
  });
});
