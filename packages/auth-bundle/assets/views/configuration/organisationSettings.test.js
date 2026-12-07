import { describe, expect, it } from 'vitest';
import { reactive } from 'vue';
import { cloner, integrationField, moduleRows, parseOrganisationSettings, rolesAttribuables, setIntegrationUrl, setIntegrationValue } from './organisationSettings';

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

  it('modifie ou retire une URL sans modifier les autres surcharges', () => {
    const initial = { integrations: { edt: { apiUrl: null }, edusign: { enabled: false } }, emails: { signature: '' } };
    const updated = setIntegrationUrl(initial, 'edt', 'https://example.test/api');
    expect(updated.integrations.edt.apiUrl).toBe('https://example.test/api');
    expect(initial.integrations.edt.apiUrl).toBeNull();
    expect(setIntegrationUrl(updated, 'edt', undefined)).toEqual({ integrations: { edusign: { enabled: false } }, emails: { signature: '' } });
    expect(setIntegrationUrl({}, 'maquette', '')).toEqual({ integrations: { maquette: { apiUrl: '' } } });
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
    const roles = [{ role: 'ROLE_TEACHER' }, { role: 'ROLE_ADMIN' }, { role: 'ROLE_RESP_SERVICE' }, { role: 'SUPER_ADMIN' }, { role: 'ROLE_RESP_PARCOURS' }];
    expect(rolesAttribuables(roles, ['ROLE_ADMIN', 'ROLE_RESP_SERVICE']).map(r => r.role)).toEqual(['ROLE_TEACHER']);
    expect(rolesAttribuables(roles, [], true).map(r => r.role)).toEqual(['ROLE_TEACHER', 'ROLE_ADMIN']);
  });

  it('accepte une configuration réactive', () => {
    const settings = reactive({ integrations: { edt: { apiUrl: 'https://a.test' } } });
    expect(setIntegrationValue(settings, 'edt', 'apiUrl', undefined)).toEqual({});
    expect(setIntegrationUrl(settings, 'maquette', 'https://b.test').integrations.maquette.apiUrl).toBe('https://b.test');
    expect(cloner(settings.integrations)).toEqual({ edt: { apiUrl: 'https://a.test' } });
  });

  it('remplace les objets vides renvoyés par PHP sous forme de tableau', () => {
    for (const initial of [[], { integrations: [] }, { integrations: { edusign: [] } }]) {
      const active = setIntegrationValue(initial, 'edusign', 'enabled', true);
      expect(setIntegrationValue(active, 'edusign', 'apiUrl', 'https://e.test').integrations.edusign).toEqual({ enabled: true, apiUrl: 'https://e.test' });
      expect(setIntegrationUrl(active, 'edusign', 'https://e.test').integrations.edusign).toEqual({ enabled: true, apiUrl: 'https://e.test' });
    }
  });
});
