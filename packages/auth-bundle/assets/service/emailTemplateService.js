import api from '@helpers/axios';
import apiCall from '@helpers/apiCall';

/**
 * Éditeur des e-mails de l'application (super administrateur) : modèles de tous les packages, personnalisables au
 * niveau de l'établissement (departementId null) ou d'un département. Voir docs/EMAIL_SYSTEM.md.
 * Les écrans d'édition affichent un message propre au contexte (niveau, destinataire) : showToast vaut false par défaut,
 * y compris pour les écritures.
 */
const avecDepartement = (departementId) => (departementId ? { params: { departement: departementId } } : {});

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

/** Définitions groupées par application : [{ bundle, items: [{ key, label, personnalisation, … }] }]. */
const getEmailDefinitionsService = async (departementId = null, showToast = false) => {
    const reponse = await appel('getEmailDefinitionsService', api.get, ['/api/email/definitions', avecDepartement(departementId)], 'Définitions récupérées', 'Erreur lors du chargement des e-mails', showToast);
    // La réponse est un tableau : apiCall la normalise en collection.
    return reponse?.member ?? reponse;
};

/** Modèle d'un e-mail au niveau demandé, avec son modèle par défaut (defaultSubject, defaultBodyHtml). */
const getEmailTemplateService = async (key, departementId = null, showToast = false) =>
    appel('getEmailTemplateService', api.get, [`/api/email/templates/${encodeURIComponent(key)}`, avecDepartement(departementId)], 'Modèle récupéré', 'Erreur lors du chargement du modèle', showToast);

const getEmailDepartementsService = async (showToast = false) => {
    const reponse = await appel('getEmailDepartementsService', api.get, ['/api/email/departements'], 'Départements récupérés', 'Erreur lors du chargement des départements', showToast);
    return reponse?.member ?? reponse;
};

/** { reglages: { couleur, expediteur_nom, reply_to, signature, mentions_legales, contact_rgpd }, etablissement, universite, logo } */
const getEmailHabillageService = async (showToast = false) =>
    appel('getEmailHabillageService', api.get, ['/api/email/habillage'], 'Habillage récupéré', "Erreur lors du chargement de l'habillage", showToast);

/** Aperçu avec des valeurs d'exemple : { subject, html }. */
// Écriture technique sans toast par défaut (aperçu, export, contrôle ou marquage automatique).
const previewEmailTemplateService = async ({ emailKey, subject, bodyHtml }, showToast = false) =>
    appel('previewEmailTemplateService', api.post, ['/api/email/apercu', { emailKey, subject, bodyHtml }], 'Aperçu généré', "Erreur lors de la génération de l'aperçu", showToast);

/** Aperçu d'une notification avec des réglages non enregistrés : { html }. */
// Écriture technique sans toast par défaut (aperçu, export, contrôle ou marquage automatique).
const previewEmailHabillageService = async (reglages, showToast = false) =>
    appel('previewEmailHabillageService', api.post, ['/api/email/habillage/apercu', { reglages }], 'Aperçu généré', "Erreur lors de la génération de l'aperçu", showToast);

// ----------------------------------------------
// ------------------- CREATE -------------------
// ----------------------------------------------

/** Enregistre une personnalisation (vérifiée par le serveur : 422 avec un message si le modèle est invalide). */
const saveEmailTemplateService = async ({ emailKey, departementId = null, subject, bodyHtml }, showToast = true) =>
    appel('saveEmailTemplateService', api.post, ['/api/email/templates', { emailKey, departement: departementId, subject, bodyHtml }], 'Modèle enregistré', "Erreur lors de l'enregistrement du modèle", showToast);

/** Envoie l'aperçu à l'administrateur connecté : { envoyeA }. */
const sendTestEmailTemplateService = async ({ emailKey, subject, bodyHtml }, showToast = true) =>
    appel('sendTestEmailTemplateService', api.post, ['/api/email/test', { emailKey, subject, bodyHtml }], 'E-mail de test envoyé', "L'e-mail de test n'a pas pu être envoyé", showToast);

// ----------------------------------------------
// ------------------- UPDATE -------------------
// ----------------------------------------------

const saveEmailHabillageService = async (reglages, showToast = true) =>
    appel('saveEmailHabillageService', api.put, ['/api/email/habillage', reglages], 'Habillage enregistré', "Erreur lors de l'enregistrement de l'habillage", showToast);

// ----------------------------------------------
// ------------------- DELETE -------------------
// ----------------------------------------------

/** Supprime une personnalisation : le niveau supérieur reprend la main. */
const deleteEmailTemplateService = async (id, showToast = true) => {
    await appel('deleteEmailTemplateService', api.delete, [`/api/email/templates/${id}`], 'Modèle réinitialisé', 'Erreur lors de la réinitialisation du modèle', showToast);
};

export {
    getEmailDefinitionsService,
    getEmailTemplateService,
    saveEmailTemplateService,
    deleteEmailTemplateService,
    previewEmailTemplateService,
    sendTestEmailTemplateService,
    getEmailDepartementsService,
    getEmailHabillageService,
    saveEmailHabillageService,
    previewEmailHabillageService
};
