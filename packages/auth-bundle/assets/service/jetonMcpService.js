import api from '@helpers/axios';
import apiCall from '@helpers/apiCall';

/** Jetons personnels du serveur MCP. */

// L'écran affiche lui-même l'erreur : pas de redirection vers /500, qui ferait perdre un jeton affiché une seule fois.
const ERREUR_LOCALE = { erreurServeurLocale: true };
const JSON_LD = { headers: { 'Content-Type': 'application/ld+json' } };

// ----------------------------------------------
// ------------------- GET ----------------------
// ----------------------------------------------

/** Activation et adresse du serveur MCP : { actif, adresse }. */
const getEtatMcpService = async (showToast = false) => {
    try {
        const { mcp } = await apiCall(api.get, ['/api/assistant', ERREUR_LOCALE], 'État du serveur MCP récupéré', 'Impossible de lire l’état du serveur MCP.', showToast);
        return mcp;
    } catch (error) {
        console.error('Erreur dans getEtatMcpService:', error);
        throw error;
    }
};

const getJetonsMcpService = async (showToast = false) => {
    try {
        return (await apiCall(api.get, ['/api/jetons_mcp', ERREUR_LOCALE], 'Jetons récupérés', 'Impossible de charger vos jetons.', showToast)).member;
    } catch (error) {
        console.error('Erreur dans getJetonsMcpService:', error);
        throw error;
    }
};

// ----------------------------------------------
// ------------------- CREATE -------------------
// ----------------------------------------------

/** La réponse est la seule à contenir la valeur du jeton. */
const createJetonMcpService = async (data, showToast = true) => {
    try {
        return await apiCall(api.post, ['/api/jetons_mcp', data, JSON_LD], 'Jeton créé.', 'Le jeton n’a pas pu être créé.', showToast);
    } catch (error) {
        console.error('Erreur dans createJetonMcpService:', error);
        throw error;
    }
};

// ----------------------------------------------
// ------------------- DELETE -------------------
// ----------------------------------------------

const deleteJetonMcpService = async (id, showToast = true) => {
    try {
        await apiCall(api.delete, [`/api/jetons_mcp/${id}`, ERREUR_LOCALE], 'Jeton révoqué.', 'Le jeton n’a pas pu être révoqué.', showToast);
    } catch (error) {
        console.error('Erreur dans deleteJetonMcpService:', error);
        throw error;
    }
};

/** Compte compromis : révoque tous les jetons d'une personne (super administrateur). */
const deleteJetonsMcpPersonnelService = async (personnelId, showToast = true) => {
    try {
        await apiCall(api.delete, [`/api/personnels/${personnelId}/jetons_mcp`, ERREUR_LOCALE], 'Les jetons MCP de cette personne sont révoqués.', 'Les jetons MCP n’ont pas pu être révoqués.', showToast);
    } catch (error) {
        console.error('Erreur dans deleteJetonsMcpPersonnelService:', error);
        throw error;
    }
};

export { getEtatMcpService, getJetonsMcpService, createJetonMcpService, deleteJetonMcpService, deleteJetonsMcpPersonnelService };
