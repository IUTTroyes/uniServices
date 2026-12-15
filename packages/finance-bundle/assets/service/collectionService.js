import api from '@helpers/axios';
import apiCall from '@helpers/apiCall';

// ----------------------------------------------
// ------------------- GET ----------------------
// ----------------------------------------------

/**
 * Page d'une collection API Platform quelconque, pour les composants génériques (tableau paginé côté serveur).
 * Renvoie la collection normalisée par apiCall : { items, member, totalItems, totalRecords, raw }.
 */
const getCollectionService = async (endpoint, params = {}, showToast = false) => {
    try {
        return await apiCall(
            api.get,
            [endpoint, { params }],
            'Liste récupérée',
            'Erreur lors du chargement de la liste',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans getCollectionService:', error);
        throw error;
    }
};

export { getCollectionService };
