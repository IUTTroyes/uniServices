import api from '@helpers/axios';
import { JSON_LD, MERGE_PATCH, appel } from './client';

// ----------------------------------------------
// ------------------- GET ----------------------
// ----------------------------------------------

/** Grille d'une période (responsable des stages). */
const getCriteresEvaluationService = async (periodeId, showToast = false) =>
    (await appel('getCriteresEvaluationService', api.get, ['/api/stage_evaluation_criteres', { params: { stagePeriode: periodeId, pagination: false } }], 'Critères récupérés', 'Erreur lors du chargement de la grille', showToast)).member;

/** Suivi d'un dossier (tuteur universitaire, responsables). */
const getEvaluationEntrepriseService = async (stageId, showToast = false) =>
    appel('getEvaluationEntrepriseService', api.get, [`/api/stage_etudiants/${stageId}/evaluation-entreprise`], 'Évaluation récupérée', "Erreur lors du chargement de l'évaluation", showToast);

/** Formulaire public (tuteur en entreprise, sans compte). */
const getFormulaireEvaluationService = async (jeton, showToast = false) =>
    appel('getFormulaireEvaluationService', api.get, [`/api/stage/evaluation-entreprise/${encodeURIComponent(jeton)}`], 'Formulaire récupéré', 'Lien invalide ou expiré', showToast);

// ----------------------------------------------
// ------------------- CREATE -------------------
// ----------------------------------------------

const createCritereEvaluationService = async (periodeId, data, showToast = true) =>
    appel('createCritereEvaluationService', api.post, ['/api/stage_evaluation_criteres', { ...data, stagePeriode: `/api/stage_periodes/${periodeId}` }, JSON_LD], 'Critère ajouté', "Erreur lors de l'ajout du critère", showToast);

/** Envoie (ou renvoie) le lien d'évaluation au tuteur en entreprise. */
// Toast laissé à l'écran, qui affiche un message propre au contexte.
const envoyerEvaluationEntrepriseService = async (stageId, showToast = false) =>
    appel('envoyerEvaluationEntrepriseService', api.post, [`/api/stage_etudiants/${stageId}/evaluation-entreprise/envoyer`], "Lien d'évaluation envoyé", "Erreur lors de l'envoi du lien", showToast);

// Toast laissé à l'écran, qui affiche un message propre au contexte.
const soumettreEvaluationService = async (jeton, data, showToast = false) =>
    appel('soumettreEvaluationService', api.post, [`/api/stage/evaluation-entreprise/${encodeURIComponent(jeton)}`, data], 'Évaluation enregistrée', "Erreur lors de l'enregistrement de l'évaluation", showToast);

// ----------------------------------------------
// ------------------- UPDATE -------------------
// ----------------------------------------------

const updateCritereEvaluationService = async (id, data, showToast = true) =>
    appel('updateCritereEvaluationService', api.patch, [`/api/stage_evaluation_criteres/${id}`, data, MERGE_PATCH], 'Critère modifié', 'Erreur lors de la modification du critère', showToast);

// ----------------------------------------------
// ------------------- DELETE -------------------
// ----------------------------------------------

const deleteCritereEvaluationService = async (id, showToast = true) => {
    await appel('deleteCritereEvaluationService', api.delete, [`/api/stage_evaluation_criteres/${id}`], 'Critère supprimé', 'Erreur lors de la suppression du critère', showToast);
};

export {
    getCriteresEvaluationService,
    createCritereEvaluationService,
    updateCritereEvaluationService,
    deleteCritereEvaluationService,
    getEvaluationEntrepriseService,
    envoyerEvaluationEntrepriseService,
    getFormulaireEvaluationService,
    soumettreEvaluationService
};
