import api from '@helpers/axios';
import apiCall from '@helpers/apiCall';

// GET
const getTrombinoscopeService = async (departementId, showToast = false) => {
    try {
        return await apiCall(api.get, [`/api/intranet/trombinoscope/${departementId}`], 'Trombinoscope chargé', 'Erreur lors du chargement du trombinoscope', showToast);
    } catch (error) {
        console.error('Erreur dans getTrombinoscopeService:', error);
        throw error;
    }
};

export { getTrombinoscopeService };
