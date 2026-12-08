import api from '@helpers/axios';
import apiCall from '@helpers/apiCall';

/** Appels à l'API du package Parc automobile (aucun appel direct dans les vues). */

const options = { contexteAnnuel: 'aucun' };
const prefixe = '/api/parcauto';

/** apiCall dans un try/catch qui journalise puis relance (les vues affichent l'erreur en ligne). */
async function appel(nom, methode, args, succes, erreur, showToast) {
  try {
    return await apiCall(methode, args, succes, erreur, showToast);
  } catch (error) {
    console.error(`Erreur dans ${nom}:`, error);
    throw error;
  }
}

/** apiCall normalise les collections ; les écrans du parc attendent la réponse brute de l'API. */
const brut = (reponse) => (reponse && typeof reponse === 'object' && 'raw' in reponse && 'member' in reponse ? reponse.raw : reponse);

async function lireService(nom, chemin, params) {
  return brut(await appel(nom, api.get, [prefixe + chemin, { ...options, params }], 'Données récupérées', 'Erreur lors du chargement des données du parc', false));
}

// ------------------- GET ----------------------

export const getParcService = () => lireService('getParcService', '');
export const getAccueilService = () => lireService('getAccueilService', '/accueil');
export const getPlanningService = (params) => lireService('getPlanningService', '/planning', params);
export const getSuiviService = (id) => lireService('getSuiviService', `/vehicules/${id}/suivi`);
export const getTableauBordService = (params) => lireService('getTableauBordService', '/tableau-bord', params);

// --------------- POST / PUT -------------------

/**
 * Enregistrement (POST, ou PUT si modifier). Les recherches passent aussi par POST (/infractions) :
 * showToast vaut alors false.
 */
export async function enregistrerParcautoService(chemin, donnees, modifier = false, showToast = true) {
  return brut(await appel('enregistrerParcautoService', modifier ? api.put : api.post, [prefixe + chemin, donnees, options],
    'Enregistrement effectué', 'Erreur lors de l\'enregistrement', showToast));
}

/** Export CSV : lecture, sans toast de succès. */
export async function exporterParcautoService(params) {
  const data = await appel('exporterParcautoService', api.get, [prefixe + '/export', { ...options, params, responseType: 'blob' }],
    'Export généré', 'Erreur lors de l\'export', false);
  const url = URL.createObjectURL(data);
  const lien = document.createElement('a');
  lien.href = url;
  lien.download = 'parcauto.csv';
  lien.click();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}

// ------------------ DELETE --------------------

export const supprimerValeurReferentielService = (groupe, code) =>
  appel('supprimerValeurReferentielService', api.delete,
    [prefixe + '/referentiels/' + encodeURIComponent(groupe) + '/' + encodeURIComponent(code), options],
    'Valeur supprimée', 'Erreur lors de la suppression', true);
