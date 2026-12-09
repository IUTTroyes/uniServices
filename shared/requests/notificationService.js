import api from '@helpers/axios';
import apiCall from '@helpers/apiCall';

/**
 * Notifications de la personne connectée (cloche) et préférences d'e-mail.
 * La cloche reste muette en cas d'échec et l'écran des préférences affiche ses propres messages : showToast vaut false
 * par défaut, y compris pour les écritures.
 */

/** apiCall dans un try/catch qui journalise puis relance. */
const appel = async (nom, methode, args, succes, erreur, showToast) => {
    try {
        return await apiCall(methode, args, succes, erreur, showToast);
    } catch (error) {
        console.error(`Erreur dans ${nom}:`, error);
        throw error;
    }
};

// ----------------------------------------------
// ------------------- GET ----------------------
// ----------------------------------------------

/** { nonLues } */
const getNotificationsCompteurService = async (showToast = false) =>
    appel('getNotificationsCompteurService', api.get, ['/api/notifications/compteur'], 'Compteur récupéré', 'Erreur lors du comptage des notifications', showToast);

/** { notifications, nonLues } */
const getNotificationsService = async (limite = 20, showToast = false) =>
    appel('getNotificationsService', api.get, ['/api/notifications', { params: { limite } }], 'Notifications récupérées', 'Impossible de charger vos notifications.', showToast);

const getNotificationPreferencesService = async (showToast = false) =>
    appel('getNotificationPreferencesService', api.get, ['/api/notifications/preferences'], 'Préférences récupérées', 'Impossible de charger vos préférences.', showToast);

// ----------------------------------------------
// ------------------- UPDATE -------------------
// ----------------------------------------------

/** { nonLues } */
// Écriture technique sans toast par défaut (aperçu, export, contrôle ou marquage automatique).
const marquerNotificationLueService = async (uuid, showToast = false) =>
    appel('marquerNotificationLueService', api.post, [`/api/notifications/${uuid}/lue`], 'Notification lue', 'Erreur lors du marquage de la notification', showToast);

// Écriture technique sans toast par défaut (aperçu, export, contrôle ou marquage automatique).
const marquerNotificationsLuesService = async (showToast = false) =>
    appel('marquerNotificationsLuesService', api.post, ['/api/notifications/lues'], 'Notifications lues', 'Erreur lors du marquage des notifications', showToast);

/** Changement partiel des préférences ; renvoie l'état complet. */
const updateNotificationPreferencesService = async (changement, showToast = true) =>
    appel('updateNotificationPreferencesService', api.put, ['/api/notifications/preferences', changement], 'Préférences enregistrées', 'Enregistrement impossible', showToast);

export {
    getNotificationsCompteurService,
    getNotificationsService,
    getNotificationPreferencesService,
    marquerNotificationLueService,
    marquerNotificationsLuesService,
    updateNotificationPreferencesService,
};
