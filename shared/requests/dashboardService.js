import api from '@helpers/axios';
import apiCall from '@helpers/apiCall';

// Portail : disposition des widgets par espace (département, service ou établissement).
// Le paramètre `espace` (clé renvoyée par le catalogue) choisit l'espace ; sans lui, l'espace par défaut est utilisé.

// ----------------------------------------------
// ------------------- GET ----------------------
// ----------------------------------------------

const getDashboardService = async (params = {}, showToast = false) => {
    try {
        return await apiCall(
            api.get,
            ['/api/dashboard', { params }],
            'Dashboard récupéré avec succès',
            'Erreur lors du chargement du dashboard',
            showToast,
        );
    } catch (error) {
        console.error('Erreur dans getDashboardService:', error);
        throw error;
    }
};

const getDashboardWidgetDataService = async (url, params = {}, showToast = false) => {
    try {
        return await apiCall(
            api.get,
            [url, { params }],
            'Données du widget récupérées avec succès',
            'Erreur lors du chargement des données du widget',
            showToast,
        );
    } catch (error) {
        console.error('Erreur dans getDashboardWidgetDataService:', error);
        throw error;
    }
};

const getWidgetsCatalogService = async (params = {}, showToast = false) => {
    try {
        return await apiCall(
            api.get,
            ['/api/widgets/catalog', { params }],
            'Catalogue des widgets récupéré avec succès',
            'Erreur lors du chargement du catalogue des widgets',
            showToast,
        );
    } catch (error) {
        console.error('Erreur dans getWidgetsCatalogService:', error);
        throw error;
    }
};

const getWidgetsAvailableService = async (dashboardCode, params = {}, showToast = false) => {
    try {
        return await apiCall(
            api.get,
            [`/api/widgets/available/${dashboardCode}`, { params }],
            'Widgets disponibles récupérés avec succès',
            'Erreur lors du chargement des widgets disponibles',
            showToast,
        );
    } catch (error) {
        console.error('Erreur dans getWidgetsAvailableService:', error);
        throw error;
    }
};

const getWidgetDataByCodeService = async (code, params = {}, showToast = false) => {
    try {
        return await apiCall(
            api.get,
            [`/api/widgets/${code}/data`, { params }],
            'Données du widget récupérées avec succès',
            'Erreur lors du chargement des données du widget',
            showToast,
        );
    } catch (error) {
        console.error('Erreur dans getWidgetDataByCodeService:', error);
        throw error;
    }
};

const getIntranetDashboardSectionService = async (section, showToast = false) => {
    try {
        return await apiCall(
            api.get,
            [`/api/intranet/dashboard/${encodeURIComponent(section)}`],
            'Accueil Intranet chargé',
            'Impossible de charger votre accueil Intranet',
            showToast,
        );
    } catch (error) {
        console.error('Erreur dans getIntranetDashboardSectionService:', error);
        throw error;
    }
};

// ----------------------------------------------
// ------------------- CREATE -------------------
// ----------------------------------------------

// widgets : [{ code, colSpan, rowSpan }] dans l'ordre d'affichage.
const createDashboardLayoutService = async (espace, widgets, showToast = true) => {
    try {
        return await apiCall(
            api.post,
            ['/api/dashboard_layouts', { dashboardCode: 'portail', espace, widgets }, {
                headers: { 'Content-Type': 'application/ld+json' },
            }],
            'Disposition du Portail enregistrée',
            'Erreur lors de l\'enregistrement de la disposition du Portail',
            showToast,
        );
    } catch (error) {
        console.error('Erreur dans createDashboardLayoutService:', error);
        throw error;
    }
};

// Copie la disposition dans tous les autres espaces de la personne (écrase leurs dispositions).
const copierDashboardLayoutService = async (layoutId, showToast = true) => {
    try {
        return await apiCall(
            api.post,
            [`/api/dashboard_layouts/${layoutId}/copier`],
            'Disposition appliquée à vos autres espaces',
            'Erreur lors de l\'application de la disposition à vos autres espaces',
            showToast,
        );
    } catch (error) {
        console.error('Erreur dans copierDashboardLayoutService:', error);
        throw error;
    }
};

// ----------------------------------------------
// ------------------- UPDATE -------------------
// ----------------------------------------------

const updateDashboardLayoutService = async (layoutId, widgets, showToast = true) => {
    try {
        return await apiCall(
            api.patch,
            [`/api/dashboard_layouts/${layoutId}`, { widgets }, {
                headers: { 'Content-Type': 'application/merge-patch+json' },
            }],
            'Disposition du Portail enregistrée',
            'Erreur lors de l\'enregistrement de la disposition du Portail',
            showToast,
        );
    } catch (error) {
        console.error('Erreur dans updateDashboardLayoutService:', error);
        throw error;
    }
};

// ----------------------------------------------
// ------------------- DELETE -------------------
// ----------------------------------------------

// Revient à la disposition par défaut dans cet espace.
const deleteDashboardLayoutService = async (layoutId, showToast = true) => {
    try {
        return await apiCall(
            api.delete,
            [`/api/dashboard_layouts/${layoutId}`],
            'Disposition par défaut rétablie',
            'Erreur lors du retour à la disposition par défaut',
            showToast,
        );
    } catch (error) {
        console.error('Erreur dans deleteDashboardLayoutService:', error);
        throw error;
    }
};

export {
    getIntranetDashboardSectionService,
    getDashboardService,
    getDashboardWidgetDataService,
    getWidgetsCatalogService,
    getWidgetsAvailableService,
    getWidgetDataByCodeService,
    createDashboardLayoutService,
    copierDashboardLayoutService,
    updateDashboardLayoutService,
    deleteDashboardLayoutService,
};
