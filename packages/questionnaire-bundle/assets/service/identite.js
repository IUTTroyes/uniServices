/** Identité publique de l'établissement, pour les pages ouvertes sans connexion (client axios brut, sans session). */
import axios from 'axios';
import apiCall from '@helpers/apiCall';

// GET
const getIdentitePubliqueService = async (showToast = false) => {
    try {
        return await apiCall(axios.get, ['/api/public/login-branding', { baseURL: import.meta.env.VITE_BASE_URL || '' }],
            '', 'Impossible de charger l\'identité de l\'établissement', showToast);
    } catch (error) {
        console.error('Erreur dans getIdentitePubliqueService:', error);
        throw error;
    }
};

export { getIdentitePubliqueService };
