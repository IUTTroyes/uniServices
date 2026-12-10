import api from '@helpers/axios';
import apiCall from '@helpers/apiCall';

/** Messagerie interne, pour les composants partagés (barre du haut). Le module message a ses propres services. */

// ----------------------------------------------
// ------------------- GET ----------------------
// ----------------------------------------------

/** Nombre de messages non lus : { unreadCount }. */
const getMessagesNonLusService = async (showToast = false) => {
    try {
        return await apiCall(
            api.get,
            ['/api/messages/unread-count'],
            'Compteur récupéré',
            'Erreur lors du comptage des messages non lus',
            showToast
        );
    } catch (error) {
        console.error('Erreur dans getMessagesNonLusService:', error);
        throw error;
    }
};

export { getMessagesNonLusService };
