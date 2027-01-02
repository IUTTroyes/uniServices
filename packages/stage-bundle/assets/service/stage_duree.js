import api from '@helpers/axios';
import { appel } from './client';

// ----------------------------------------------
// ------------------- GET ----------------------
// ----------------------------------------------

/** Durée en jours de présence d'une plage de stage, et alertes. */
const getDureeStageService = async (params, showToast = false) =>
    appel('getDureeStageService', api.get, ['/api/stage/duree', { params }], 'Durée calculée', 'Erreur lors du calcul de la durée', showToast);

export { getDureeStageService };
