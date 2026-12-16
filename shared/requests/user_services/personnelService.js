import api from '@helpers/axios';
import apiCall from '@helpers/apiCall';

const getPersonnelsService = async (params, scope = '', showToast = false) => {
    try {
        const apiParams = {...params};

        // formater les filters
        if (apiParams.filters) {
            if (apiParams.filters.nom) {
                apiParams['nom'] = apiParams.filters.nom.value;
            }
            if (apiParams.filters.prenom) {
                apiParams['prenom'] = apiParams.filters.prenom.value;
            }
            if (apiParams.filters.statut) {
                apiParams['statut'] = apiParams.filters.statut.value?.value;
            }
            if (apiParams.filters.numeroHarpege) {
                apiParams['numeroHarpege'] = apiParams.filters.numeroHarpege.value;
            }
            if (apiParams.filters.mailUniv) {
                apiParams['mailUniv'] = apiParams.filters.mailUniv.value;
            }
            if (apiParams.filters.username) {
                apiParams['username'] = apiParams.filters.username.value;
            }
            if (apiParams.filters.departement?.value != null) {
                apiParams['departement'] = apiParams.filters.departement.value;
            }
        }

        if (Array.isArray(apiParams.sort) && apiParams.sort.length > 0) {
            apiParams.order = apiParams.sort.reduce((acc, sortItem) => {
                if (!sortItem?.field || !sortItem?.order) return acc;

                acc[sortItem.field] = sortItem.order > 0 ? 'asc' : 'desc';
                return acc;
            }, {});
        }

        delete apiParams.filters;
        delete apiParams.sort;

        const response = await apiCall(
            api.get,
            [`/api${scope}/personnels`, {params: apiParams}],
            'Personnels récupérés avec succès',
            'Erreur lors de la récupération des personnels',
            showToast
        );
        return response.member;
    } catch (error) {
        console.error('Erreur dans getPersonnelsDepartementService:', error);
        throw error;
    }
};

const getPersonnelService = async (id, scope = '', showToast = false) => {
    try {
        return await apiCall(
            api.get,
            [`/api${scope}/personnels/${id}`],
            'Personnel récupéré avec succès',
            'Erreur lors de la récupération du personnel',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans getPersonnelService:', error);
        throw error;
    }
};

/** Recherche d'un personnel dans le LDAP par code RH : { nom, prenom, login, mail }. 404 si absent, 409 si déjà créé. */
const getPersonnelLdapService = async (codeRh, showToast = false) => {
    try {
        return await apiCall(
            api.get,
            [`/api/ldap/personnel/${encodeURIComponent(codeRh)}`],
            'Personnel trouvé dans le LDAP',
            'Erreur lors de la recherche dans le LDAP',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans getPersonnelLdapService:', error);
        throw error;
    }
};

// ----------------------------------------------
// ------------------- CREATE -------------------
// ----------------------------------------------

const createPersonnelService = async (data, showToast = true) => {
    try {
        return await apiCall(
            api.post,
            ['/api/personnels', data, { headers: { 'Content-Type': 'application/ld+json' } }],
            'Personnel créé avec succès',
            'Impossible de créer le personnel.',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans createPersonnelService:', error);
        throw error;
    }
};

// ----------------------------------------------
// ------------------- UPDATE -------------------
// ----------------------------------------------

const updatePersonnelService = async (id, data, showToast = true) => {
    try {
        return await apiCall(
            api.patch,
            [`/api/personnels/${id}`, data, { headers: { 'Content-Type': 'application/merge-patch+json' } }],
            'Personnel mis à jour avec succès',
            'Impossible de mettre à jour le personnel.',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans updatePersonnelService:', error);
        throw error;
    }
};

export { getPersonnelsService, getPersonnelService, getPersonnelLdapService, createPersonnelService, updatePersonnelService };


