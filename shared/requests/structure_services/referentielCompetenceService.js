import api from '@helpers/axios';
import apiCall from '@helpers/apiCall';

const getReferentielCompetencesComplet =  (async (referentielId, showToast = false) => {
  try {
    const response = await apiCall(
      api.get,
      [`/api/apc_competences-referentiel?referentiel=${referentielId}`],
      'Référentiel de compétencess du diplôme récupéré avec succès',
      'Erreur lors de la récupération du référentiel de compétences',
      showToast
    );
    return await response.member;
  } catch (error) {
    console.error('Erreur dans getReferentielCompetencesComplet:', error);
    throw error;
  }
})

const getReferentiels = async (departementId, showToast = false) => {
  try {
    const params = {};
    if (Array.isArray(departementId)) {
      params['departement'] = departementId;
    } else if (departementId) {
      params['departement'] = departementId;
    }

    const response = await apiCall(
      api.get,
      ['/api/apc_referentiels', { params }],
      'Référentiels de compétences récupérés avec succès',
      'Erreur lors de la récupération des référentiels de compétences',
      showToast
    );
    return await response.member;
  } catch (error) {
    console.error('Erreur dans getReferentiels:', error);
    throw error;
  }
};

// ----------------------------------------------
// ------------------- CREATE -------------------
// ----------------------------------------------

/** `data` : libelle, anneePublication, description, departement (IRI). */
const createReferentielCompetenceService = async (data, showToast = true) => {
  try {
    return await apiCall(
      api.post,
      ['/api/apc_referentiels', data, { headers: { 'Content-Type': 'application/ld+json' } }],
      'Le référentiel a été créé avec succès.',
      'Impossible de créer le référentiel.',
      showToast
    );
  } catch (error) {
    console.error('Erreur dans createReferentielCompetenceService:', error);
    throw error;
  }
};

export { getReferentielCompetencesComplet, getReferentiels, createReferentielCompetenceService };
