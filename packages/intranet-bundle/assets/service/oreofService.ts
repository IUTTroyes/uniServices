import api from '@helpers/axios';
import apiCall from '@helpers/apiCall';

type ParametresSynchronisation = {
    selectedDiplome: string,
    anneeUniversitaire: string,
    selectedAnneeRef: string,
    oreofId: string,
};

// ----------------------------------------------
// ------------------- CREATE -------------------
// ----------------------------------------------

/** Synchronise le référentiel de compétences ORéOF d'un département (diplôme facultatif). */
const synchronisationCompetencesOreofService = async (params: { departementId: number | string, diplomeId: number | string | null }, showToast = true) => {
    try {
        return await apiCall(
            api.post,
            [`/api/oreof/ref-competences/synchronisation`, params],
            'Référentiel de compétences synchronisé',
            'Erreur lors de la synchronisation du référentiel de compétences',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans synchronisationCompetencesOreofService:', error);
        throw error;
    }
}

const synchronisationProgrameOreofService = async (params: ParametresSynchronisation, showToast = true) => {
    try {
        return await apiCall(
            api.post,
            [`/api/oreof/ref-formation/synchronisation`, { ...params }],
            'Programme synchronisé',
            'Erreur lors de la synchronisation du programme',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans synchronisationProgrameOreofService:', error);
        throw error;
    }
}

export { synchronisationCompetencesOreofService, synchronisationProgrameOreofService };
