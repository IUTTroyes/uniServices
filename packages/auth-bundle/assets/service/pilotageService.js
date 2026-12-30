import api from '@helpers/axios';
import apiCall from '@helpers/apiCall';

/** Page de pilotage (super administrateur). */

/** apiCall dans un try/catch qui journalise puis relance. */
const lire = async (nom, url, erreur, showToast) => {
    try {
        return await apiCall(api.get, [url], 'Données récupérées', erreur, showToast);
    } catch (error) {
        console.error(`Erreur dans ${nom}:`, error);
        throw error;
    }
};

// ----------------------------------------------
// ------------------- GET ----------------------
// ----------------------------------------------

const getPilotageServicesService = async (showToast = false) =>
    lire('getPilotageServicesService', '/api/pilotage/services', 'Impossible de charger la liste des services.', showToast);

const getPilotageServiceService = async (cle, showToast = false) =>
    lire('getPilotageServiceService', `/api/pilotage/services/${cle}`, 'Impossible de contrôler le service.', showToast);

const getPilotageTachesService = async (showToast = false) =>
    lire('getPilotageTachesService', '/api/pilotage/taches', 'Impossible de charger les tâches planifiées.', showToast);

const getPilotageAlertesService = async (showToast = false) =>
    lire('getPilotageAlertesService', '/api/pilotage/alertes', 'Impossible de charger les alertes.', showToast);

export {
    getPilotageServicesService,
    getPilotageServiceService,
    getPilotageTachesService,
    getPilotageAlertesService
};
