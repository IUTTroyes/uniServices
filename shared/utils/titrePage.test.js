import { describe, expect, it } from 'vitest';
import { titreDePage } from './titrePage.js';

describe('titreDePage', () => {
  it('préfère le titre déclaré', () => {
    expect(titreDePage({ path: '/finance', meta: { title: 'Tableau de bord financier', breadcrumb: [{ label: 'Finances' }] } }))
      .toBe('Tableau de bord financier | UniService');
  });

  it('reprend le dernier élément du fil d’Ariane', () => {
    expect(titreDePage({ path: '/auth/configuration/etablissements', meta: { breadcrumb: [{ label: 'Portail' }, { label: 'Établissements' }] } }))
      .toBe('Établissements | UniService');
  });

  it('se rabat sur le module', () => {
    expect(titreDePage({ path: '/auth/portail', meta: {} })).toBe('UniService');
    expect(titreDePage({ path: '/parcauto', meta: {} })).toBe('UniFlotte | UniService');
    expect(titreDePage({ path: '/', meta: {} })).toBe('UniService');
  });
});
