import api from '@helpers/axios';
import apiCall from '@helpers/apiCall';

const urlSemestre = (id) => `/api/intranet/previsionnel/semestres/${id}`;
const contexteAnnuel = 'ressource';

const appel = async (nom, methode, args, succes, erreur, showToast) => {
  try {
    return await apiCall(methode, args, succes, erreur, showToast);
  } catch (error) {
    console.error(`Erreur dans ${nom}:`, error);
    throw error;
  }
};

export const viderPrevisionnelService = (id, ids, showToast = true) => appel(
  'viderPrevisionnelService',
  api.delete,
  [`${urlSemestre(id)}/lignes`, { data: { ids }, contexteAnnuel }],
  'Prévisionnel vidé',
  'Impossible de vider le prévisionnel.',
  showToast,
);

// Import et copie : l'écran affiche lui-même le nombre de lignes ajoutées et l'erreur détaillée.
export const importerPrevisionnelService = (id, lignes, showToast = false) => appel(
  'importerPrevisionnelService',
  api.post,
  [`${urlSemestre(id)}/import`, { lignes }, { contexteAnnuel }],
  'Prévisionnel importé',
  'Impossible d’importer le prévisionnel.',
  showToast,
);

export const copierPrevisionnelService = (id, source, showToast = false) => appel(
  'copierPrevisionnelService',
  api.post,
  [`${urlSemestre(id)}/copie`, { source }, { contexteAnnuel }],
  'Prévisionnel copié',
  'Impossible de copier le prévisionnel.',
  showToast,
);
