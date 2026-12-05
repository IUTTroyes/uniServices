import { describe, expect, it } from 'vitest';
import { parseOrganisationSettings, setIntegrationUrl } from './organisationSettings';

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
});