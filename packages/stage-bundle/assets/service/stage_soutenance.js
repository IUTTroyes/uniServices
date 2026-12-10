import api from '@helpers/axios';
import { appel } from './client';

// ----------------------------------------------
// ------------------- GET ----------------------
// ----------------------------------------------

const getStageSoutenancesService = async (stagePeriodeId, showToast = false) =>
    (await appel('getStageSoutenancesService', api.get, ['/api/stage_soutenances', { params: { stagePeriode: stagePeriodeId, pagination: false } }], 'Soutenances récupérées', 'Erreur lors du chargement des soutenances', showToast)).member;

/** Conflits d'un créneau envisagé : { hasConflict, messages }. */
// Écriture technique sans toast par défaut (aperçu, export, contrôle ou marquage automatique).
const checkConflitStageSoutenanceService = async (data, showToast = false) =>
    appel('checkConflitStageSoutenanceService', api.post, ['/api/stage_soutenances/validate-conflict', data], 'Créneau vérifié', 'Erreur lors de la vérification du créneau', showToast);

// ----------------------------------------------
// ------------------- CREATE -------------------
// ----------------------------------------------

/** Création ou modification d'un créneau (contrôle des conflits côté serveur). */
// Toast laissé à l'écran, qui affiche un message propre au contexte.
const saveStageSoutenanceService = async (data, showToast = true) =>
    appel('saveStageSoutenanceService', api.post, ['/api/stage_soutenances/save', data], 'Créneau enregistré', "Erreur lors de l'enregistrement du créneau", showToast);

/** Génération d'une série de créneaux sur une journée : { slotsCreated }. Toast laissé à l'écran (nombre de créneaux). */
const generateStageSoutenancesService = async (data, showToast = true) =>
    appel('generateStageSoutenancesService', api.post, ['/api/stage_soutenances/bulk-generate', data], 'Créneaux générés', 'Erreur lors de la génération des créneaux', showToast);

// ----------------------------------------------
// ------------------- DELETE -------------------
// ----------------------------------------------

// Toast laissé à l'écran, qui affiche un message propre au contexte.
const deleteStageSoutenanceService = async (id, showToast = true) => {
    await appel('deleteStageSoutenanceService', api.delete, [`/api/stage_soutenances/${id}`], 'Créneau supprimé', 'Erreur lors de la suppression du créneau', showToast);
};

export {
    getStageSoutenancesService,
    saveStageSoutenanceService,
    checkConflitStageSoutenanceService,
    generateStageSoutenancesService,
    deleteStageSoutenanceService
};
