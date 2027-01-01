import api from '@helpers/axios';
import apiCall from '@helpers/apiCall';

/** Appels à l'API du package Finances (aucun appel direct dans les vues). */

const MERGE_PATCH = { headers: { 'Content-Type': 'application/merge-patch+json' } };
const JSON_LD = { headers: { 'Content-Type': 'application/ld+json' } };

/** Éléments d'une collection, quel que soit le format de réponse (tableau JSON, JSON-LD, Hydra). */
export const elements = (data) => (Array.isArray(data) ? data : (data?.member || data?.['hydra:member'] || []));

const PAR_PAGE = 100;
const PAGES_MAX = 50;
const MULTIPART = { headers: { 'Content-Type': 'multipart/form-data' } };

/** Appel commun : apiCall dans un try/catch qui journalise puis relance. */
async function appel(nom, methode, args, succes, erreur, showToast) {
    try {
        return await apiCall(methode, args, succes, erreur, showToast);
    } catch (error) {
        console.error(`Erreur dans ${nom}:`, error);
        throw error;
    }
}

/** Tous les éléments d'une collection paginée, dans la limite de PAGES_MAX pages. */
async function toutesLesPages(nom, url, params, erreur, showToast) {
    const liste = [];
    for (let page = 1; page <= PAGES_MAX; page++) {
        const reponse = await appel(nom, api.get, [url, { params: { ...params, page, itemsPerPage: PAR_PAGE } }], 'Liste récupérée', erreur, showToast);
        const lot = reponse.member;
        liste.push(...lot);
        const total = reponse.raw?.totalItems ?? reponse.raw?.['hydra:totalItems'];
        if (lot.length < PAR_PAGE || (typeof total === 'number' && liste.length >= total)) break;
    }
    return liste;
}

// ----------------------------------------------
// ------------------- GET ----------------------
// ----------------------------------------------

// La liste des demandes est paginée par CustomDataTable (mode serveur) sur /api/finance_bon_commandes.

/**
 * Indicateurs du tableau de bord (total, montant engagé, en instruction, service fait à constater, départements)
 * sur les demandes visibles qui répondent aux critères du tableau (recherche, périmètre, filtres de colonne).
 */
export async function getFinanceIndicateursService(criteres = {}, showToast = false) {
    return appel('getFinanceIndicateursService', api.get, ['/api/finance_bon_commandes/indicateurs', { params: criteres }], 'Indicateurs récupérés', 'Erreur lors du calcul des indicateurs', showToast);
}

/** Détail d'une demande, avec `droits` (actions possibles, champs modifiables) calculés par le serveur. */
export async function getFinanceBonCommandeDetailService(id, showToast = false) {
    return appel('getFinanceBonCommandeDetailService', api.get, [`/api/finance_bon_commandes/${id}`], 'Demande récupérée', 'Erreur lors du chargement de la demande', showToast);
}

/** Bon de livraison sous forme de Blob (PDF). */
export async function getBonLivraisonBlobService(receptionId, documentId, showToast = false) {
    const data = await appel('getBonLivraisonBlobService', api.get, [`/api/finance_receptions/${receptionId}/bons-livraison/${documentId}`, { responseType: 'blob' }], 'Bon de livraison récupéré', 'Bon de livraison indisponible', showToast);
    return new Blob([data], { type: 'application/pdf' });
}

/** Fournisseurs du référentiel dont la raison sociale contient `recherche` (20 au plus). */
export async function searchFinanceFournisseursService(recherche = '', showToast = false) {
    const reponse = await appel('searchFinanceFournisseursService', api.get, ['/api/finance_fournisseurs', { params: { nomFournisseur: recherche, itemsPerPage: 20 } }], 'Fournisseurs récupérés', 'Erreur lors de la recherche des fournisseurs', showToast);
    return reponse.member;
}

