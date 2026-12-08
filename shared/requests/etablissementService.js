import api from '@helpers/axios';
import apiCall from '@helpers/apiCall';
// ----------------------------------------------
// ------------------- GET ----------------------
// ----------------------------------------------

const getEtablissementService = async (showToast = false) => {
    try {
        return await apiCall(
            api.get,
            [`/api/etablissements`],
            'Établissement récupéré avec succès',
            'Erreur lors de la récupération de l\'établissement',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans getEtablissementService:', error);
        throw error;
    }
}

const getEtablissementByIdService = async (etablissementId, showToast = false) => {
    try {
        return await apiCall(
            api.get,
            [`/api/etablissements/${etablissementId}`],
            'Établissement récupéré avec succès',
            'Erreur lors de la récupération de l\'établissement',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans getEtablissementByIdService:', error);
        throw error;
    }
}

/** Inventaire préalable à la suppression définitive (super administrateur). */
const getEtablissementSuppressionService = async (etablissementId, showToast = false) => {
    try {
        return await apiCall(
            api.get,
            [`/api/organisation/etablissements/${etablissementId}/suppression`],
            'Inventaire récupéré avec succès',
            'Erreur lors de la récupération de l\'inventaire de suppression',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans getEtablissementSuppressionService:', error);
        throw error;
    }
}

/** Personnels rattachés à l'établissement et leurs habilitations à ce niveau (super administrateur). */
const getEtablissementPersonnelsService = async (etablissementId, showToast = false) => {
    try {
        const response = await apiCall(
            api.get,
            [`/api/organisation/etablissements/${etablissementId}/personnels`],
            'Personnels récupérés avec succès',
            'Erreur lors de la récupération des personnels de l\'établissement',
            showToast
        );
        return response.member;
    } catch (error) {
        console.error('Erreur dans getEtablissementPersonnelsService:', error);
        throw error;
    }
}

/** Départements et services de l'établissement, avec leur direction et leur nombre de membres (super administrateur). */
const getEtablissementStructuresService = async (etablissementId, showToast = false) => {
    try {
        return await apiCall(
            api.get,
            [`/api/organisation/etablissements/${etablissementId}/structures`],
            'Structures récupérées avec succès',
            'Erreur lors de la récupération des structures',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans getEtablissementStructuresService:', error);
        throw error;
    }
}

// ----------------------------------------------
// ------------------- CREATE -------------------
// ----------------------------------------------

const createEtablissementService = async (data, showToast = true) => {
    try {
        return await apiCall(
            api.post,
            ['/api/etablissements', data, { headers: { 'Content-Type': 'application/ld+json' } }],
            'Établissement créé avec succès',
            'Erreur lors de la création de l\'établissement',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans createEtablissementService:', error);
        throw error;
    }
}

// ----------------------------------------------
// ------------------- UPDATE -------------------
// ----------------------------------------------

const updateEtablissementService = async (etablissementId, data, showToast = false) => {
    try {
        return await apiCall(
            api.patch,
            [`/api/etablissements/${etablissementId}`, data, { headers: { 'Content-Type': 'application/merge-patch+json' } }],
            'Établissement mis à jour avec succès',
            'Erreur lors de la mise à jour de l\'établissement',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans updateEtablissementService:', error);
        throw error;
    }
}

const uploadEtablissementLogoService = async (etablissementId, formData, showToast = false) => {
    try {
        return await apiCall(
            api.post,
            [`/api/etablissements/${etablissementId}/logo`, formData],
            'Logo mis à jour avec succès',
            'Erreur lors de la mise à jour du logo',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans uploadEtablissementLogoService:', error);
        throw error;
    }
}

// ----------------------------------------------
// ------------------- DELETE -------------------
// ----------------------------------------------

/** Suppression définitive : `confirmation` doit reprendre le libellé exact de l'établissement. */
const deleteEtablissementService = async (etablissementId, confirmation, showToast = true) => {
    try {
        return await apiCall(
            api.delete,
            [`/api/etablissements/${etablissementId}`, { params: { confirmation } }],
            'Établissement supprimé avec succès',
            'Erreur lors de la suppression de l\'établissement',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans deleteEtablissementService:', error);
        throw error;
    }
}

export {
    getEtablissementService,
    getEtablissementByIdService,
    getEtablissementSuppressionService,
    getEtablissementPersonnelsService,
    getEtablissementStructuresService,
    createEtablissementService,
    updateEtablissementService,
    uploadEtablissementLogoService,
    deleteEtablissementService,
};
