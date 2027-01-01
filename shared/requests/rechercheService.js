import api from '@helpers/axios';
import apiCall from '@helpers/apiCall';

/** Recherche globale (barre du haut). */

// ----------------------------------------------
// ------------------- GET ----------------------
// ----------------------------------------------

/**
 * { groupes: [{ type, libelle, total, resultats }], departement: { libelle, limite } | null }.
 * « type » déplie une seule catégorie ; « tous » lève la limite au département actif.
 */
const rechercherService = async (q, type = null, tous = false, showToast = false) => {
    try {
        return await apiCall(
            api.get,
            ['/api/recherche', { params: { q, ...(type && { type }), ...(tous && { portee: 'tous' }) } }],
            'Recherche terminée',
            'Erreur lors de la recherche',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans rechercherService:', error);
        throw error;
    }
};

export { rechercherService };
