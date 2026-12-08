import api from '@helpers/axios';
import apiCall from '@helpers/apiCall';

/** Périodes de stage, pour l'écran d'administration de l'intranet (liste paginée par CustomDataTable). */

/** apiCall dans un try/catch qui journalise puis relance. */
const appel = async (nom, methode, args, succes, erreur, showToast) => {
    try {
        return await apiCall(methode, args, succes, erreur, showToast);
    } catch (error) {
        console.error(`Erreur dans ${nom}:`, error);
        throw error;
    }
};

// ----------------------------------------------
// ------------------- CREATE -------------------
// ----------------------------------------------

const createStagePeriodeService = async (data, showToast = true) =>
    appel('createStagePeriodeService', api.post, ['/api/stage_periodes', data, { headers: { 'Content-Type': 'application/ld+json' } }], 'Période de stage créée', 'Une erreur est survenue lors de la création de la période de stage', showToast);

// ----------------------------------------------
// ------------------- UPDATE -------------------
// ----------------------------------------------

const updateStagePeriodeService = async (id, data, showToast = true) =>
    appel('updateStagePeriodeService', api.patch, [`/api/stage_periodes/${id}`, data, { headers: { 'Content-Type': 'application/merge-patch+json' } }], 'Période de stage mise à jour', 'Une erreur est survenue lors de la mise à jour de la période de stage', showToast);

// ----------------------------------------------
// ------------------- DELETE -------------------
// ----------------------------------------------

const deleteStagePeriodeService = async (id, showToast = true) => {
    await appel('deleteStagePeriodeService', api.delete, [`/api/stage_periodes/${id}`], 'Période de stage supprimée', 'Une erreur est survenue lors de la suppression de la période de stage', showToast);
};

export { createStagePeriodeService, updateStagePeriodeService, deleteStagePeriodeService };
