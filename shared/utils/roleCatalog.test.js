import { describe, expect, it } from 'vitest';
import { grouperRolesParNiveau, moduleActif, rolesCouverts, rolesInclus } from './roleCatalog';

const D = ['departement', 'etablissement'];
// Forme de /api/security/permissions : groupe de fonction déclaré par PermissionDefinition::GROUPES.
const direction = { groupe: 'direction', groupeLibelle: 'Direction', groupeOrdre: 0 };
const pedagogie = { groupe: 'pedagogie', groupeLibelle: 'Pédagogie et scolarité', groupeOrdre: 1 };
const communication = { groupe: 'communication', groupeLibelle: 'Communication', groupeOrdre: 2 };
const stages = { groupe: 'stages', groupeLibelle: 'Stages', groupeOrdre: 4 };
const catalogue = {
  stages: [
    { role: 'ROLE_STAGE_VIEW', label: 'Voir les stages', package: 'stages', niveaux: D, ...stages },
    { role: 'ROLE_STAGE_MANAGER', label: 'Responsable des stages', package: 'stages', niveaux: D, inheritedRoles: ['ROLE_STAGE_VIEW'], ...stages },
  ],
  intranet: [
    { role: 'ROLE_CHEF_DEPARTEMENT', label: 'Chef de département', package: 'intranet', niveaux: ['departement'], inheritedRoles: ['ROLE_DIRECTEUR_ETUDES', 'ROLE_ASSISTANT'], ...direction },
    { role: 'ROLE_DIRECTEUR_ETUDES', label: 'Directeur des études', package: 'intranet', niveaux: ['departement'], ...direction },
    { role: 'ROLE_ASSISTANT', label: 'Assistant de formation', package: 'intranet', niveaux: ['departement'], ...pedagogie },
    { role: 'ROLE_SCOLARITE', label: 'Scolarité', package: 'intranet', niveaux: ['etablissement'], ...pedagogie },
    { role: 'ROLE_RELAI_COMM', label: 'Référent communication', package: 'intranet', niveaux: ['etablissement'], ...communication },
    { role: 'ROLE_TEACHER', label: 'Enseignant', package: 'intranet', niveaux: [], calcule: true, groupe: null },
  ],
  auth: [
    { role: 'ROLE_ETAB_ADMIN', label: 'Administrateur de l’établissement', package: 'auth', niveaux: ['etablissement'], inheritedRoles: ['ROLE_CHEF_DEPARTEMENT'], ...direction },
    { role: 'ROLE_RESP_SERVICE', label: 'Responsable de service', package: 'auth', niveaux: ['service'], ...direction },
  ],
};
const arbre = (niveaux) => niveaux.map(n => [n.cle, n.groupes.map(g => [g.libelle, g.roles.map(r => r.role)])]);

describe('rôles regroupés par niveau puis par fonction métier', () => {
  it('ne propose sur un département que les rôles de ce niveau, dans l’ordre des fonctions et non des modules', () => {
    expect(arbre(grouperRolesParNiveau(catalogue, ['departement']))).toEqual([
      ['departement', [
        ['Direction', ['ROLE_CHEF_DEPARTEMENT', 'ROLE_DIRECTEUR_ETUDES']],
        ['Pédagogie et scolarité', ['ROLE_ASSISTANT']],
        ['Stages', ['ROLE_STAGE_VIEW', 'ROLE_STAGE_MANAGER']],
      ]],
    ]);
  });

  it('range scolarité et communication à l’établissement et cache les rôles calculés', () => {
    const niveaux = grouperRolesParNiveau(catalogue, ['instance', 'etablissement', 'service', 'departement']);
    expect(niveaux.map(n => n.libelle)).toEqual(['Rôles d’établissement', 'Rôles de service', 'Rôles de département']);
    expect(arbre(niveaux)[0]).toEqual(['etablissement', [
      ['Direction', ['ROLE_ETAB_ADMIN']],
      ['Pédagogie et scolarité', ['ROLE_SCOLARITE']],
      ['Communication', ['ROLE_RELAI_COMM']],
      ['Stages', ['ROLE_STAGE_VIEW', 'ROLE_STAGE_MANAGER']],
    ]]);
    expect(JSON.stringify(niveaux)).not.toContain('ROLE_TEACHER');
  });

  it('applique le filtre supplémentaire', () => {
    expect(arbre(grouperRolesParNiveau(catalogue, ['etablissement'], r => r.groupe !== 'stages'))[0][1].map(([libelle]) => libelle))
      .toEqual(['Direction', 'Pédagogie et scolarité', 'Communication']);
  });

  it('retombe sur le module pour un rôle sans groupe déclaré', () => {
    const niveaux = grouperRolesParNiveau([{ role: 'ROLE_X', label: 'X', package: 'finance', niveaux: ['departement'] }], ['departement']);
    expect(niveaux[0].groupes[0].cle).toBe('finance');
  });
});

describe('héritage', () => {
  it('suit les rôles inclus de façon transitive', () => {
    expect(rolesInclus('ROLE_ETAB_ADMIN', catalogue).sort()).toEqual(['ROLE_ASSISTANT', 'ROLE_CHEF_DEPARTEMENT', 'ROLE_DIRECTEUR_ETUDES']);
  });

  it('indique quel rôle coché couvre chaque rôle inclus', () => {
    const couverts = rolesCouverts(['ROLE_CHEF_DEPARTEMENT', 'ROLE_STAGE_MANAGER'], catalogue);
    expect(couverts.get('ROLE_DIRECTEUR_ETUDES')).toBe('Chef de département');
    expect(couverts.get('ROLE_STAGE_VIEW')).toBe('Responsable des stages');
    expect(couverts.has('ROLE_CHEF_DEPARTEMENT')).toBe(false);
  });
});

describe('modules actifs', () => {
  it('lit les modules de l’établissement, avec l’alias stages → stage et le socle toujours actif', () => {
    const modules = { stage: false, finance: true };
    expect(moduleActif('stages', modules)).toBe(false);
    expect(moduleActif('finance', modules)).toBe(true);
    expect(moduleActif('auth', modules)).toBe(true);
    expect(moduleActif('helpdesk', modules)).toBe(true);
    expect(moduleActif('stages', null)).toBe(true);
  });
});