/** Page du référentiel des fournisseurs : { member, totalItems }. */
export async function getFinanceFournisseursService(params = {}, showToast = false) {
    return appel('getFinanceFournisseursService', api.get, ['/api/finance_fournisseurs', { params }], 'Fournisseurs récupérés', 'Erreur lors du chargement des fournisseurs', showToast);
}

/** Agrégats de la page d'analyse (critères : annee, departement). */
export async function getFinanceAnalyseService(params = {}, showToast = false) {
    return appel('getFinanceAnalyseService', api.get, ['/api/finance_bon_commandes/analyse', { params }], 'Analyse récupérée', 'Erreur lors du chargement de l\'analyse', showToast);
}

/** Enveloppes et consommation de l'année : { annee, gerable, lignes }. */
export async function getFinanceBudgetsService(params = {}, showToast = false) {
    return appel('getFinanceBudgetsService', api.get, ['/api/finance/budgets', { params }], 'Budgets récupérés', 'Erreur lors du chargement des budgets', showToast);
}

/** Événements notifiés par le package et leur activation. */
export async function getFinanceNotificationsService(showToast = false) {
    // apiCall normalise une liste en { member } : on rend le tableau.
    return elements(await appel('getFinanceNotificationsService', api.get, ['/api/finance/notifications'], 'Notifications récupérées', 'Erreur lors du chargement des notifications', showToast));
}

/** Taux de TVA du référentiel (actifs et inactifs, triés). */
/** Droits hors demande (gestion des taux de TVA). */
export async function getFinanceDroitsService(showToast = false) {
    return appel('getFinanceDroitsService', api.get, ['/api/finance/droits'], 'Droits récupérés', 'Impossible de vérifier vos droits', showToast);
}

export async function getFinanceTauxTvaService(showToast = false) {
    return toutesLesPages('getFinanceTauxTvaService', '/api/finance_taux_tvas', {}, 'Erreur lors du chargement des taux de TVA', showToast);
}

/** PDF du formulaire (étape 1 à 5) sous forme de Blob. */
export async function getFinancePdfBlobService(id, step = 5, showToast = false) {
    const data = await appel('getFinancePdfBlobService', api.get, [`/api/finance_bon_commandes/${id}/pdf`, { params: { step }, responseType: 'blob' }], 'PDF généré', 'Le document PDF n\'a pas pu être généré.', showToast);
    return new Blob([data], { type: 'application/pdf' });
}

/** PDF signé déposé, sous forme de Blob. */
export async function getFinanceSignedPdfBlobService(id, showToast = false) {
    const data = await appel('getFinanceSignedPdfBlobService', api.get, [`/api/finance_bon_commandes/${id}/download-signed-pdf`, { responseType: 'blob' }], 'Document récupéré', 'Document indisponible', showToast);
    return new Blob([data], { type: 'application/pdf' });
}

/**
 * Export Excel (HtmlToSpreadsheet) des demandes `ids`, dans cet ordre : le serveur n'exporte que celles que l'on peut voir.
 * Renvoie le Blob et le nom de fichier annoncé par le serveur.
 */
