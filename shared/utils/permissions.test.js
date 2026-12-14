import { beforeEach, describe, expect, it, vi } from 'vitest';

const etat = vi.hoisted(() => ({ roles: [], etablissement: [] }));
vi.mock('@stores', () => ({
  useUsersStore: () => ({ hasRole: (role) => etat.roles.includes(role), isPersonnel: true, isLoaded: true }),
  useSecurity: () => ({
    hasPackage: () => true,
    hasInstancePermission: () => false,
    hasEtablissementPermission: (role) => etat.etablissement.includes(role),
  }),
}));
import { hasPermission } from './permissions';

describe('permissions composites liées au niveau', () => {
  beforeEach(() => { etat.roles = []; etat.etablissement = []; });

  it('réserve la vue « tous départements » des questionnaires au gestionnaire d’établissement', () => {
    etat.roles = ['ROLE_QUESTIONNAIRE_MANAGER'];
    expect(hasPermission('canViewAllQuestionnaires')).toBe(false);
    etat.etablissement = ['ROLE_QUESTIONNAIRE_MANAGER'];
    expect(hasPermission('canViewAllQuestionnaires')).toBe(true);
  });

  it('ouvre la gestion des actualités au chef de département et au référent communication', () => {
    expect(hasPermission('canManageActualites')).toBe(false);
    etat.roles = ['ROLE_RELAI_COMM'];
    expect(hasPermission('canManageActualites')).toBe(true);
    etat.roles = ['ROLE_CHEF_DEPARTEMENT'];
    expect(hasPermission('canManageActualites')).toBe(true);
  });
});
