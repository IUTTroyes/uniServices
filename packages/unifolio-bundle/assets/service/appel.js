import apiCall from '@helpers/apiCall';

/**
 * Appels à l'API UniFolio : apiCall dans un try/catch qui journalise puis relance.
 * Lectures sans toast ; écritures avec toast de succès ou d'erreur (message lisible, y compris la liste « erreurs »).
 */

/** apiCall normalise les collections ; les écrans UniFolio attendent la réponse brute de l'API. */
const brut = (reponse) => (reponse && typeof reponse === 'object' && 'raw' in reponse && 'member' in reponse ? reponse.raw : reponse);

async function appel(nom, methode, args, succes, erreur, showToast) {
  try {
    return brut(await apiCall(methode, args, succes, erreur, showToast));
  } catch (error) {
    console.error(`Erreur dans ${nom}:`, error);
    throw error;
  }
}

/** Lecture (ou ouverture idempotente) : aucun toast, l'écran affiche l'erreur lui-même. */
export const lire = (nom, methode, args, erreur = 'Chargement impossible.') =>
  appel(nom, methode, args, 'Données récupérées', erreur, false);

/** Écriture : toast de succès, ou toast d'erreur avec le message de l'API. */
export const ecrire = (nom, methode, args, succes, erreur = 'Action impossible.') =>
  appel(nom, methode, args, succes, erreur, true);
