import api from '@helpers/axios';
import { JSON_LD, appel } from './client';

// ----------------------------------------------
// ------------------- CREATE -------------------
// ----------------------------------------------

/** Demande d'avenant (étudiant, convention signée) ou avenant saisi par le service des stages. */
// Toast laissé à l'écran, qui affiche un message propre au contexte.
const createStageAvenantService = async (data, showToast = false) =>
    appel('createStageAvenantService', api.post, ['/api/stage_avenants', data, JSON_LD], 'Avenant enregistré', "Erreur lors de l'enregistrement de l'avenant", showToast);

// ----------------------------------------------
// ------------------- UPDATE -------------------
// ----------------------------------------------

/** Validation d'un avenant : ses modifications sont appliquées au dossier. */
// Toast laissé à l'écran, qui affiche un message propre au contexte.
const validateStageAvenantService = async (id, showToast = false) =>
    appel('validateStageAvenantService', api.post, [`/api/stage_avenants/${id}/validate`], 'Avenant validé', "Erreur lors de la validation de l'avenant", showToast);

export { createStageAvenantService, validateStageAvenantService };
