import axios from 'axios';
import apiCall from '@helpers/apiCall';

// Client axios brut : les pages légales sont consultables sans connexion.

// ----------------------------------------------
// ------------------- GET ----------------------
// ----------------------------------------------

const getInformationsLegalesService = async (showToast = false) => {
    try {
        return await apiCall(
            axios.get,
            ['/api/public/informations-legales', { baseURL: import.meta.env.VITE_BASE_URL || '' }],
            'Informations récupérées',
            'Erreur lors de la récupération des informations légales',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans getInformationsLegalesService:', error);
        throw error;
    }
};

export { getInformationsLegalesService };
