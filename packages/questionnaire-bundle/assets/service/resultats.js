/** Résultats : statistiques agrégées et exports (Excel, PDF). */
import api from '@helpers/axios';
import apiCall from '@helpers/apiCall';
import { telecharger } from './client';

const getAnalyticsService = async (surveyUuid, showToast = false) => {
    try {
        return await apiCall(
            api.get,
            [`/api/questionnaires/${surveyUuid}/analytics`],
            'Statistiques du questionnaire récupérées avec succès',
            'Erreur lors de la récupération des statistiques du questionnaire',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans getAnalyticsService:', error);
        throw error;
    }
}

/** Nom de fichier annoncé par le serveur (Content-Disposition), sinon celui proposé. */
const nomFichier = (response, defaut) => {
    const entete = response.headers?.['content-disposition'] || '';
    const trouve = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(entete);
    return trouve ? decodeURIComponent(trouve[1]) : defaut;
};

/** Export Excel des statistiques (refusé en 409 sous le seuil d'anonymat). */
/** Export Excel, éventuellement limité à des sections (restitution individuelle). */
/** Requête qui garde la réponse entière (en-tête Content-Disposition) comme données d'apiCall. */
const avecEntetes = (methode) => (...args) => methode(...args).then(response => ({ status: response.status, data: response }));

/** Toast laissé à l'écran (message propre à chaque export). */
const exportExcelService = async (surveyUuid, sections = [], showToast = false) => {
    const params = sections.length ? { sections: sections.join(',') } : {};
    try {
        const response = await apiCall(
            avecEntetes(api.get),
            [`/api/questionnaires/${surveyUuid}/export-excel`, { responseType: 'blob', params }],
            'Export Excel téléchargé',
            "Erreur lors de l'export Excel",
            showToast
        );
        telecharger(new Blob([response.data]), nomFichier(response, `Statistiques_${surveyUuid}.xlsx`));
    } catch (error) {
        console.error('Erreur dans exportExcelService:', error);
        throw error;
    }
};

/** Export PDF : les graphiques rendus côté client sont transmis en images ({ cle: 'data:image/png;base64,…' }). */
// Écriture technique sans toast par défaut (aperçu, export, contrôle ou marquage automatique).
const exportPdfService = async (surveyUuid, charts = {}, sections = [], showToast = false) => {
    const params = sections.length ? { sections: sections.join(',') } : {};
    try {
        const response = await apiCall(
            avecEntetes(api.post),
            [`/api/questionnaires/${surveyUuid}/export-pdf`, { charts }, { responseType: 'blob', params }],
            'Export PDF téléchargé',
            "Erreur lors de l'export PDF",
            showToast
        );
        telecharger(new Blob([response.data], { type: 'application/pdf' }), nomFichier(response, `Statistiques_${surveyUuid}.pdf`));
    } catch (error) {
        console.error('Erreur dans exportPdfService:', error);
        throw error;
    }
};

export {
    getAnalyticsService,
    exportExcelService,
    exportPdfService
};
