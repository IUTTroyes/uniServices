import { describe, expect, it } from 'vitest';
import { filtrer, indexer, rangees, rechercher, sections, situation, versCsv, versAdresse, depuisAdresse } from '../composables/trombinoscope';

const semestres = [{ id: 1, libelle: 'S1', ordre: 1 }, { id: 3, libelle: 'S3', ordre: 3 }];
const index = indexer([
  { id: 10, libelle: 'TD1', type: 'TD', parent: null },
  { id: 20, libelle: 'TD2', type: 'TD', parent: null },
  { id: 11, libelle: 'TP A', type: 'TP', parent: 10 },
  { id: 21, libelle: 'TP C', type: 'TP', parent: 20 },
]);
const etudiant = (id, prenom, semestre, groupes) => ({ id, prenom, nom: 'Test', inscriptions: [{ semestre, groupes }] });
const etudiants = [etudiant(1, 'Léa', 1, [11]), etudiant(2, 'Hugo', 1, [21]), etudiant(3, 'Nina', 3, [10])];

describe('Trombinoscope', () => {
  it('retient dans un TD les étudiants affectés à l’un de ses TP', () => {
    expect(filtrer(etudiants, index, 1, { TD: 10 }).map((e) => e.id)).toEqual([1]);
  });

  it('ne propose les TP qu’après le choix d’un TD, limités à ce TD', () => {
    expect(rangees(etudiants, index, 1, {}).map((r) => r.type)).toEqual(['TD']);
    const avecTd = rangees(etudiants, index, 1, { TD: 10 });
    expect(avecTd.map((r) => r.type)).toEqual(['TD', 'TP']);
    expect(avecTd[1].options.map((g) => g.libelle)).toEqual(['TP A']);
  });

  it('découpe par semestre et TD, puis par TP quand un TD est choisi', () => {
    expect(sections(etudiants, index, semestres, null, {}).map((s) => s.titre)).toEqual(['S1 · TD1', 'S1 · TD2', 'S3 · TD1']);
    expect(sections(etudiants, index, semestres, 1, { TD: 10 }).map((s) => s.titre)).toEqual(['TP A']);
  });

  it('cherche sans tenir compte des accents ni de l’ordre des mots', () => {
    expect(rechercher(etudiants, 'test lea').map((e) => e.id)).toEqual([1]);
    expect(rechercher(etudiants, '  ')).toEqual([]);
  });

  it('résume la situation d’un étudiant', () => {
    expect(situation(etudiants[0], index, semestres)).toBe('S1 · TD1 · TP A');
  });

  it('neutralise les formules dans l’export CSV', () => {
    expect(versCsv(['Nom'], [['=1+1']])).toContain('"\'=1+1"');
  });
});

describe('filtres dans l’adresse', () => {
  it('retrouve la vue partagée', () => {
    const vue = { onglet: 'personnels', semestre: 3, choix: { TD: 12, TP: 20 }, statuts: ['MCF', 'PRAG'] };
    expect(depuisAdresse(versAdresse(vue))).toEqual(vue);
  });

  it('distingue « tous les semestres » d’une adresse sans semestre', () => {
    expect(depuisAdresse({ semestre: 'tous' }).semestre).toBeNull();
    expect(depuisAdresse({}).semestre).toBeUndefined();
  });

  it('ignore une valeur qui n’est pas un identifiant', () => {
    expect(depuisAdresse({ semestre: 'abc', td: '<1>' })).toMatchObject({ semestre: undefined, choix: {} });
  });
});
