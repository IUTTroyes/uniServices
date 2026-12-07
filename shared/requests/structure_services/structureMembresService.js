import api from '@helpers/axios';
import apiCall from '@helpers/apiCall';

/** `type` : « departements » ou « services ». */
const urlStructure = (type, structureId) => `/api/organisation/structures/${type}/${structureId}`;

// ----------------------------------------------
// ------------------- GET ----------------------
// ----------------------------------------------

/** Structures dirigées par l'utilisateur connecté. */
const getMesStructuresService = async (showToast = false) => {
    try {
        const response = await apiCall(
            api.get,
            ['/api/organisation/mes-structures'],
            'Structures récupérées avec succès',
            'Erreur lors de la récupération de vos structures',
            showToast
        );
        return response.member;
    } catch (error) {
        console.error('Erreur dans getMesStructuresService:', error);
        throw error;
    }
}

/** Membres d'une structure, rôles réservés et modules attribuables. */
const getMembresStructureService = async (type, structureId, showToast = false) => {
    try {
        return await apiCall(
            api.get,
            [`${urlStructure(type, structureId)}/membres`],
            'Membres récupérés avec succès',
            'Erreur lors de la récupération des membres',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans getMembresStructureService:', error);
        throw error;
    }
}

/** Personnels rattachés à l'établissement de la structure, pas encore membres. */
const getCandidatsStructureService = async (type, structureId, recherche, showToast = false) => {
    try {
        const response = await apiCall(
            api.get,
            [`${urlStructure(type, structureId)}/candidats`, { params: { recherche } }],
            'Personnels récupérés avec succès',
            'Erreur lors de la recherche de personnels',
            showToast
        );
        return response.member;
    } catch (error) {
        console.error('Erreur dans getCandidatsStructureService:', error);
        throw error;
    }
}

// ----------------------------------------------
// ------------------- UPDATE -------------------
// ----------------------------------------------

/** Ajoute ou modifie un membre ; renvoie la liste des membres à jour. */
const saveMembreStructureService = async (type, structureId, personnelId, data, showToast = true) => {
    try {
        const response = await apiCall(
            api.put,
            [`${urlStructure(type, structureId)}/membres/${personnelId}`, data],
            'Membre enregistré avec succès',
            'Erreur lors de l\'enregistrement du membre',
            showToast
        );
        return response.member;
    } catch (error) {
        console.error('Erreur dans saveMembreStructureService:', error);
        throw error;
    }
}

/** Désigne la direction (liste complète d'identifiants de personnels) ; super administrateur. */
const updateDirectionStructureService = async (type, structureId, direction, showToast = true) => {
    try {
        const response = await apiCall(
            api.put,
            [`${urlStructure(type, structureId)}/direction`, { direction }],
            'Direction enregistrée avec succès',
            'Erreur lors de l\'enregistrement de la direction',
            showToast
        );
        return response.member;
    } catch (error) {
        console.error('Erreur dans updateDirectionStructureService:', error);
        throw error;
    }
}

// ----------------------------------------------
// ------------------- DELETE -------------------
// ----------------------------------------------

/** Retire un membre ; renvoie la liste des membres à jour. */
const deleteMembreStructureService = async (type, structureId, personnelId, showToast = true) => {
    try {
        const response = await apiCall(
            api.delete,
            [`${urlStructure(type, structureId)}/membres/${personnelId}`],
            'Membre retiré avec succès',
            'Erreur lors du retrait du membre',
            showToast
        );
        return response.member;
    } catch (error) {
        console.error('Erreur dans deleteMembreStructureService:', error);
        throw error;
    }
}

export {
    getMesStructuresService,
    getMembresStructureService,
    getCandidatsStructureService,
    saveMembreStructureService,
    updateDirectionStructureService,
    deleteMembreStructureService,
};
