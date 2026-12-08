import api from '@helpers/axios';
import { ecrire, lire } from './appel';
import { apiBaseUrl } from './traceService';

const base = '/api/unifolio/portfolios';
const modeles = '/api/unifolio/admin/modeles';

export const portfolioService = {
  liste() {
    return lire('portfolioService.liste', api.get, [base]);
  },
  lire(uuid) {
    return lire('portfolioService.lire', api.get, [`${base}/${uuid}`]);
  },
  donnees(uuid) {
    return lire('portfolioService.donnees', api.get, [`${base}/${uuid}/donnees`]);
  },
  renommer(uuid, titre) {
    return ecrire('portfolioService.renommer', api.patch, [`${base}/${uuid}`, { titre }], 'Portfolio renommé');
  },
  ajouterPage(uuid, titre) {
    return ecrire('portfolioService.ajouterPage', api.post, [`${base}/${uuid}/pages`, { titre }], 'Page ajoutée');
  },
  renommerPage(uuid, page, titre) {
    return ecrire('portfolioService.renommerPage', api.patch, [`${base}/${uuid}/pages/${page}`, { titre }], 'Page renommée');
  },
  supprimerPage(uuid, page) {
    return ecrire('portfolioService.supprimerPage', api.delete, [`${base}/${uuid}/pages/${page}`], 'Page supprimée', 'Suppression impossible.');
  },
  ordonnerPages(uuid, uuids) {
    return ecrire('portfolioService.ordonnerPages', api.put, [`${base}/${uuid}/pages/ordre`, { uuids }], 'Ordre des pages enregistré');
  },
  enregistrerBlocs(uuid, page, blocs, version) {
    return ecrire('portfolioService.enregistrerBlocs', api.put, [`${base}/${uuid}/pages/${page}/blocs`, { blocs, version }], 'Page enregistrée', 'Enregistrement impossible.');
  },
  // ----- Vitrine, partage, publication (lot 6) -----
  creerVitrine(titre = null) {
    return ecrire('portfolioService.creerVitrine', api.post, [`${base}/vitrine`, titre ? { titre } : {}], 'Vitrine créée', 'Création impossible.');
  },
  copierVersVitrine(uuid, pages = []) {
    return ecrire('portfolioService.copierVersVitrine', api.post, [`${base}/${uuid}/copier-vers-vitrine`, { pages }], 'Pages copiées dans votre vitrine', 'Copie impossible.');
  },
  partage(uuid) {
    return lire('portfolioService.partage', api.get, [`${base}/${uuid}/partage`]);
  },
  modifierPartage(uuid, donnees) {
    return ecrire('portfolioService.modifierPartage', api.patch, [`${base}/${uuid}/partage`, donnees], 'Partage enregistré');
  },
  publier(uuid) {
    return ecrire('portfolioService.publier', api.post, [`${base}/${uuid}/publier`], 'Portfolio publié', 'Publication impossible.');
  },
  depublier(uuid) {
    return ecrire('portfolioService.depublier', api.delete, [`${base}/${uuid}/publication`], 'Portfolio retiré de la publication');
  },
  // ----- Apparence et logo -----
  apparence(uuid, theme) {
    return ecrire('portfolioService.apparence', api.put, [`${base}/${uuid}/apparence`, theme], 'Apparence enregistrée : republiez le portfolio pour l\'appliquer en ligne');
  },
  definirLogo(uuid, fichier) {
    const donnees = new FormData();
    donnees.append('logo', fichier);

    return ecrire('portfolioService.definirLogo', api.post, [`${base}/${uuid}/logo`, donnees, { headers: { 'Content-Type': 'multipart/form-data' } }], 'Logo enregistré');
  },
  retirerLogo(uuid) {
    return ecrire('portfolioService.retirerLogo', api.delete, [`${base}/${uuid}/logo`], 'Logo retiré');
  },
  urlLogo: (uuid) => `${apiBaseUrl()}${base}/${uuid}/logo`,
  /** Adresses de téléchargement (le cookie d'authentification accompagne la navigation). */
  exportZip: (uuid) => `${apiBaseUrl()}${base}/${uuid}/export.zip`,
  exportPdf: (uuid) => `${apiBaseUrl()}${base}/${uuid}/export.pdf`,
};

export const moderationService = {
  liste() {
    return lire('moderationService.liste', api.get, ['/api/unifolio/admin/publications']);
  },
  moderer(uuid, motif) {
    return ecrire('moderationService.moderer', api.post, [`/api/unifolio/admin/publications/${uuid}/moderer`, { motif }], 'Publication retirée', 'Modération impossible.');
  },
  retablir(uuid) {
    return ecrire('moderationService.retablir', api.post, [`/api/unifolio/admin/publications/${uuid}/retablir`], 'Publication rétablie');
  },
};

export const cvService = {
  lire() {
    return lire('cvService.lire', api.get, ['/api/unifolio/cv']);
  },
  enregistrer(document) {
    return ecrire('cvService.enregistrer', api.put, ['/api/unifolio/cv', document], 'CV enregistré', 'Enregistrement impossible.');
  },
};

export const modeleService = {
  liste() {
    return lire('modeleService.liste', api.get, [modeles]);
  },
  creer(donnees) {
    return ecrire('modeleService.creer', api.post, [modeles, donnees], 'Modèle créé', 'Création impossible.');
  },
  lire(uuid) {
    return lire('modeleService.lire', api.get, [`${modeles}/${uuid}`]);
  },
  modifier(uuid, donnees) {
    return ecrire('modeleService.modifier', api.patch, [`${modeles}/${uuid}`, donnees], 'Modèle enregistré', 'Enregistrement impossible.');
  },
  definirStructure(uuid, pages) {
    return ecrire('modeleService.definirStructure', api.put, [`${modeles}/${uuid}/structure`, { pages }], 'Modèle enregistré', 'Enregistrement impossible.');
  },
  dupliquer(uuid, donnees = {}) {
    return ecrire('modeleService.dupliquer', api.post, [`${modeles}/${uuid}/dupliquer`, donnees], 'Copie créée', 'Copie impossible.');
  },
  supprimer(uuid) {
    return ecrire('modeleService.supprimer', api.delete, [`${modeles}/${uuid}`], 'Modèle supprimé', 'Suppression impossible.');
  },
};

/** Liste de messages d'une erreur 422 (une seule requête peut signaler plusieurs anomalies). */
export const messagesErreur = (e, defaut = 'Action impossible.') => {
  const liste = e?.response?.data?.erreurs;
  if (Array.isArray(liste) && liste.length) return liste;

  return [e?.response?.data?.message || e?.response?.data?.detail || defaut];
};
