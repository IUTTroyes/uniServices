import api from '@helpers/axios';
import apiCall from '@helpers/apiCall';

/** Appel commun : apiCall dans un try/catch qui journalise puis relance. */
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

/** Boîte de réception : { messages, unreadCount, total }. */
export const getInboxService = async (params = {}, showToast = false) =>
  appel('getInboxService', api.get, ['/api/messages', { params }], 'Messages récupérés', 'Erreur lors du chargement des messages', showToast);

/** Nombre de messages non lus : { unreadCount }. */
export const getUnreadCountService = async (showToast = false) =>
  appel('getUnreadCountService', api.get, ['/api/messages/unread-count'], 'Compteur récupéré', 'Erreur lors du comptage des messages non lus', showToast);

export const getMessageService = async (id, showToast = false) =>
  appel('getMessageService', api.get, [`/api/messages/${id}`], 'Message récupéré', 'Erreur lors de la lecture du message', showToast);

/** Messages envoyés : { messages, total }. */
export const getSentMessagesService = async (params = {}, showToast = false) =>
  appel('getSentMessagesService', api.get, ['/api/messages/sent', { params }], 'Messages envoyés récupérés', 'Erreur lors du chargement des messages envoyés', showToast);

export const getSentMessageStatsService = async (id, showToast = false) =>
  appel('getSentMessageStatsService', api.get, [`/api/messages/sent/${id}/stats`], 'Statistiques récupérées', 'Erreur lors du chargement des statistiques', showToast);

/** Destinataires possibles (département, semestres, groupes, étudiants, enseignants, personnels). */
export const getMessageTargetsService = async (anneeUniversitaire = null, showToast = false) => {
  const args = anneeUniversitaire === null
    ? ['/api/messages/targets']
    : ['/api/messages/targets', { params: { anneeUniversitaire } }];
  return appel('getMessageTargetsService', api.get, args, 'Destinataires récupérés', 'Impossible de charger la liste des destinataires', showToast);
};

/** URL de téléchargement d'une pièce jointe (lien direct, pas de requête). */
export const getPieceJointeUrl = (messageId, pjId) => `/api/messages/${messageId}/pieces-jointes/${pjId}`;

// ----------------------------------------------
// ------------------- CREATE -------------------
// ----------------------------------------------

export const sendMessageService = async (payload, showToast = true) => {
  const args = payload instanceof FormData
    ? ['/api/messages', payload, { headers: { 'Content-Type': 'multipart/form-data' } }]
    : ['/api/messages', payload];
  return appel('sendMessageService', api.post, args, 'Message envoyé', "Erreur lors de l'envoi du message", showToast);
};

// ----------------------------------------------
// ------------------- UPDATE -------------------
// ----------------------------------------------

// Écriture technique sans toast par défaut (aperçu, export, contrôle ou marquage automatique).
export const toggleReadMessageService = async (id, isLu, showToast = false) =>
  appel('toggleReadMessageService', api.patch, [`/api/messages/${id}/read`, { isLu }], isLu ? 'Message marqué comme lu' : 'Message marqué comme non lu', 'Erreur lors du changement de statut', showToast);

export const markAllMessagesAsReadService = async (showToast = true) =>
  appel('markAllMessagesAsReadService', api.patch, ['/api/messages/read-all'], 'Tous les messages sont marqués comme lus', 'Erreur lors du marquage des messages', showToast);

export const toggleArchiveMessageService = async (id, isArchive, showToast = true) =>
  appel('toggleArchiveMessageService', api.patch, [`/api/messages/${id}/archive`, { isArchive }], isArchive ? 'Message archivé' : 'Message désarchivé', "Erreur lors de l'archivage", showToast);
