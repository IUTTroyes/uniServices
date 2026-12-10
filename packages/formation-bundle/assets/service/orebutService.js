import api from '@helpers/axios';
import apiCall from '@helpers/apiCall';

// ----------------------------------------------
// -------------------- GET ---------------------
// ----------------------------------------------

/** Spécialités de BUT et leurs parcours, lus dans ORéBUT. */
export const getSpecialitesOrebutService = async (showToast = false) => {
    try {
        return await apiCall(
            api.get,
            ['/api/orebut/specialites'],
            'Spécialités ORéBUT récupérées',
            'Erreur lors de la lecture des spécialités ORéBUT',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans getSpecialitesOrebutService:', error);
        throw error;
    }
};

// ----------------------------------------------
// ------------------- CREATE -------------------
// ----------------------------------------------

/** simulation : true pour prévisualiser (rien n'est écrit), false pour appliquer. */
export const synchroniserOrebutService = async (params, showToast = true) => {
    try {
        return await apiCall(
            api.post,
            ['/api/orebut/synchronisation', params],
            'Référentiel de compétences synchronisé',
            'Erreur lors de la synchronisation ORéBUT',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans synchroniserOrebutService:', error);
        throw error;
    }
};
