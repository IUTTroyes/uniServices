/** Modération des commentaires libres : analyse par IA, signalements et décisions du responsable qualité. */
import api from '@helpers/axios';
import apiCall from '@helpers/apiCall';

// GET
const getModerationService = async (uuid, tous = false, showToast = false) => {
    try {
        return await apiCall(api.get, [`/api/questionnaires/${uuid}/moderation${tous ? '?tous=1' : ''}`], '', 'Impossible de charger la modération des commentaires', showToast);
    } catch (error) {
        console.error('getModerationService', error);
        throw error;
    }
};

// CREATE
/** Analyse le lot suivant ; à répéter tant que `restants` est positif. */
const analyserCommentairesService = async (uuid, showToast = true) => {
    try {
        return await apiCall(api.post, [`/api/questionnaires/${uuid}/moderation/analyser`, {}], '', 'L\'analyse des commentaires a échoué', showToast);
    } catch (error) {
        console.error('analyserCommentairesService', error);
        throw error;
    }
};

// UPDATE
const deciderCommentaireService = async (uuid, id, decision, texte = null, showToast = true) => {
    try {
        return await apiCall(api.put, [`/api/questionnaires/${uuid}/moderation/commentaires/${id}`, { decision, texte }],
            'Décision enregistrée', 'Impossible d\'enregistrer la décision', showToast);
    } catch (error) {
        console.error('deciderCommentaireService', error);
        throw error;
    }
};

/** Ouvre ou referme les résultats aux départements. */
const publierAuxDepartementsService = async (uuid, publie, showToast = true) => {
    try {
        return await apiCall(api.put, [`/api/questionnaires/${uuid}/publication-departements`, { publie }],
            publie ? 'Résultats publiés aux départements' : 'Résultats réservés au référent qualité',
            'Impossible de modifier la publication des résultats', showToast);
    } catch (error) {
        console.error('publierAuxDepartementsService', error);
        throw error;
    }
};

export { getModerationService, analyserCommentairesService, deciderCommentaireService, publierAuxDepartementsService };
