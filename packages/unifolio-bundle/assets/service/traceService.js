import api from '@helpers/axios';
import { ecrire, lire } from './appel';

const base = '/api/unifolio/traces';

export const apiBaseUrl = () => import.meta.env.VITE_BASE_URL || '';

/** URL absolue d'un fichier de preuve (servi par l'API, cookie d'authentification). */
export const urlFichier = (chemin, telecharger = false) =>
  chemin ? `${apiBaseUrl()}${chemin}${telecharger ? '?telecharger=1' : ''}` : null;

export const traceService = {
  lister(filtres = {}) {
    const params = Object.fromEntries(Object.entries(filtres).filter(([, v]) => v !== null && v !== '' && v !== undefined));
    return lire('traceService.lister', api.get, [base, { params }]);
  },
  lire(uuid) {
    return lire('traceService.lire', api.get, [`${base}/${uuid}`]);
  },
  creer(donnees) {
    return ecrire('traceService.creer', api.post, [base, donnees], 'Trace enregistrée', 'Enregistrement impossible.');
  },
  modifier(uuid, donnees) {
    return ecrire('traceService.modifier', api.patch, [`${base}/${uuid}`, donnees], 'Trace enregistrée', 'Enregistrement impossible.');
  },
  supprimer(uuid) {
    return ecrire('traceService.supprimer', api.delete, [`${base}/${uuid}`], 'Trace supprimée', 'Suppression impossible.');
  },
  deposer(uuid) {
    return ecrire('traceService.deposer', api.post, [`${base}/${uuid}/deposer`], 'Trace déposée : elle pourra être évaluée par vos enseignants', 'Dépôt impossible.');
  },
  remettreEnBrouillon(uuid) {
    return ecrire('traceService.remettreEnBrouillon', api.post, [`${base}/${uuid}/brouillon`], 'Trace remise en brouillon');
  },
  definirRattachements(uuid, rattachements) {
    return ecrire('traceService.definirRattachements', api.put, [`${base}/${uuid}/rattachements`, { rattachements }], 'Rattachements enregistrés');
  },
  /** Le type est déduit du format réel par le serveur si `type` est null. */
  ajouterFichier(uuid, fichier, { type = null, legende = null, onProgress = null } = {}) {
    const form = new FormData();
    form.append('fichier', fichier);
    if (type) form.append('type', type);
    if (legende) form.append('legende', legende);
    return ecrire('traceService.ajouterFichier', api.post, [`${base}/${uuid}/medias`, form, {
      headers: { 'Content-Type': 'multipart/form-data' },
      onUploadProgress: onProgress ? (e) => onProgress(e.total ? Math.round((e.loaded * 100) / e.total) : 0) : undefined,
    }], 'Fichier ajouté', 'Envoi impossible.');
  },
  ajouterMedia(uuid, donnees) {
    return ecrire('traceService.ajouterMedia', api.post, [`${base}/${uuid}/medias`, donnees], 'Preuve ajoutée');
  },
  modifierMedia(uuid, id, donnees) {
    return ecrire('traceService.modifierMedia', api.patch, [`${base}/${uuid}/medias/${id}`, donnees], 'Preuve modifiée');
  },
  supprimerMedia(uuid, id) {
    return ecrire('traceService.supprimerMedia', api.delete, [`${base}/${uuid}/medias/${id}`], 'Preuve supprimée', 'Suppression impossible.');
  },
  ordonnerMedias(uuid, ids) {
    return ecrire('traceService.ordonnerMedias', api.put, [`${base}/${uuid}/medias/ordre`, { ids }], 'Ordre des preuves enregistré');
  },
  scolarites() {
    return lire('traceService.scolarites', api.get, ['/api/unifolio/scolarites']);
  },
  referentiel(scolariteId = null) {
    return lire('traceService.referentiel', api.get, ['/api/unifolio/referentiel', { params: scolariteId ? { scolarite: scolariteId } : {} }]);
  },
};

/** Message d'erreur lisible depuis une réponse 422 de l'API UniFolio. */
export const messageErreur = (e, defaut = 'Une erreur est survenue.') =>
  e?.response?.data?.erreurs?.join(' ') || e?.response?.data?.message || e?.response?.data?.detail || defaut;

export default traceService;
