import api from '@helpers/axios';
import apiCall from '@helpers/apiCall';

// ----------------------------------------------
// ------------------- GET ----------------------
// ----------------------------------------------

const getAllDepartementsService = async (scope = "",showToast = false) => {
    try {
        const response = await apiCall(
            api.get,
            [`/api${scope}/structure_departements`],
            'Départements récupérés avec succès',
            'Erreur lors de la récupération des départements',
            showToast
        );
        return response.member
    } catch (error) {
        console.error('Erreur dans getAllDepartementsService:', error);
        throw error;
    }
}

const getDepartementService = async (departementId, showToast = false) => {
    try {
        return await apiCall(
            api.get,
            [`/api/structure_departements/${departementId}`],
            'Département récupéré avec succès',
            'Erreur lors de la récupération du département',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans getDepartementService:', error);
        throw error;
    }
}

const getDepartementsPersonnelService = async (personnelId, actif, showToast = false) => {
    try {
        const params = {};
        if (personnelId !== undefined && personnelId !== null) {
            params.personnel = personnelId;
        }
        if (actif !== undefined && actif !== null) {
            params.actif = actif;
        }
        const response = await apiCall(
            api.get,
            ['/api/structure_departements', { params }],
            'Départements du personnel récupérés avec succès',
            'Erreur lors de la récupération des départements du personnel',
            showToast
        );
        return response.member;
    } catch (error) {
        console.error('Erreur dans getDepartementsPersonnelService:', error);
        throw error;
    }
}

// ----------------------------------------------
// ------------------- CREATE -------------------
// ----------------------------------------------

const createDepartementService = async (data, showToast = true) => {
    try {
        return await apiCall(
            api.post,
            ['/api/structure_departements', data, {
                headers: {
                    'Content-Type': 'application/ld+json'
                }
            }],
            'Département créé avec succès',
            'Erreur lors de la création du département',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans createDepartementService:', error);
        throw error;
    }
}

// ----------------------------------------------
// ------------------- UPDATE -------------------
// ----------------------------------------------

const changeDepartementActifService = async (departementId, showToast = true) => {
    try {
        console.log('changeDepartementActifService', departementId);
        return await apiCall(
            api.post,
            [`/api/structure_departement_personnels/${departementId}/change_departement`, {departementId}, {
                headers: {
                    'Content-Type': 'application/ld+json'
                }
            }],
            'Département actif changé avec succès',
            'Erreur lors du changement de département actif',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans changeDepartementActifService:', error);
        throw error;
    }
}

const updateDepartementService = async (departementId, data,showToast = true) => {
    try {
        return await apiCall(
            api.patch,
            [`/api/structure_departements/${departementId}`, data, {
                headers: {
                    'Content-Type': 'application/merge-patch+json'
                }
            }],
            'Département mis à jour avec succès',
            'Erreur lors de la mise à jour du département',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans updateDepartementService:', error);
        throw error;
    }
}

// ----------------------------------------------
// ------------------- DELETE -------------------
// ----------------------------------------------

const deleteDepartementService = async (departementId, showToast = true) => {
    try {
        return await apiCall(
            api.delete,
            [`/api/structure_departements/${departementId}`],
            'Département supprimé avec succès',
            'Erreur lors de la suppression du département',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans deleteDepartementService:', error);
        throw error;
    }
}

/** Accès d'un personnel dans un département (modules, permissions, rattachement par défaut, affectation). */
const updateDepartementPersonnelAccesService = async (departementPersonnelId, data, showToast = true) => {
    try {
        return await apiCall(
            api.patch,
            [`/api/structure_departement_personnels/${departementPersonnelId}`, data, { headers: { 'Content-Type': 'application/merge-patch+json' } }],
            'Accès mis à jour',
            'Erreur lors de la mise à jour des accès',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans updateDepartementPersonnelAccesService:', error);
        throw error;
    }
}

export {
    updateDepartementPersonnelAccesService,
    getAllDepartementsService,
    getDepartementService,
    getDepartementsPersonnelService,
    createDepartementService,
    changeDepartementActifService,
    updateDepartementService,
    deleteDepartementService
};
