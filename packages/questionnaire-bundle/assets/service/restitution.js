/** « Vous avez dit, nous avons fait » : retour fait aux répondants d'un questionnaire clôturé. */
import api from '@helpers/axios';
import apiCall from '@helpers/apiCall';

// GET
const getRestitutionService = async (uuid, showToast = false) => {
    try {
        return await apiCall(api.get, [`/api/questionnaires/${uuid}/restitution`], '', 'Impossible de charger le retour aux répondants', showToast);
    } catch (error) {
        console.error('getRestitutionService', error);
        throw error;
    }
};

const getMesRestitutionsService = async (showToast = false) => {
    try {
        return await apiCall(api.get, [`/api/questionnaire/mes-restitutions`], '', 'Impossible de charger les retours', showToast);
    } catch (error) {
        console.error('getMesRestitutionsService', error);
        throw error;
    }
};

// UPDATE
const saveRestitutionService = async (uuid, points, publier, showToast = true) => {
    try {
        return await apiCall(api.put, [`/api/questionnaires/${uuid}/restitution`, { points, publier }],
            publier ? 'Retour publié' : 'Brouillon enregistré', 'Impossible d\'enregistrer le retour', showToast);
    } catch (error) {
        console.error('saveRestitutionService', error);
        throw error;
    }
};

export { getRestitutionService, getMesRestitutionsService, saveRestitutionService };
