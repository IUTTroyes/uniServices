import api from '@helpers/axios';
import { ecrire, lire } from './appel';

const base = '/api/unifolio/admin/campagnes';

export const campagneService = {
  liste() {
    return lire('campagneService.liste', api.get, [base]);
  },
  options() {
    return lire('campagneService.options', api.get, [`${base}/options`]);
  },
  creer(donnees) {
    return ecrire('campagneService.creer', api.post, [base, donnees], 'Campagne créée', 'Création impossible.');
  },
  lire(uuid) {
    return lire('campagneService.lire', api.get, [`${base}/${uuid}`]);
  },
  modifier(uuid, donnees) {
    return ecrire('campagneService.modifier', api.patch, [`${base}/${uuid}`, donnees], 'Campagne enregistrée', 'Enregistrement impossible.');
  },
  supprimer(uuid) {
    return ecrire('campagneService.supprimer', api.delete, [`${base}/${uuid}`], 'Campagne supprimée', 'Suppression impossible.');
  },
  cloturer(uuid) {
    return ecrire('campagneService.cloturer', api.post, [`${base}/${uuid}/cloturer`], 'Campagne clôturée', 'Clôture impossible.');
  },
  affectations(uuid) {
    return lire('campagneService.affectations', api.get, [`${base}/${uuid}/affectations`]);
  },
  /** { evaluateur, etudiants?: [ids], groupe?: id } ; sans étudiants ni groupe = toute la campagne */
  affecter(uuid, donnees) {
    return ecrire('campagneService.affecter', api.post, [`${base}/${uuid}/affectations`, donnees], 'Affectations enregistrées');
  },
  desaffecter(uuid, donnees) {
    return ecrire('campagneService.desaffecter', api.delete, [`${base}/${uuid}/affectations`, { data: donnees }], 'Affectations retirées');
  },
};

export default campagneService;
