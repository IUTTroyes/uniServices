import axios from 'axios';
import apiCall from '@helpers/apiCall';

// Client axios brut : la route est publique et sert aussi avant la connexion.

// ----------------------------------------------
// ------------------- GET ----------------------
// ----------------------------------------------

const getContactSupportService = async (showToast = false) => {
    try {
        const data = await apiCall(
            axios.get,
            ['/api/public/login-branding', { baseURL: import.meta.env.VITE_BASE_URL || '' }],
            'Contact récupéré',
            'Erreur lors de la récupération du contact',
            showToast
        );
        return data?.contact_support ?? null;
    } catch (error) {
        console.error('Erreur dans getContactSupportService:', error);
        throw error;
    }
};

export { getContactSupportService };
