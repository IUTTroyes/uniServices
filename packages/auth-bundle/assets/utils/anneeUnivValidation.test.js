import { describe, expect, it } from 'vitest';
import { anneeUnivValide } from './anneeUnivValidation';

const saisie = (modifications = {}) => ({
  libelle: '2026-2027',
  annee: 2026,
  dateDebutSemaineFormation: '2026-08-31',
  ...modifications,
});

describe('anneeUnivValide', () => {
  it('accepte une saisie complète, avec ou sans date', () => {
    expect(anneeUnivValide(saisie())).toBe(true);
    expect(anneeUnivValide(saisie({ dateDebutSemaineFormation: null }))).toBe(true);
  });

  it.each([
    ['libellé vide', { libelle: '' }],
    ['libellé avec barre oblique', { libelle: '2026/2027' }],
    ['années non consécutives', { libelle: '2026-2028' }],
    ['année absente', { annee: null }],
    ['année hors bornes', { annee: 3 }],
    ['date hors lundi', { dateDebutSemaineFormation: '2026-09-01' }],
    ['date après le 31 août N+1', { dateDebutSemaineFormation: '2027-09-06' }],
  ])('refuse : %s', (_, modifications) => {
    expect(anneeUnivValide(saisie(modifications))).toBe(false);
  });
});
