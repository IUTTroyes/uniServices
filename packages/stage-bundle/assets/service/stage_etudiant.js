import api from '@helpers/axios'
import apiCall from '@helpers/apiCall'
import { appel } from './client'

const getStageEtudiantsService = async (params = {}, showToast = false) => {
    try {
        const response = await apiCall(
            api.get,
            ['/api/stage_etudiants', { params }],
            'Étudiants de stage récupérés avec succès',
            'Erreur lors de la récupération des étudiants de stage',
            showToast
        );
        return response['member'] || response;
    } catch (error) {
        console.error('Erreur dans getStageEtudiantsService:', error);
        throw error;
    }
};

const updateStageEtudiantService = async (id, data, showToast = true) => {
    try {
        return await apiCall(
            api.patch,
            [`/api/stage_etudiants/${id}`, data, { headers: { 'Content-Type': 'application/merge-patch+json' } }],
            'Convention mise à jour avec succès',
            'Erreur lors de la mise à jour de la convention',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans updateStageEtudiantService:', error);
        throw error;
    }
};

const deleteStageEtudiantService = async (id, showToast = true) => {
    try {
        return await apiCall(
            api.delete,
            [`/api/stage_etudiants/${id}`],
            'Demande de convention supprimée',
            'Erreur lors de la suppression de la demande',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans deleteStageEtudiantService:', error);
        throw error;
    }
};

const createStageEtudiantService = async (data, showToast = true) => {
    try {
        return await apiCall(
            api.post,
            ['/api/stage_etudiants', data],
            'Demande de convention créée',
            'Erreur lors de la création de la demande',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans createStageEtudiantService:', error);
        throw error;
    }
};

/** Rappel à un étudiant qui n'a pas encore de demande de convention pour la période. */
const rappelRechercheStageService = async (periodeId, etudiantId, showToast = true) =>
    appel('rappelRechercheStageService', api.post, [`/api/stage_periodes/${periodeId}/rappel-recherche`, { etudiant: etudiantId }], 'Rappel envoyé (e-mail selon les préférences de l\'étudiant)', 'Le rappel n\'a pas pu être envoyé', showToast);

// ---------- Rapport de stage (fichier PDF stocké côté serveur) ----------

/** URL de téléchargement du rapport (à utiliser dans un lien : le navigateur envoie le cookie de session). */
const rapportStageUrl = (id) => `/api/stage_etudiants/${id}/rapport`;

// Toast laissé à l'écran, qui affiche un message propre au contexte.
const deposerRapportStageService = async (id, file, onProgress = null, showToast = true) => {
    const formData = new FormData();
    formData.append('file', file);
    const options = {
        headers: { 'Content-Type': 'multipart/form-data' },
        onUploadProgress: (event) => {
            if (onProgress && event.total) {
                onProgress(Math.round((event.loaded * 100) / event.total));
            }
        }
    };
    return appel('deposerRapportStageService', api.post, [rapportStageUrl(id), formData, options], 'Rapport déposé', 'Erreur lors du dépôt du rapport', showToast);
};

// Toast laissé à l'écran, qui affiche un message propre au contexte.
const retirerRapportStageService = async (id, showToast = true) =>
    appel('retirerRapportStageService', api.delete, [rapportStageUrl(id)], 'Rapport retiré', 'Erreur lors du retrait du rapport', showToast);

export {
    rappelRechercheStageService,
    rapportStageUrl,
    deposerRapportStageService,
    retirerRapportStageService,
    getStageEtudiantsService,
    createStageEtudiantService,
    updateStageEtudiantService,
    deleteStageEtudiantService
};

