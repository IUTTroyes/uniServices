import apiCall from '@helpers/apiCall';

/** Outils communs aux services de requêtes du package Stages. */

/** En-têtes des écritures API Platform (création JSON-LD, modification partielle). */
export const JSON_LD = { headers: { 'Content-Type': 'application/ld+json' } };
export const MERGE_PATCH = { headers: { 'Content-Type': 'application/merge-patch+json' } };

/** Éléments d'une collection, quel que soit le format de réponse (tableau JSON, JSON-LD, Hydra). */
export const elements = (data) => (Array.isArray(data) ? data : (data?.member || data?.['hydra:member'] || []));

/** Appel commun aux services : apiCall dans un try/catch qui journalise puis relance. */
export const appel = async (nom, methode, args, succes, erreur, showToast) => {
    try {
        return await apiCall(methode, args, succes, erreur, showToast);
    } catch (error) {
        console.error(`Erreur dans ${nom}:`, error);
        throw error;
    }
};
