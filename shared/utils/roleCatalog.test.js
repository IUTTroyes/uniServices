import { describe, expect, it } from 'vitest';
import { grouperRolesParNiveau } from './roleCatalog';

const D = ['departement', 'etablissement'];
const catalogue = {
  intranet: [
    { role: 'ROLE_CHEF_DEPARTEMENT', label: 'Chef de département', package: 'intranet', niveaux: D },
    { role: 'ROLE_SCOLARITE', label: 'Scolarité', package: 'intranet', niveaux: ['etablissement'] },
    { role: 'ROLE_RELAI_COMM', label: 'Référent communication', package: 'intranet', niveaux: ['etablissement'] },
    { role: 'ROLE_TEACHER', label: 'Enseignant', package: 'intranet', niveaux: [], calcule: true },
  ],
  stages: [{ role: 'ROLE_STAGE_MANAGER', label: 'Responsable des stages', package: 'stages', niveaux: D }],
  auth: [{ role: 'ROLE_RESP_SERVICE', label: 'Responsable de service', package: 'auth', niveaux: ['service'] }],
};
const roles = (groupes) => groupes.map(g => [g.cle, g.modules.map(m => [m.module, m.roles.map(r => r.role)])]);

describe('rôles regroupés par niveau puis par module', () => {
  it('ne propose sur un département que les rôles qui déclarent ce niveau', () => {
    expect(roles(grouperRolesParNiveau(catalogue, ['departement']))).toEqual([
      ['departement', [['intranet', ['ROLE_CHEF_DEPARTEMENT']], ['stages', ['ROLE_STAGE_MANAGER']]]],
    ]);
  });

  it('range scolarité et communication parmi les rôles d’établissement et cache les rôles calculés', () => {
    const groupes = grouperRolesParNiveau(catalogue, ['instance', 'etablissement', 'service', 'departement']);
    expect(groupes.map(g => g.libelle)).toEqual(['Rôles d’établissement', 'Rôles de service', 'Rôles de département']);
    expect(roles(groupes)[0]).toEqual(['etablissement', [['intranet', ['ROLE_CHEF_DEPARTEMENT', 'ROLE_SCOLARITE', 'ROLE_RELAI_COMM']], ['stages', ['ROLE_STAGE_MANAGER']]]]);
    expect(JSON.stringify(groupes)).not.toContain('ROLE_TEACHER');
  });

  it('applique le filtre supplémentaire', () => {
    expect(roles(grouperRolesParNiveau(catalogue, ['etablissement'], r => r.role !== 'ROLE_SCOLARITE'))[0][1][0][1])
      .toEqual(['ROLE_CHEF_DEPARTEMENT', 'ROLE_RELAI_COMM']);
  });
});
