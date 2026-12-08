import api from '@helpers/axios';
import apiCall from '@helpers/apiCall';

// ----------------------------------------------
// ------------------- GET ----------------------
// ----------------------------------------------

const getPersonnelEnseignantHrsService = async (personnelId, anneeUnivId, showToast = false) => {
    try {
        const response = await apiCall(
            api.get,
            [`/api/personnel_enseignant_hrs?anneeUniversitaire=${anneeUnivId}&personnel=${personnelId}`],
            'Heures du personnel récupérées avec succès',
            'Erreur lors de la récupération des heures du personnel',
            showToast
        );
        return response.member;
    } catch (error) {
        console.error('Erreur dans getPersonnelHrsService:', error);
        throw error;
    }
}

const getPersonnelEnseignantTypesHrsService = async (personnelId, anneeUnivId, showToast = false) => {
    try {
        const response = await apiCall(
            api.get,
            [`/api/personnel_enseignant_type_hrs`],
            'Types d\'heures du personnel récupérés avec succès',
            'Erreur lors de la récupération des types d\'heures du personnel',
            showToast
        );
        return response.member;
    } catch (error) {
        console.error('Erreur dans getPersonnelEnseignantTypesHrsService:', error);
        throw error;
    }
}

// ----------------------------------------------
// ------------------- CREATE -------------------
// ----------------------------------------------


// ----------------------------------------------
// ------------------- UPDATE -------------------
// ----------------------------------------------


// ----------------------------------------------
// ------------------- DELETE -------------------
// ----------------------------------------------

const deletePersonnelEnseignantHrsService = async (hrsId, showToast = false) => {
    try {
        return await apiCall(
            api.delete,
            [`/api/personnel_enseignant_hrs/${hrsId}`],
            'Heures du personnel supprimées avec succès',
            'Erreur lors de la suppression des heures du personnel',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans deletePersonnelEnseignantHrsService:', error);
        throw error;
    }
}

// ----------------------------------------------
// ------------------- CREATE -------------------
// ----------------------------------------------

/** Crée une HRS ou prime ; `data` contient les IRI (personnel, anneeUniversitaire, enseignantTypeHrs, semestre, diplome). */
const createPersonnelEnseignantHrsService = async (data, showToast = true, messageSucces = 'HRS ajoutée avec succès') => {
    try {
        return await apiCall(
            api.post,
            ['/api/personnel_enseignant_hrs', data, { headers: { 'Content-Type': 'application/ld+json' } }],
            messageSucces,
            'Erreur lors de la création de la HRS',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans createPersonnelEnseignantHrsService:', error);
        throw error;
    }
};

// ----------------------------------------------
// ------------------- UPDATE -------------------
// ----------------------------------------------

const updatePersonnelEnseignantHrsService = async (hrsId, data, showToast = true) => {
    try {
        return await apiCall(
            api.patch,
            [`/api/personnel_enseignant_hrs/${hrsId}`, data, { headers: { 'Content-Type': 'application/merge-patch+json' } }],
            'HRS mise à jour',
            'Erreur lors de la mise à jour de la HRS',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans updatePersonnelEnseignantHrsService:', error);
        throw error;
    }
};

export {
    getPersonnelEnseignantHrsService,
    getPersonnelEnseignantTypesHrsService,
    createPersonnelEnseignantHrsService,
    updatePersonnelEnseignantHrsService,
    deletePersonnelEnseignantHrsService,
};
