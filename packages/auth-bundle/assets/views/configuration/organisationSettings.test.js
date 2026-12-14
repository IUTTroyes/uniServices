import { describe, expect, it } from 'vitest';
import { reactive } from 'vue';
import { cloner, integrationField, moduleRows, parseOrganisationSettings, rolesAttribuables, setIntegrationValue } from './organisationSettings';

describe('configuration de l’organisation', () => {
  it('conserve les valeurs explicites et les sections absentes', () => {
    expect(parseOrganisationSettings('{"emails":{"expediteur_nom":null,"signature":""},"integrations":{"edusign":{"enabled":false,"scope":[]}}}'))
      .toEqual({ emails: { expediteur_nom: null, signature: '' }, integrations: { edusign: { enabled: false, scope: [] } } });
  });

  it('refuse un JSON invalide ou une racine autre qu’un objet', () => {
    for (const value of ['{', 'null', '[]', '"texte"']) {
      expect(() => parseOrganisationSettings(value)).toThrow();
    }
  });

  it('surcharge ou rétablit l’héritage d’un champ d’intégration', () => {
    const initial = { integrations: { edusign: { enabled: true } } };
    const avecCle = setIntegrationValue(initial, 'edusign', 'apiKey', 'secret');
    expect(avecCle.integrations.edusign).toEqual({ enabled: true, apiKey: 'secret' });
    expect(initial.integrations.edusign).toEqual({ enabled: true });
    expect(setIntegrationValue(setIntegrationValue(avecCle, 'edusign', 'apiKey', undefined), 'edusign', 'enabled', undefined)).toEqual({});
    expect(setIntegrationValue(undefined, 'orebut', 'enabled', false)).toEqual({ integrations: { orebut: { enabled: false } } });
  });

  it('distingue une valeur héritée d’une valeur propre, y compris null', () => {
    const commun = { integrations: { edt: { apiUrl: 'https://commun.test' } } };
    expect(integrationField({}, commun, 'edt', 'apiUrl')).toEqual({ herite: true, valeur: 'https://commun.test', valeurCommune: 'https://commun.test' });
    expect(integrationField({ integrations: { edt: { apiUrl: null } } }, commun, 'edt', 'apiUrl')).toMatchObject({ herite: false, valeur: null });
    expect(integrationField({}, {}, 'edusign', 'scope', [])).toMatchObject({ herite: true, valeur: [] });
  });

  it('construit les lignes de modules avec le choix local et la valeur effective', () => {
    const rows = moduleRows([{ cle: 'finance', libelle: 'Finances' }, { cle: 'stage', libelle: 'Stages' }], { stage: false }, { finance: false }, { finance: false, stage: false });
    expect(rows).toEqual([
      { cle: 'finance', libelle: 'Finances', commun: true, choix: false, effectif: false },
      { cle: 'stage', libelle: 'Stages', commun: false, choix: null, effectif: false },
    ]);
  });

  it('retire les rôles réservés de ceux qu’une direction peut attribuer', () => {
    const D = ['departement', 'etablissement'];
    const roles = [{ role: 'ROLE_EDT', niveaux: D }, { role: 'ROLE_CHEF_DEPARTEMENT', niveaux: D }, { role: 'ROLE_RESP_SERVICE', niveaux: ['service'] }, { role: 'SUPER_ADMIN', niveaux: ['instance'] }, { role: 'ROLE_RESP_PARCOURS', niveaux: ['departement'] }];
    expect(rolesAttribuables(roles, 'departement', ['ROLE_CHEF_DEPARTEMENT']).map(r => r.role)).toEqual(['ROLE_EDT']);
    expect(rolesAttribuables(roles, 'departement', [], true).map(r => r.role)).toEqual(['ROLE_EDT']);
    expect(rolesAttribuables(roles, 'service', [], false).map(r => r.role)).toEqual(['ROLE_RESP_SERVICE']);
  });

  it('ne propose que les rôles déclarés pour le niveau de la structure', () => {
    const roles = [{ role: 'ROLE_EDT', niveaux: ['departement', 'etablissement'] }, { role: 'ROLE_PREVISIONNEL_HRS', niveaux: ['etablissement'] }, { role: 'ROLE_FINANCE_VIEW', niveaux: ['departement', 'service', 'etablissement'] }];
    expect(rolesAttribuables(roles, 'departement').map(r => r.role)).toEqual(['ROLE_EDT', 'ROLE_FINANCE_VIEW']);
    expect(rolesAttribuables(roles, 'service').map(r => r.role)).toEqual(['ROLE_FINANCE_VIEW']);
  });

  it('ne propose jamais un rôle calculé', () => {
    const roles = [{ role: 'ROLE_TEACHER', calcule: true }, { role: 'ROLE_BIATSS', calcule: true }, { role: 'ROLE_EDT', calcule: false, niveaux: ['departement'] }];
    expect(rolesAttribuables(roles, 'departement').map(r => r.role)).toEqual(['ROLE_EDT']);
    expect(rolesAttribuables(roles, 'departement', [], true).map(r => r.role)).toEqual(['ROLE_EDT']);
  });

  it('accepte une configuration réactive', () => {
    const settings = reactive({ integrations: { edt: { apiUrl: 'https://a.test' } } });
    expect(setIntegrationValue(settings, 'edt', 'apiUrl', undefined)).toEqual({});
    expect(setIntegrationValue(settings, 'maquette', 'apiUrl', 'https://b.test').integrations.maquette.apiUrl).toBe('https://b.test');
    expect(cloner(settings.integrations)).toEqual({ edt: { apiUrl: 'https://a.test' } });
  });

  it('remplace les objets vides renvoyés par PHP sous forme de tableau', () => {
    for (const initial of [[], { integrations: [] }, { integrations: { edusign: [] } }]) {
      const active = setIntegrationValue(initial, 'edusign', 'enabled', true);
      expect(setIntegrationValue(active, 'edusign', 'apiUrl', 'https://e.test').integrations.edusign).toEqual({ enabled: true, apiUrl: 'https://e.test' });
    }
  });
});
