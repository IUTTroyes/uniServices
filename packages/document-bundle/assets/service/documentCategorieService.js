import api from '@helpers/axios';
import apiCall from '@helpers/apiCall';

const headers = (contentType) => ({ Accept: 'application/ld+json', ...(contentType ? { 'Content-Type': contentType } : {}) });

// ----------------------------------------------
// ------------------- GET ----------------------
// ----------------------------------------------

/** Toutes les catégories du périmètre (établissement courant et partages d'instance), sans pagination. */
export const getCategoriesGestionService = async (showToast = false) => {
  try {
    const reponse = await apiCall(api.get, ['/api/document_categories', { params: { pagination: false }, headers: headers() }], 'Catégories récupérées', 'Impossible de charger les catégories', showToast);
    return reponse.member ?? [];
  } catch (error) {
    console.error('Erreur dans getCategoriesGestionService:', error);
    throw error;
  }
};

// ----------------------------------------------
// ------------------- CREATE -------------------
// ----------------------------------------------

export const createCategorieService = async (data, showToast = true) => {
  try {
    return await apiCall(api.post, ['/api/document_categories', data, { headers: headers('application/ld+json') }], 'Catégorie créée', 'Impossible de créer la catégorie', showToast);
  } catch (error) {
    console.error('Erreur dans createCategorieService:', error);
    throw error;
  }
};

// ----------------------------------------------
// ------------------- UPDATE -------------------
// ----------------------------------------------

export const updateCategorieService = async (id, data, showToast = true) => {
  try {
    return await apiCall(api.patch, [`/api/document_categories/${id}`, data, { headers: headers('application/merge-patch+json') }], 'Catégorie modifiée', 'Impossible de modifier la catégorie', showToast);
  } catch (error) {
    console.error('Erreur dans updateCategorieService:', error);
    throw error;
  }
};

// ----------------------------------------------
// ------------------- DELETE -------------------
// ----------------------------------------------

export const deleteCategorieService = async (id, showToast = true) => {
  try {
    await apiCall(api.delete, [`/api/document_categories/${id}`, { headers: headers() }], 'Catégorie supprimée', 'Impossible de supprimer la catégorie', showToast);
  } catch (error) {
    console.error('Erreur dans deleteCategorieService:', error);
    throw error;
  }
};
