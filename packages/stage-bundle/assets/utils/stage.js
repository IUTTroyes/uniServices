/**
 * Conversions communes aux écrans du package Stages (réponses de l'API ↔ affichage).
 * Fonctions pures, sans dépendance : testées dans assets/tests/stage.test.js.
 */

/** « 2027-04-05T00:00:00+02:00 » ou « 2027-04-05 » → « 05/04/2027 » (sans décalage de fuseau) ; '' si vide. */
export const dateFr = (iso) => {
  if (!iso) return '';
  const parts = String(iso).substring(0, 10).split('-');
  return parts.length === 3 ? `${parts[2]}/${parts[1]}/${parts[0]}` : String(iso);
};

/** Libellés des statuts de convention affichés dans les écrans, par état de l'API. */
export const STATUT_PAR_ETAT = {
  ETAT_STAGE_DEPOSE: 'En attente',
  ETAT_STAGE_VALIDE: 'Validée',
  ETAT_STAGE_CONVENTION_IMPRIMEE: 'En cours de signature',
  ETAT_STAGE_CONVENTION_ENVOYEE: 'En cours de signature',
  ETAT_STAGE_CONVENTION_RECUE: 'Signée',
  ETAT_STAGE_REFUS: 'Rejetée',
  ETAT_STAGE_DISPENSE: 'Dispensé'
};

/** État de l'API → statut affiché (« Aucune » tant que l'étudiant n'a rien déposé). */
export const statutConvention = (etat) => STATUT_PAR_ETAT[etat] || 'Aucune';

/** Rendu <Tag> d'un statut de convention (libellé court, sévérité PrimeVue, icône) ; null pour « Aucune ». */
export const TAG_STATUT = {
  'En attente': { libelle: 'À valider', severite: 'warn', icone: 'pi pi-clock' },
  'Validée': { libelle: 'À imprimer', severite: 'info', icone: 'pi pi-print' },
  'En cours de signature': { libelle: 'En signature', severite: 'primary', icone: 'pi pi-pencil' },
  'Signée': { libelle: 'Signée', severite: 'success', icone: 'pi pi-check-circle' },
  'Rejetée': { libelle: 'Refusée', severite: 'danger', icone: 'pi pi-times-circle' },
  'Dispensé': { libelle: 'Dispensé', severite: 'secondary', icone: 'pi pi-verified' }
};
export const tagStatut = (statut) => TAG_STATUT[statut] || null;

/** Statut affiché → état de l'API ; « Aucune » dépend de l'ouverture de la saisie. */
export const etatDepuisStatut = (statut, saisieAutorisee) => {
  switch (statut) {
    case 'En attente': return 'ETAT_STAGE_DEPOSE';
    case 'Validée': return 'ETAT_STAGE_VALIDE';
    case 'En cours de signature': return 'ETAT_STAGE_CONVENTION_ENVOYEE';
    case 'Signée': return 'ETAT_STAGE_CONVENTION_RECUE';
    case 'Rejetée': return 'ETAT_STAGE_REFUS';
    case 'Dispensé': return 'ETAT_STAGE_DISPENSE';
    default: return saisieAutorisee ? 'ETAT_STAGE_AUTORISE' : 'ETAT_STAGE_INCOMPLET';
  }
};

/** Le dossier contient-il une demande (au-delà de la simple autorisation de saisie) ? */
export const aUneDemande = (etat) => !!etat && !['ETAT_STAGE_AUTORISE', 'ETAT_STAGE_INCOMPLET', 'ETAT_STAGE_DISPENSE'].includes(etat);

/** « M. Jean DUPONT » à partir d'un contact ({ civilite, prenom, nom }) ; `defaut` si pas de prénom. */
export const nomContact = (contact, defaut = '-') => (contact?.prenom
  ? `${contact.civilite || 'M.'} ${contact.prenom} ${contact.nom || ''}`.trim()
  : defaut);

/** Adresse sur une ligne : « 9 rue X, compl. - 10430 Ville (France) » ; `defaut` si pas de rue. */
export const adresseLigne = (adresse, defaut = '-') => {
  if (!adresse?.adresse) return defaut;
  const complements = [adresse.complement1, adresse.complement2].filter(Boolean).map(c => `, ${c}`).join('');
  return `${adresse.adresse}${complements} - ${adresse.codePostal || ''} ${adresse.ville || ''} (${adresse.pays || 'France'})`;
};

/** Identifiant d'une relation reçue en objet ({ id } / { '@id' }) ou en IRI (« /api/x/12 ») ; null sinon. */
export const idDepuisRelation = (rel) => {
  if (!rel) return null;
  if (typeof rel === 'object') {
    if (rel.id) return parseInt(rel.id, 10);
    rel = rel['@id'];
  }
  const id = parseInt(String(rel ?? '').split('/').pop(), 10);
  return Number.isNaN(id) ? null : id;
};

/**
 * Gratifications horaires des demandes d'une liste d'étudiants (lignes du tableau du responsable).
 * Les demandes refusées, les montants nuls et les montants qui ne sont pas horaires sont écartés ; null si aucun.
 */
export const statsGratification = (etudiants) => {
  const montants = (etudiants || [])
    .filter(e => e.hasStage && e.conventionStatus !== 'Rejetée' && (e.gratificationPeriode || 'H') === 'H')
    .map(e => Number(e.gratificationMontant))
    .filter(m => m > 0);
  if (!montants.length) return null;
  return {
    nombre: montants.length,
    maximum: Math.max(...montants),
    moyenne: montants.reduce((somme, m) => somme + m, 0) / montants.length
  };
};

/**
 * État de saisie d'un dossier ouvert et pas encore envoyé, pour le responsable.
 * Retourne null pour tout autre dossier.
 */
export function etatBrouillon(dossier) {
  if (dossier?.etatStage !== 'ETAT_STAGE_AUTORISE') return null;
  if (!dossier.saisieCommencee) return { libelle: 'Pas encore commencé', manques: [] };
  const manques = (dossier.elementsManquants || []).map((m) => m.libelle);
  return {
    libelle: manques.length
      ? `Brouillon : ${manques.length} élément${manques.length > 1 ? 's' : ''} manquant${manques.length > 1 ? 's' : ''}`
      : 'Brouillon complet, non envoyé',
    manques,
  };
}
