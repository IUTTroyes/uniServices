import { describe, expect, it } from 'vitest';
import { reactive } from 'vue';
import { cloner, definirModule, integrationField, moduleRows, parseOrganisationSettings, setIntegrationValue } from './organisationSettings';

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

  it('construit les lignes de modules avec le choix local et la valeur par défaut', () => {
    const modules = [{ cle: 'finance', libelle: 'Finances' }, { cle: 'stage', libelle: 'Stages' }, { cle: 'intranet', libelle: 'Intranet' }, { cle: 'unifolio', libelle: 'Unifolio' }];
    const rows = moduleRows(modules, { stage: false }, { finance: false, stage: true, intranet: true, unifolio: false }, { intranet: false, unifolio: false });
    expect(rows).toEqual([
      { cle: 'finance', libelle: 'Finances', disponible: true, parDefaut: true, actif: false, modifie: true },
      { cle: 'stage', libelle: 'Stages', disponible: false, parDefaut: true, actif: false, modifie: false },
      { cle: 'intranet', libelle: 'Intranet', disponible: true, parDefaut: false, actif: true, modifie: true },
      { cle: 'unifolio', libelle: 'Unifolio', disponible: true, parDefaut: false, actif: false, modifie: false },
    ]);
  });

  it('ne conserve un choix d’application que s’il diffère de la valeur par défaut', () => {
    expect(definirModule({}, {}, 'finance', false)).toEqual({ finance: false });
    expect(definirModule({ finance: false }, {}, 'finance', true)).toEqual({});
    expect(definirModule([], { intranet: false }, 'intranet', true)).toEqual({ intranet: true });
    expect(definirModule({ intranet: true, stage: false }, { intranet: false }, 'intranet', false)).toEqual({ stage: false });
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
