import api from '@helpers/axios';
import { ecrire, lire } from './appel';

const base = '/api/unifolio/evaluations';

export const evaluationService = {
  file() {
    return lire('evaluationService.file', api.get, [`${base}/file`]);
  },
  etudiant(campagne, etudiant) {
    return lire('evaluationService.etudiant', api.get, [`${base}/etudiants/${campagne}/${etudiant}`]);
  },
  trace(uuid) {
    return lire('evaluationService.trace', api.get, [`${base}/traces/${uuid}`]);
  },
  /** cible : { rattachement } pour une trace, { scolarite, type, id } pour un bilan */
  ouvrir(cible) {
    return lire('evaluationService.ouvrir', api.post, [base, cible]);
  },
  lire(uuid) {
    return lire('evaluationService.lire', api.get, [`${base}/${uuid}`]);
  },
  enregistrer(uuid, donnees) {
    return ecrire('evaluationService.enregistrer', api.put, [`${base}/${uuid}`, donnees], 'Évaluation enregistrée', 'Enregistrement impossible.');
  },
  rendre(uuid, visibleEtudiant = true) {
    return ecrire('evaluationService.rendre', api.post, [`${base}/${uuid}/rendre`, { visibleEtudiant }], 'Évaluation rendue');
  },
  demanderRevision(uuid, motif) {
    return ecrire('evaluationService.demanderRevision', api.post, [`${base}/${uuid}/revision`, { motif }], 'Révision demandée à l\'étudiant');
  },
  rouvrir(uuid) {
    return ecrire('evaluationService.rouvrir', api.post, [`${base}/${uuid}/rouvrir`], 'Évaluation rouverte');
  },
  supprimer(uuid) {
    return ecrire('evaluationService.supprimer', api.delete, [`${base}/${uuid}`], 'Évaluation supprimée', 'Suppression impossible.');
  },
};

const lotUrl = (portee) => (portee.type === 'trace'
  ? `${base}/lot/trace/${portee.uuid}`
  : `${base}/lot/bilans/${portee.campagne}/${portee.etudiant}`);

/**
 * Évaluation en lot : tous les points d'une trace (`{ type: 'trace', uuid }`) ou de l'année d'un étudiant
 * (`{ type: 'bilans', campagne, etudiant }`) en une seule opération.
 */
export const lotService = {
  charger(portee) {
    return lire('lotService.charger', api.get, [lotUrl(portee)]);
  },
  /** items : [{ cle, appreciation?, reponses? }] */
  enregistrer(portee, items) {
    return ecrire('lotService.enregistrer', api.put, [lotUrl(portee), { items }], 'Évaluation enregistrée', 'Enregistrement impossible.');
  },
  rendre(portee, visibleEtudiant = true) {
    return ecrire('lotService.rendre', api.post, [`${lotUrl(portee)}/rendre`, { visibleEtudiant }], 'Évaluation rendue');
  },
  rouvrir(portee, cles = null) {
    return ecrire('lotService.rouvrir', api.post, [`${lotUrl(portee)}/rouvrir`, cles ? { cles } : {}], 'Points rouverts');
  },
  demanderRevision(portee, motif) {
    return ecrire('lotService.demanderRevision', api.post, [`${lotUrl(portee)}/revision`, { motif }], 'Révision demandée à l\'étudiant');
  },
};

export const commentaireService = {
  lister(traceUuid) {
    return lire('commentaireService.lister', api.get, [`/api/unifolio/traces/${traceUuid}/commentaires`]);
  },
  ajouter(traceUuid, { contenu, rattachement = null, parent = null }) {
    return ecrire('commentaireService.ajouter', api.post, [`/api/unifolio/traces/${traceUuid}/commentaires`, { contenu, rattachement, parent }], 'Commentaire envoyé', 'Commentaire non envoyé.');
  },
};

export default evaluationService;
