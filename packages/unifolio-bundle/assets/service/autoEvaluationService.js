import api from '@helpers/axios';
import { ecrire, lire } from './appel';

const base = '/api/unifolio/auto-evaluations';

export const autoEvaluationService = {
  bilan(scolariteId = null) {
    return lire('autoEvaluationService.bilan', api.get, [`${base}/bilan`, { params: scolariteId ? { scolarite: scolariteId } : {} }]);
  },
  /** cible : { rattachement } pour une trace, { scolarite, type, id } pour un bilan. Ouverture idempotente : sans toast. */
  ouvrir(cible) {
    return lire('autoEvaluationService.ouvrir', api.post, [base, cible]);
  },
  lire(uuid) {
    return lire('autoEvaluationService.lire', api.get, [`${base}/${uuid}`]);
  },
  enregistrer(uuid, donnees) {
    return ecrire('autoEvaluationService.enregistrer', api.put, [`${base}/${uuid}`, donnees], 'Auto-évaluation enregistrée', 'Enregistrement impossible.');
  },
  soumettre(uuid) {
    return ecrire('autoEvaluationService.soumettre', api.post, [`${base}/${uuid}/soumettre`], 'Auto-évaluation soumise');
  },
  reprendre(uuid) {
    return ecrire('autoEvaluationService.reprendre', api.post, [`${base}/${uuid}/reprendre`], 'Vous pouvez à nouveau modifier votre auto-évaluation');
  },
  supprimer(uuid) {
    return ecrire('autoEvaluationService.supprimer', api.delete, [`${base}/${uuid}`], 'Auto-évaluation supprimée', 'Suppression impossible.');
  },
};

/** Score (0-1) → pourcentage arrondi, ou null. */
export const pourcentage = (score) => (score === null || score === undefined ? null : Math.round(score * 100));

export default autoEvaluationService;
