import { beforeEach, describe, expect, it } from 'vitest';
import { enregistrerEtablissement, prepareContexteEtablissement, reponseEtablissementObsolete } from './contexteEtablissement';

describe('contexte établissement', () => {
  beforeEach(() => sessionStorage.clear());
  it('transmet la sélection et rejette une réponse de l’ancien établissement', () => {
    enregistrerEtablissement(3);
    const config = prepareContexteEtablissement({ url: '/api/parcauto' });
    expect(config.headers['X-Etablissement']).toBe('3');
    expect(reponseEtablissementObsolete({ config })).toBe(false);
    enregistrerEtablissement(4);
    expect(reponseEtablissementObsolete({ config })).toBe(true);
  });
  it('permet de récupérer les choix même après retrait d’un accès', () => {
    enregistrerEtablissement(999);
    expect(prepareContexteEtablissement({ url: '/api/organisation/contexte' }).headers).toBeUndefined();
  });
  it('préserve le contexte explicite de la super-administration sans y joindre le département actif', () => {
    enregistrerEtablissement(3);
    sessionStorage.setItem('uniservices.departement', '12');
    const config = prepareContexteEtablissement({ url: '/api/structure_services/7', headers: { 'X-Etablissement': '4' } });
    expect(config.headers['X-Etablissement']).toBe('4');
    expect(config.headers['X-Departement']).toBeUndefined();
  });
  it('supprime le contexte à la déconnexion', () => {
    enregistrerEtablissement(3); enregistrerEtablissement(null);
    expect(prepareContexteEtablissement({ url: '/api/parcauto' }).headers).toBeUndefined();
  });
});
