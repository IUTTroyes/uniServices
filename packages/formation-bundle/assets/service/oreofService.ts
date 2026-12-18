import api from '@helpers/axios';
import apiCall from '@helpers/apiCall';

type ParametresSynchronisation = {
    selectedDiplome: number | string,
    /** Identifiant du parcours ORéOF pour l'année sélectionnée ; à défaut, celui déjà mémorisé sur le PN. */
    oreofId?: number | string | null,
    /** Exécute la synchronisation sans rien enregistrer et renvoie le rapport. */
    simulation?: boolean,
};

type CompteurSynchro = { crees: number, maj: number, inchanges: number };

/** Bilan renvoyé par le serveur : ce qui est créé / mis à jour, et ce qui demande un regard humain. */
type RapportSynchronisation = {
    simulation: boolean,
    compteurs: Record<'pn' | 'annees' | 'semestres' | 'ues' | 'enseignements' | 'liens', CompteurSynchro>,
    avertissements: string[],
    absentsOreof: string[],
};

type ParcoursOreof = { id: number, uuid: number | null, idPrecedent: number | null, formation: string, parcours: string, annee: number | null };

// ----------------------------------------------
// -------------------- GET ---------------------
// ----------------------------------------------

/** Parcours de BUT de l'offre ORéOF pour l'année universitaire sélectionnée (filtre texte facultatif) ; le diplôme sert au contrôle d'accès. */
const getOffreOreofService = async (diplomeId: number | string, q = '', showToast = false): Promise<ParcoursOreof[]> => {
    try {
        // apiCall enveloppe les tableaux dans { member, items, … } : on renvoie la liste.
        const reponse = await apiCall(
            api.get,
            [`/api/oreof/offre`, { params: { diplome: diplomeId, q } }],
            'Offre ORéOF chargée',
            "Erreur lors du chargement de l'offre ORéOF",
            showToast
        );
        return reponse?.member ?? [];
    } catch (error) {
        console.error('Erreur dans getOffreOreofService:', error);
        throw error;
    }
}

// ----------------------------------------------
// ------------------- CREATE -------------------
// ----------------------------------------------

// Les référentiels de compétences viennent d'ORéBUT (orebutService.js) ; OReOF ne sert plus qu'au programme.
const synchronisationProgrameOreofService = async (params: ParametresSynchronisation, showToast = true): Promise<RapportSynchronisation> => {
    try {
        return await apiCall(
            api.post,
            [`/api/oreof/ref-formation/synchronisation`, { ...params }],
            params.simulation ? 'Simulation terminée' : 'Programme synchronisé',
            'Erreur lors de la synchronisation du programme',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans synchronisationProgrameOreofService:', error);
        throw error;
    }
}

export { getOffreOreofService, synchronisationProgrameOreofService };
export type { ParcoursOreof, RapportSynchronisation };
