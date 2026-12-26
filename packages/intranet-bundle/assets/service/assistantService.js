import api from '@helpers/axios';
import apiCall from '@helpers/apiCall';

// ----------------------------------------------
// ------------------- GET ----------------------
// ----------------------------------------------

const getAssistantService = async (showToast = false) => {
  try {
    return await apiCall(
      api.get,
      ['/api/assistant'],
      'État de l’assistant récupéré avec succès',
      'Impossible de joindre l’assistant.',
      showToast,
    );
  } catch (error) {
    console.error('Erreur dans getAssistantService:', error);
    throw error;
  }
};

// ----------------------------------------------
// ------------------- POST ---------------------
// ----------------------------------------------

// Une question n'enregistre rien : pas de toast, l'écran affiche l'erreur dans la conversation.
const envoyerMessageAssistantService = async (messages, showToast = false) => {
  try {
    return await apiCall(
      api.post,
      ['/api/assistant/messages', { messages }, { erreurServeurLocale: true }],
      'Réponse reçue',
      'L’assistant n’a pas pu répondre.',
      showToast,
    );
  } catch (error) {
    console.error('Erreur dans envoyerMessageAssistantService:', error);
    throw error;
  }
};

export { getAssistantService, envoyerMessageAssistantService };
