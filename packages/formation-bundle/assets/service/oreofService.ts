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

// Les référentiels de compétences viennent d'ORéBUT (orebutService.js) ; OReOF ne sert plus qu'au programme.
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

export { synchronisationProgrameOreofService };
