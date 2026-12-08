import api from '@helpers/axios';
import apiCall from '@helpers/apiCall';

/**
 * Administration de l'installation (super administrateur) : vue d'ensemble des établissements, configuration
 * commune, recherche de personnels et habilitations. Les écritures sur un établissement passent par etablissementService.
 */

// ----------------------------------------------
// ------------------- GET ----------------------
// ----------------------------------------------

/** Établissements, catalogues des modules et des intégrations, configuration commune et structures. */
const getOrganisationAdministrationService = async (showToast = false) => {
    try {
        return await apiCall(
            api.get,
            ['/api/organisation/administration'],
            'Configuration récupérée avec succès',
            'Erreur lors de la récupération de la configuration des établissements',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans getOrganisationAdministrationService:', error);
        throw error;
    }
}

/** Établissements accessibles à la navigation : { etablissements, courant, globaux }. */
const getContexteOrganisationService = async (showToast = false) => {
    try {
        return await apiCall(
            api.get,
            ['/api/organisation/contexte'],
            'Établissements récupérés',
            'Impossible de charger les établissements.',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans getContexteOrganisationService:', error);
        throw error;
    }
}

/** Catalogue des permissions, regroupé par module : { module: [permissions…] }. */
const getPermissionsParModuleService = async (showToast = false) => {
    try {
        const response = await apiCall(
            api.get,
            ['/api/security/permissions'],
            'Permissions récupérées avec succès',
            'Erreur lors de la récupération du catalogue des permissions',
            showToast
        );
        return response ?? {};
    } catch (error) {
        console.error('Erreur dans getPermissionsParModuleService:', error);
        throw error;
    }
}

/** Catalogue des permissions, regroupé par module : renvoyé à plat. */
const getPermissionsCatalogueService = async (showToast = false) => {
    try {
        const response = await apiCall(
            api.get,
            ['/api/security/permissions'],
            'Permissions récupérées avec succès',
            'Erreur lors de la récupération du catalogue des permissions',
            showToast
        );
        return Object.values(response ?? {}).flat();
    } catch (error) {
        console.error('Erreur dans getPermissionsCatalogueService:', error);
        throw error;
    }
}

const searchOrganisationPersonnelsService = async (recherche, showToast = false) => {
    try {
        const response = await apiCall(
            api.get,
            ['/api/organisation/personnels', { params: { recherche } }],
            'Personnels récupérés avec succès',
            'Erreur lors de la recherche de personnels',
            showToast
        );
        return response.member;
    } catch (error) {
        console.error('Erreur dans searchOrganisationPersonnelsService:', error);
        throw error;
    }
}

/** Rattachements et habilitations d'un personnel, à chaque niveau (instance, établissement, service, département). */
const getHabilitationsPersonnelService = async (personnelId, showToast = false) => {
    try {
        const response = await apiCall(
            api.get,
            [`/api/organisation/personnels/${personnelId}/habilitations`],
            'Habilitations récupérées avec succès',
            'Erreur lors de la récupération des habilitations',
            showToast
        );
        return response.member;
    } catch (error) {
        console.error('Erreur dans getHabilitationsPersonnelService:', error);
        throw error;
    }
}

// ----------------------------------------------
// ------------------- UPDATE -------------------
// ----------------------------------------------

/** Configuration commune : chaque clé envoyée (settings, bundles) remplace la précédente. */
const updateConfigurationCommuneService = async (data, showToast = true) => {
    try {
        return await apiCall(
            api.put,
            ['/api/organisation/instance', data],
            'Configuration enregistrée avec succès',
            'Erreur lors de l\'enregistrement de la configuration commune',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans updateConfigurationCommuneService:', error);
        throw error;
    }
}

const updateHabilitationsPersonnelService = async (personnelId, data, showToast = true) => {
    try {
        return await apiCall(
            api.put,
            [`/api/organisation/personnels/${personnelId}/habilitations`, data],
            'Rattachement et habilitations enregistrés',
            'Erreur lors de l\'enregistrement des habilitations',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans updateHabilitationsPersonnelService:', error);
        throw error;
    }
}

// ----------------------------------------------
// ------------------- DELETE -------------------
// ----------------------------------------------

/** `perimetre` : { etablissement, service?, departement? }. */
const deleteHabilitationPersonnelService = async (personnelId, perimetre, showToast = true) => {
    try {
        return await apiCall(
            api.delete,
            [`/api/organisation/personnels/${personnelId}/habilitations`, { params: perimetre }],
            'Rattachement ou affectation supprimé',
            'Erreur lors de la suppression du rattachement',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans deleteHabilitationPersonnelService:', error);
        throw error;
    }
}

export {
    getContexteOrganisationService,
    getOrganisationAdministrationService,
    getPermissionsCatalogueService,
    getPermissionsParModuleService,
    searchOrganisationPersonnelsService,
    getHabilitationsPersonnelService,
    updateConfigurationCommuneService,
    updateHabilitationsPersonnelService,
    deleteHabilitationPersonnelService,
};