// Écriture technique sans toast par défaut (aperçu, export, contrôle ou marquage automatique).
/** Export xlsx de toutes les demandes qui répondent aux critères du tableau ({ ...criteres, order: { champ: 'asc' } }). */
export async function exportFinanceBonsCommandeExcelService(criteres, showToast = false) {
    // La réponse entière est nécessaire pour lire l'en-tête Content-Disposition.
    const avecEntetes = (...args) => api.post(...args).then(response => ({ status: response.status, data: response }));
    const response = await appel('exportFinanceBonsCommandeExcelService', avecEntetes, ['/api/finance_bon_commandes/export-excel', { criteres }, { responseType: 'blob' }], 'Export généré', 'Export impossible', showToast);
    const entete = response.headers?.['content-disposition'] || '';
    const trouve = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(entete);
    return {
        blob: new Blob([response.data], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' }),
        nom: trouve ? decodeURIComponent(trouve[1]) : 'demandes_achat.xlsx',
    };
}

/** Services de l'établissement (liste courte : id, libelle), triés par libellé. */
export async function getStructureServicesService(showToast = false) {
    const reponse = await appel('getStructureServicesService', api.get, ['/api/mini/structure_services', { params: { pagination: false } }], 'Services récupérés', 'Erreur lors du chargement des services', showToast);
    return reponse.member.slice().sort((a, b) => (a.libelle || '').localeCompare(b.libelle || '', 'fr'));
}

// ----------------------------------------------
// ------------------- CREATE -------------------
// ----------------------------------------------

export async function createFinanceBonCommandeService(payload, showToast = true) {
    return appel('createFinanceBonCommandeService', api.post, ['/api/finance_bon_commandes', payload, JSON_LD], 'Demande créée', 'Création impossible', showToast);
}

/**
 * Action du circuit (soumettre, avis_favorable, verifier…) ; `donnees` : commentaire, date, réception…
 * Toast désactivé par défaut : l'écran affiche le nouveau statut renvoyé par le serveur.
 */
export async function transitionFinanceBonCommandeService(id, action, donnees = {}, showToast = true) {
    const url = `/api/finance_bon_commandes/${id}/transitions/${action}`;
    let args = [url, donnees];
    // Constatation du service fait : formulaire multipart avec les bons de livraison (PDF).
    if (Array.isArray(donnees.bonsLivraison)) {
        const { bonsLivraison, ...champs } = donnees;
        const formulaire = new FormData();
        Object.entries(champs).forEach(([cle, valeur]) => {
            if (valeur !== null && valeur !== undefined) formulaire.append(cle, typeof valeur === 'boolean' ? (valeur ? '1' : '0') : String(valeur));
        });
        bonsLivraison.forEach(f => formulaire.append('bonsLivraison[]', f));
        args = [url, formulaire, MULTIPART];
    }
    return appel('transitionFinanceBonCommandeService', api.post, args, 'Action enregistrée', 'Action impossible', showToast);
}

/** Ajoute un ou plusieurs bons de livraison (PDF) à une réception non visée. */
export async function ajouterBonsLivraisonService(receptionId, fichiers, showToast = true) {
    const formulaire = new FormData();
    fichiers.forEach(f => formulaire.append('fichiers[]', f));
    return appel('ajouterBonsLivraisonService', api.post, [`/api/finance_receptions/${receptionId}/bons-livraison`, formulaire, MULTIPART], fichiers.length > 1 ? 'Bons de livraison ajoutés' : 'Bon de livraison ajouté', 'Dépôt impossible', showToast);
}

/** Visa du service financier sur une réception ; renvoie { certifie, statut, statutLibelle }. Toast laissé à l'écran (résultat variable). */
export async function viserReceptionService(receptionId, numerosMigo, showToast = true) {
    return appel('viserReceptionService', api.post, [`/api/finance_receptions/${receptionId}/viser`, { numerosMigo }], 'Réception visée', 'Visa impossible', showToast);
}

export async function createFinanceFournisseurService(payload, showToast = true) {
    return appel('createFinanceFournisseurService', api.post, ['/api/finance_fournisseurs', payload, JSON_LD], 'Fournisseur ajouté', 'Ajout impossible', showToast);
}

export async function createFinanceBudgetService(payload, showToast = true) {
    return appel('createFinanceBudgetService', api.post, ['/api/finance_budgets', payload, JSON_LD], 'Enveloppe enregistrée', 'Enregistrement impossible', showToast);
}

export async function createFinanceTauxTvaService(payload, showToast = true) {
    return appel('createFinanceTauxTvaService', api.post, ['/api/finance_taux_tvas', payload, JSON_LD], 'Taux enregistré', 'Enregistrement impossible', showToast);
}

/** Téléversement du PDF signé d'une demande. Toast laissé à l'écran (décision ou dépôt). */
export async function uploadFinanceSignedPdfService(id, formData, showToast = true) {
    return appel('uploadFinanceSignedPdfService', api.post, [`/api/finance_bon_commandes/${id}/upload-signed-pdf`, formData, MULTIPART], 'Document déposé', 'Dépôt impossible', showToast);
}

// ----------------------------------------------
// ------------------- UPDATE -------------------
// ----------------------------------------------

export async function updateFinanceBonCommandeService(id, payload, showToast = true) {
    return appel('updateFinanceBonCommandeService', api.patch, [`/api/finance_bon_commandes/${id}`, payload, MERGE_PATCH], 'Modifications enregistrées', 'Enregistrement impossible', showToast);
}

export async function updateFinanceReceptionService(id, payload, showToast = true) {
    return appel('updateFinanceReceptionService', api.patch, [`/api/finance_receptions/${id}`, payload, MERGE_PATCH], 'Réception enregistrée', 'Enregistrement impossible', showToast);
}

export async function updateFinanceFournisseurService(id, payload, showToast = true) {
    return appel('updateFinanceFournisseurService', api.patch, [`/api/finance_fournisseurs/${id}`, payload, MERGE_PATCH], 'Fournisseur enregistré', 'Modification impossible', showToast);
}

export async function updateFinanceBudgetService(id, payload, showToast = true) {
    return appel('updateFinanceBudgetService', api.patch, [`/api/finance_budgets/${id}`, payload, MERGE_PATCH], 'Enveloppe enregistrée', 'Modification impossible', showToast);
}

export async function updateFinanceNotificationService(type, actif, showToast = true) {
    return appel('updateFinanceNotificationService', api.patch, [`/api/finance/notifications/${type}`, { actif }, MERGE_PATCH], actif ? 'Notification activée' : 'Notification coupée', 'Modification impossible', showToast);
}

export async function updateFinanceTauxTvaService(id, payload, showToast = true) {
    return appel('updateFinanceTauxTvaService', api.patch, [`/api/finance_taux_tvas/${id}`, payload, MERGE_PATCH], 'Taux enregistré', 'Modification impossible', showToast);
}

// ----------------------------------------------
// ------------------- DELETE -------------------
// ----------------------------------------------

export async function deleteFinanceBonCommandeService(id, showToast = true) {
    return appel('deleteFinanceBonCommandeService', api.delete, [`/api/finance_bon_commandes/${id}`], 'Demande supprimée', 'Suppression impossible', showToast);
}

export async function supprimerBonLivraisonService(receptionId, documentId, showToast = true) {
    return appel('supprimerBonLivraisonService', api.delete, [`/api/finance_receptions/${receptionId}/bons-livraison/${documentId}`], 'Bon de livraison retiré', 'Retrait impossible', showToast);
}

export async function deleteFinanceFournisseurService(id, showToast = true) {
    return appel('deleteFinanceFournisseurService', api.delete, [`/api/finance_fournisseurs/${id}`], 'Fournisseur supprimé', 'Suppression impossible', showToast);
}

export async function deleteFinanceBudgetService(id, showToast = true) {
    return appel('deleteFinanceBudgetService', api.delete, [`/api/finance_budgets/${id}`], 'Enveloppe supprimée', 'Suppression impossible', showToast);
}

export async function deleteFinanceTauxTvaService(id, showToast = true) {
    return appel('deleteFinanceTauxTvaService', api.delete, [`/api/finance_taux_tvas/${id}`], 'Taux supprimé', 'Suppression impossible', showToast);
}

/** Télécharge un Blob sous le nom donné. */
export function telechargerBlob(blob, nom) {
    const url = window.URL.createObjectURL(blob);
    const lien = document.createElement('a');
    lien.href = url;
    lien.setAttribute('download', nom);
    document.body.appendChild(lien);
    lien.click();
    lien.remove();
    setTimeout(() => window.URL.revokeObjectURL(url), 2000);
}
