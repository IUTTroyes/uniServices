/** Enquêtes aux tuteurs d'entreprise : couples tuteur/étudiant et page d'un tuteur. */
import api from '@helpers/axios';
import apiCall from '@helpers/apiCall';

// GET
/** Couples importés d'un questionnaire : { titre, brouillon, semestre, couples: [...] }. */
const getTuteursService = async (uuid, showToast = false) => {
    try {
        return await apiCall(api.get, [`/api/questionnaires/${uuid}/tuteurs`], '', 'Impossible de charger les tuteurs', showToast);
    } catch (error) {
        console.error('Erreur dans getTuteursService:', error);
        throw error;
    }
};

/** Page d'un tuteur, par le lien reçu : { tuteur, demandes: [...] }. */
const getPageTuteurService = async (jeton, showToast = false) => {
    try {
        return await apiCall(api.get, [`/api/questionnaire-tuteur/${jeton}`], '', 'Impossible de charger vos étudiants', showToast);
    } catch (error) {
        console.error('Erreur dans getPageTuteurService:', error);
        throw error;
    }
};

// CREATE
const importerTuteursService = async (uuid, semestre, csv, showToast = true) => {
    try {
        return await apiCall(api.post, [`/api/questionnaires/${uuid}/tuteurs`, { semestre, csv }, { headers: { 'Content-Type': 'application/ld+json' } }],
            'Couples importés', 'Import impossible', showToast);
    } catch (error) {
        console.error('Erreur dans importerTuteursService:', error);
        throw error;
    }
};

export { getTuteursService, getPageTuteurService, importerTuteursService };
