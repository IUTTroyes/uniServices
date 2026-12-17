import axios from 'axios';
import apiCall from '@helpers/apiCall';

/**
 * Connexion et page de connexion. Client axios brut (sans intercepteur d'authentification ni contexte) :
 * l'utilisateur n'est pas encore connecté. Les écrans affichent leurs propres messages (401…), d'où showToast false.
 */

// ----------------------------------------------
// ------------------- GET ----------------------
// ----------------------------------------------

/** Logo et habillage publics de la page de connexion : { logo_name, … }. */
const getLoginBrandingService = async (showToast = false) => {
    try {
        return await apiCall(
            axios.get,
            ['/api/public/login-branding', { baseURL: import.meta.env.VITE_BASE_URL || '' }],
            'Habillage récupéré',
            "Erreur lors du chargement de l'habillage",
            showToast
        );
    } catch (error) {
        console.error('Erreur dans getLoginBrandingService:', error);
        throw error;
    }
};

// ----------------------------------------------
// ------------------- CREATE -------------------
// ----------------------------------------------

/** Ouvre la session : le serveur pose les cookies HTTP-only. */
const loginService = async (username, password, showToast = false) => {
    try {
        return await apiCall(
            axios.post,
            ['/api/login', { username, password }, { withCredentials: true }],
            'Connexion réussie',
            'Login ou mot de passe incorrect',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans loginService:', error);
        throw error;
    }
};

export { getLoginBrandingService, loginService };
