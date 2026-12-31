import { describe, expect, it } from 'vitest';
import { titreDePage } from './titrePage.js';

describe('titreDePage', () => {
  it('préfère le titre déclaré', () => {
    expect(titreDePage({ path: '/finance', meta: { title: 'Tableau de bord financier', breadcrumb: [{ label: 'Finances' }] } }))
      .toBe('Tableau de bord financier | Uniservices');
  });

  it('reprend le dernier élément du fil d’Ariane', () => {
    expect(titreDePage({ path: '/auth/configuration/etablissements', meta: { breadcrumb: [{ label: 'Portail' }, { label: 'Établissements' }] } }))
      .toBe('Établissements | Uniservices');
  });

  it('se rabat sur le module', () => {
    expect(titreDePage({ path: '/auth/portail', meta: {} })).toBe('Portail | Uniservices');
    expect(titreDePage({ path: '/parcauto', meta: {} })).toBe('Parcauto | Uniservices');
    expect(titreDePage({ path: '/', meta: {} })).toBe('Uniservices');
  });
});
