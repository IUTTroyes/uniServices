import api from '@helpers/axios'
import apiCall from '@helpers/apiCall'
import { appel } from './client'

const getStageTemplatesService = async (showToast = false) => {
    try {
        const response = await apiCall(
            api.get,
            ['/api/stage_convention_templates'],
            'Modèles de stage récupérés avec succès',
            'Erreur lors de la récupération des modèles',
            showToast
        );
        return response['member'] || response;
    } catch (error) {
        console.error('Erreur dans getStageTemplatesService:', error);
        throw error;
    }
};

const updateStageTemplateService = async (id, data, showToast = true) => {
    try {
        return await apiCall(
            api.patch,
            [`/api/stage_convention_templates/${id}`, data, { headers: { 'Content-Type': 'application/merge-patch+json' } }],
            'Modèle mis à jour avec succès',
            'Erreur lors de la mise à jour du modèle',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans updateStageTemplateService:', error);
        throw error;
    }
};

const createStageTemplateService = async (data, showToast = true) => {
    try {
        return await apiCall(
            api.post,
            ['/api/stage_convention_templates', data, { headers: { 'Content-Type': 'application/ld+json' } }],
            'Modèle créé avec succès',
            'Erreur lors de la création du modèle',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans createStageTemplateService:', error);
        throw error;
    }
};

const deleteStageTemplateService = async (id, showToast = true) => {
    await appel('deleteStageTemplateService', api.delete, [`/api/stage_convention_templates/${id}`], 'Modèle supprimé', 'Erreur lors de la suppression du modèle', showToast);
};

// ---------- Éditeur du modèle de convention (super administrateur) ----------

/** Modèle livré avec l'application : { code, libelle, texte }. */
const getModeleConventionDefautService = async (showToast = false) =>
    appel('getModeleConventionDefautService', api.get, ['/api/stage/modele-convention/defaut'], 'Modèle par défaut récupéré', 'Erreur lors du chargement du modèle par défaut', showToast);

/** Balises « {objet.champ} » disponibles dans les modèles. */
const getBalisesModeleConventionService = async (showToast = false) =>
    appel('getBalisesModeleConventionService', api.get, ['/api/stage/modele-convention/balises'], 'Balises récupérées', 'Erreur lors du chargement des balises', showToast);

/** Aperçu HTML du modèle rempli avec un vrai dossier : { html, dossier }. */
// Écriture technique sans toast par défaut (aperçu, export, contrôle ou marquage automatique).
const apercuModeleConventionService = async (texte, stageEtudiantId = null, showToast = false) =>
    appel('apercuModeleConventionService', api.post, ['/api/stage/modele-convention/apercu', { texte, stageEtudiantId }], 'Aperçu généré', "Erreur lors de la génération de l'aperçu", showToast);

export {
    deleteStageTemplateService,
    getModeleConventionDefautService,
    getBalisesModeleConventionService,
    apercuModeleConventionService,
    getStageTemplatesService,
    updateStageTemplateService,
    createStageTemplateService
};
