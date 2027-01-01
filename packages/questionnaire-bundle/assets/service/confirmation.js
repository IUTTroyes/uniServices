/** Confirmation, par le département, des matières à évaluer avant la publication d'une campagne. */
import api from '@helpers/axios';
import apiCall from '@helpers/apiCall';

// GET
/** Demandes qui me concernent (à confirmer ou en copie). */
const getMesConfirmationsService = async (showToast = false) => {
    try {
        const data = await apiCall(api.get, [`/api/questionnaire/confirmations`], '', 'Impossible de charger les matières à confirmer', showToast);
        // apiCall enveloppe les tableaux dans une collection.
        return data?.member ?? [];
    } catch (error) {
        console.error('Erreur dans getMesConfirmationsService:', error);
        throw error;
    }
};

const getConfirmationService = async (id, showToast = false) => {
    try {
        return await apiCall(api.get, [`/api/questionnaire/confirmations/${id}`], '', 'Impossible de charger la liste des matières', showToast);
    } catch (error) {
        console.error('Erreur dans getConfirmationService:', error);
        throw error;
    }
};

/** Suivi des demandes d'un questionnaire : { titre, brouillon, demandes: [...] }. */
const getSuiviConfirmationsService = async (uuid, showToast = false) => {
    try {
        return await apiCall(api.get, [`/api/questionnaires/${uuid}/confirmations`], '', 'Impossible de charger le suivi des confirmations', showToast);
    } catch (error) {
        console.error('Erreur dans getSuiviConfirmationsService:', error);
        throw error;
    }
};

// CREATE
const demanderConfirmationsService = async (uuid, echeance, showToast = true) => {
    try {
        return await apiCall(api.post, [`/api/questionnaires/${uuid}/confirmations`, { echeance }, { headers: { 'Content-Type': 'application/ld+json' } }],
            'Demandes de confirmation envoyées', 'Impossible d\'envoyer les demandes', showToast);
    } catch (error) {
        console.error('Erreur dans demanderConfirmationsService:', error);
        throw error;
    }
};

const relancerConfirmationsService = async (uuid, showToast = true) => {
    try {
        return await apiCall(api.post, [`/api/questionnaires/${uuid}/confirmations/relance`, {}, { headers: { 'Content-Type': 'application/ld+json' } }],
            'Relances envoyées', 'Impossible de relancer', showToast);
    } catch (error) {
        console.error('Erreur dans relancerConfirmationsService:', error);
        throw error;
    }
};

// UPDATE
const confirmerMatieresService = async (id, selection, commentaire, showToast = true) => {
    try {
        return await apiCall(api.put, [`/api/questionnaire/confirmations/${id}`, { selection, commentaire }],
            'Matières confirmées', 'Impossible de confirmer la liste', showToast);
    } catch (error) {
        console.error('Erreur dans confirmerMatieresService:', error);
        throw error;
    }
};

export {
    getMesConfirmationsService,
    getConfirmationService,
    getSuiviConfirmationsService,
    demanderConfirmationsService,
    relancerConfirmationsService,
    confirmerMatieresService,
};
