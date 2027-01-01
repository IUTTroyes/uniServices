import api from '@helpers/axios';
import { appel } from './client';

// ----------------------------------------------
// ------------------- GET ----------------------
// ----------------------------------------------

/** Taux horaire minimal de la période donnée, sinon de l'établissement courant. */
const getTauxGratificationService = async (periodeId = null, showToast = false) =>
    appel('getTauxGratificationService', api.get, ['/api/stage/taux-gratification', { params: periodeId ? { periode: periodeId } : {} }], 'Taux de gratification récupéré', 'Erreur lors de la récupération du taux de gratification', showToast);

// ----------------------------------------------
// ------------------- UPDATE -------------------
// ----------------------------------------------

const updateTauxGratificationService = async (taux, showToast = true) =>
    appel('updateTauxGratificationService', api.put, ['/api/stage/taux-gratification', { taux }], 'Taux de gratification enregistré', "Erreur lors de l'enregistrement du taux de gratification", showToast);

export { getTauxGratificationService, updateTauxGratificationService };
