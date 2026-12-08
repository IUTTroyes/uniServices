import api from '@helpers/axios';
import { ecrire, lire } from './appel';

const base = '/api/unifolio/admin';

export const adminService = {
  grilles() {
    return lire('adminService.grilles', api.get, [`${base}/grilles`]);
  },
  grille(uuid) {
    return lire('adminService.grille', api.get, [`${base}/grilles/${uuid}`], 'Grille introuvable.');
  },
  creerGrille(donnees) {
    return ecrire('adminService.creerGrille', api.post, [`${base}/grilles`, donnees], 'Grille créée', 'Création impossible.');
  },
  modifierGrille(uuid, donnees) {
    return ecrire('adminService.modifierGrille', api.patch, [`${base}/grilles/${uuid}`, donnees], 'Grille enregistrée', 'Enregistrement impossible.');
  },
  supprimerGrille(uuid) {
    return ecrire('adminService.supprimerGrille', api.delete, [`${base}/grilles/${uuid}`], 'Grille supprimée', 'Suppression impossible.');
  },
  nouvelleVersion(uuid) {
    return ecrire('adminService.nouvelleVersion', api.post, [`${base}/grilles/${uuid}/brouillon`], 'Nouvelle version en brouillon');
  },
  enregistrerBrouillon(uuid, contenu) {
    return ecrire('adminService.enregistrerBrouillon', api.put, [`${base}/grilles/${uuid}/brouillon`, contenu], 'Brouillon enregistré', 'Enregistrement impossible.');
  },
  abandonnerBrouillon(uuid) {
    return ecrire('adminService.abandonnerBrouillon', api.delete, [`${base}/grilles/${uuid}/brouillon`], 'Brouillon abandonné');
  },
  publier(uuid) {
    return ecrire('adminService.publier', api.post, [`${base}/grilles/${uuid}/publier`], 'Grille publiée', 'Publication impossible.');
  },
  dupliquer(uuid, donnees) {
    return ecrire('adminService.dupliquer', api.post, [`${base}/grilles/${uuid}/dupliquer`, donnees], 'Copie créée : adaptez-la puis publiez-la', 'Copie impossible.');
  },
  formations() {
    return lire('adminService.formations', api.get, [`${base}/formations`]);
  },
  parametrerFormation(id, donnees) {
    return ecrire('adminService.parametrerFormation', api.put, [`${base}/formations/${id}`, donnees], 'Paramétrage enregistré', 'Enregistrement impossible.');
  },
};

export default adminService;
