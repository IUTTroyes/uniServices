import api from '@helpers/axios';
import apiCall from '@helpers/apiCall';

/** apiCall dans un try/catch qui journalise puis relance. */
const appel = async <T>(nom: string, methode: any, args: any[], succes: string, erreur: string, showToast: boolean): Promise<T> => {
  try {
    return await apiCall(methode, args, succes, erreur, showToast);
  } catch (error) {
    console.error(`Erreur dans ${nom}:`, error);
    throw error;
  }
};

export interface CommissionColumnUeLink {
  id: number;
  numero: number;
  label: string;
  libelle: string;
  coefficient: number;
  ects: number;
  color: string;
  competenceNomCourt?: string | null;
  competenceCouleur?: string | null;
}

export interface CommissionColumn {
  key: string;
  label: string;
  type: 'ue' | 'enseignement';
  parentKey?: string | null;
  coefficient?: number | null;
  ects?: number | null;
  sublabel?: string | null;
  nature?: 'ressource' | 'sae' | 'matiere' | 'ue';
  enseignementId?: number | null;
  ues?: CommissionColumnUeLink[] | null;
  color?: string | null;
  competenceNomCourt?: string | null;
  competenceCouleur?: string | null;
}

export interface CommissionRow {
  scolariteSemestreId: number;
  etudiantId: number | null;
  nom: string;
  prenom: string;
  cells: Record<string, number | null>;
  moyenne: number | null;
  rang?: number | null;
  decision?: boolean | null;
  decisionLibelle: string;
  propositionCalculee?: boolean | null;
  decisionJury?: boolean;
  motifJury?: string | null;
  uesValidees: number;
  numeroEtudiant?: string | null;
  dateNaissance?: string | null;
  bac?: string | null;
}

export interface CommissionStatistiques {
  effectif?: number;
  moyennePromo?: number | null;
  min?: number | null;
  max?: number | null;
  valides?: number;
  tauxReussite?: number | null;
}

export interface CommissionViewData {
  empreinte: string;
  erreurs: string[];
  validation: { etat: 'ouverte' | 'validee'; numeroRevision?: number; revision?: CommissionRevision };
  mode: 'apc' | 'classique';
  modeLibelle: string;
  semestre: { id: number; libelle: string };
  columns: CommissionColumn[];
  columnsByEnseignement?: CommissionColumn[];
  rows: CommissionRow[];
  statistiques: CommissionStatistiques;
}

// ----------------------------------------------
// ------------------- GET ----------------------
// ----------------------------------------------

/**
 * Récupère les données de la sous-commission pour un semestre donné.
 */
export const getCommissionSemestreService = async (semestreId: number | string, showToast = false): Promise<CommissionViewData> =>
  appel('getCommissionSemestreService', api.get, [`/api/intranet/commissions/semestre/${semestreId}`], 'Sous-commission chargée', 'Impossible de charger la commission pour ce semestre.', showToast);

export interface JuryDecision { inscriptionId: number; decision: boolean; motif?: string | null }
export interface CommissionRevision {
  id: number; numero: number; valideLe: string;
  validePar: { id: number; nom: string; prenom: string };
  invalideeLe: string | null; motifReouverture: string | null; vue: CommissionViewData;
  restaureeDepuis: number | null; motifRestauration: string | null;
}
export const getHistoriqueCommissionService = async (id: number, showToast = false): Promise<CommissionRevision[]> =>
  appel('getHistoriqueCommissionService', api.get, [`/api/intranet/commissions/semestre/${id}/historique`], 'Historique chargé', "Impossible de charger l'historique.", showToast);

// ----------------------------------------------
// ------------------- UPDATE -------------------
// ----------------------------------------------
// Actions métier du jury : l'écran affiche l'erreur dans le dialogue concerné (empreinte périmée, motif…), d'où showToast false par défaut.

export const validerCommissionService = async (id: number, empreinte: string, decisions: JuryDecision[], showToast = false): Promise<CommissionViewData> =>
  appel('validerCommissionService', api.post, [`/api/intranet/commissions/semestre/${id}/valider`, { empreinte, decisions }], 'Sous-commission validée', 'Impossible de valider la sous-commission.', showToast);
export const rouvrirCommissionService = async (id: number, numeroRevision: number, motif: string, showToast = false): Promise<CommissionViewData> =>
  appel('rouvrirCommissionService', api.post, [`/api/intranet/commissions/semestre/${id}/rouvrir`, { numeroRevision, motif }], 'Sous-commission rouverte', 'Impossible de rouvrir la sous-commission.', showToast);
export const restaurerCommissionService = async (id: number, numeroSource: number, numeroRevision: number, motif: string, showToast = false): Promise<CommissionViewData> =>
  appel('restaurerCommissionService', api.post, [`/api/intranet/commissions/semestre/${id}/restaurer`, { numeroSource, numeroRevision, motif }], 'Révision restaurée', 'Impossible de restaurer la révision.', showToast);
