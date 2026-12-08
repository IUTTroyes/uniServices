import axios from 'axios';
import apiCall from '@helpers/apiCall';

/**
 * Assistant de première installation. Client axios brut (sans intercepteur d'authentification ni contexte annuel) :
 * aucun compte n'existe encore. Le jeton INSTALL_TOKEN accompagne chaque écriture.
 */

const options = { baseURL: import.meta.env.VITE_BASE_URL || '' };

// ----------------------------------------------
// ------------------- GET ----------------------
// ----------------------------------------------

/** { disponible, jetonConfigure } : l'assistant n'est proposé que sur une instance sans utilisateur. */
const getEtatInstallationService = async (showToast = false) => {
    try {
        return await apiCall(
            axios.get,
            ['/api/installation', options],
            'État de l’installation récupéré',
            'Impossible de vérifier l’état de l’installation',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans getEtatInstallationService:', error);
        throw error;
    }
};

// ----------------------------------------------
// ------------------- CREATE -------------------
// ----------------------------------------------

/** Vérifie le jeton ; renvoie { modules, prerempli }. L'écran affiche lui-même le motif d'un refus. */
const verifierJetonInstallationService = async (jeton, showToast = false) => {
    try {
        return await apiCall(
            axios.post,
            ['/api/installation/jeton', { jeton }, options],
            'Jeton d’installation accepté',
            'Jeton d’installation refusé',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans verifierJetonInstallationService:', error);
        throw error;
    }
};

/** Crée l'établissement, ses structures, l'année universitaire, les modules et le super-administrateur. */
const installerService = async (payload, showToast = true) => {
    try {
        return await apiCall(
            axios.post,
            ['/api/installation', payload, options],
            'Installation terminée : vous pouvez vous connecter.',
            'L’installation n’a pas pu être enregistrée',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans installerService:', error);
        throw error;
    }
};

export { getEtatInstallationService, verifierJetonInstallationService, installerService };
