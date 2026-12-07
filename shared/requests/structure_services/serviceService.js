import api from '@helpers/axios';
import apiCall from '@helpers/apiCall';

// ----------------------------------------------
// ------------------- GET ----------------------
// ----------------------------------------------
const getServicesService =async (params,scope='',showToast=false)=>{
    try{
        const response =await apiCall(
            api.get,
            [`/api${scope}/structure_services`,{ params }],
            'Services récupérés avec succès !',
            'Erreur lors de la récupération des services',
            showToast
        );
        return response.member;
    }
    catch (error){
        console.error('Erreur dans getServicesService',error);
        throw error;
    }
}

// ----------------------------------------------
// ------------------- CREATE -------------------
// (super administrateur ; `etablissement` : IRI /api/etablissements/{id})
// ----------------------------------------------
const createServiceService = async (data, showToast = true) => {
    try {
        return await apiCall(
            api.post,
            ['/api/structure_services', data, { headers: { 'Content-Type': 'application/ld+json' } }],
            'Service créé avec succès',
            'Erreur lors de la création du service',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans createServiceService:', error);
        throw error;
    }
}

// ----------------------------------------------
// ------------------- UPDATE -------------------
// ----------------------------------------------
const updateServiceService = async (serviceId, data, showToast = true) => {
    try {
        return await apiCall(
            api.patch,
            [`/api/structure_services/${serviceId}`, data, { headers: { 'Content-Type': 'application/merge-patch+json' } }],
            'Service mis à jour avec succès',
            'Erreur lors de la mise à jour du service',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans updateServiceService:', error);
        throw error;
    }
}

// ----------------------------------------------
// ------------------- DELETE -------------------
// (refusée tant que le service est utilisé : le désactiver)
// ----------------------------------------------
const deleteServiceService = async (serviceId, showToast = true) => {
    try {
        return await apiCall(
            api.delete,
            [`/api/structure_services/${serviceId}`],
            'Service supprimé avec succès',
            'Erreur lors de la suppression du service',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans deleteServiceService:', error);
        throw error;
    }
}

export { getServicesService, createServiceService, updateServiceService, deleteServiceService };

