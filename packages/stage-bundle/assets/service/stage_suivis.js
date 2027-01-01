import api from '@helpers/axios';
import { appel } from './client';

// ----------------------------------------------
// ------------------- GET ----------------------
// ----------------------------------------------

/** Suivis par enseignant d'un département (le premier géré si aucun n'est précisé). */
const getSuivisEnseignantsService = async (departementId = null, showToast = false) =>
    appel('getSuivisEnseignantsService', api.get, ['/api/stage/suivis-enseignants', { params: departementId ? { departement: departementId } : {} }], 'Suivis récupérés', 'Erreur lors de la récupération des suivis', showToast);

export { getSuivisEnseignantsService };
