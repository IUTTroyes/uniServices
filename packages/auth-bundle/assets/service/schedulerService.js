import api from '@helpers/axios';
import apiCall from '@helpers/apiCall';

/** Tâches planifiées (configuration, super administrateur). */

const MERGE_PATCH = { headers: { 'Content-Type': 'application/merge-patch+json' } };
const JSON_LD = { headers: { 'Content-Type': 'application/ld+json' } };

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
// ------------------- GET ----------------------
// ----------------------------------------------

const getSchedulerTasksService = async (showToast = false) =>
    (await appel('getSchedulerTasksService', api.get, ['/api/scheduler_tasks'], 'Tâches récupérées', 'Impossible de charger la liste des tâches.', showToast)).member;

const getSchedulerTaskService = async (id, showToast = false) =>
    appel('getSchedulerTaskService', api.get, [`/api/scheduler_tasks/${id}`], 'Tâche récupérée', 'Impossible de charger la tâche planifiée.', showToast);

/** Commandes Symfony que l'on peut planifier. */
const getSchedulerCommandsService = async (showToast = false) => {
    const reponse = await appel('getSchedulerCommandsService', api.get, ['/api/scheduler/available-commands'], 'Commandes récupérées', 'Impossible de charger la liste des commandes disponibles.', showToast);
    return reponse?.member ?? reponse ?? [];
};

// ----------------------------------------------
// ------------------- CREATE -------------------
// ----------------------------------------------

const createSchedulerTaskService = async (payload, showToast = true) =>
    appel('createSchedulerTaskService', api.post, ['/api/scheduler_tasks', payload, JSON_LD], 'Tâche planifiée créée.', "Une erreur est survenue lors de l'enregistrement.", showToast);

// ----------------------------------------------
// ------------------- UPDATE -------------------
// ----------------------------------------------

const updateSchedulerTaskService = async (id, payload, showToast = true) =>
    appel('updateSchedulerTaskService', api.patch, [`/api/scheduler_tasks/${id}`, payload, MERGE_PATCH], 'Tâche planifiée mise à jour.', "Une erreur est survenue lors de l'enregistrement.", showToast);

// ----------------------------------------------
// ------------------- DELETE -------------------
// ----------------------------------------------

const deleteSchedulerTaskService = async (id, showToast = true) => {
    await appel('deleteSchedulerTaskService', api.delete, [`/api/scheduler_tasks/${id}`], 'La tâche planifiée a été supprimée.', 'Impossible de supprimer la tâche planifiée.', showToast);
};

export {
    getSchedulerTasksService,
    getSchedulerTaskService,
    getSchedulerCommandsService,
    createSchedulerTaskService,
    updateSchedulerTaskService,
    deleteSchedulerTaskService,
};
