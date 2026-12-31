import api from '@helpers/axios';
import apiCall from '@helpers/apiCall';

const URL = '/api/preference_affichage/moi';

// ----------------------------------------------
// ------------------- GET ----------------------
// ----------------------------------------------

/** Réglages de la personne connectée ; `enregistre` est faux tant qu'elle n'a rien enregistré. */
const getPreferenceAffichageService = async (showToast = false) => {
  try {
    return await apiCall(api.get, [URL], 'Préférences récupérées', 'Impossible de lire vos préférences d’affichage.', showToast);
  } catch (error) {
    console.error('Erreur dans getPreferenceAffichageService:', error);
    throw error;
  }
};

// ----------------------------------------------
// ------------------ UPDATE --------------------
// ----------------------------------------------

/** Pas de toast par défaut : chaque réglage s'applique aussitôt, le panneau signale un échec d'enregistrement. */
const updatePreferenceAffichageService = async (reglages, showToast = false) => {
  try {
    return await apiCall(api.patch, [URL, reglages, { headers: { 'Content-Type': 'application/merge-patch+json' } }], 'Préférences enregistrées', 'Impossible d’enregistrer vos préférences d’affichage.', showToast);
  } catch (error) {
    console.error('Erreur dans updatePreferenceAffichageService:', error);
    throw error;
  }
};

export { getPreferenceAffichageService, updatePreferenceAffichageService };
