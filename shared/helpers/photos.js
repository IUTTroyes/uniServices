const baseURL = import.meta.env.VITE_BASE_URL || '';

/**
 * Adresse d'une photo. Celles des étudiants passent par l'API, qui contrôle les droits (cookie de session) ; celles du
 * personnel restent des fichiers statiques.
 */
export const urlPhoto = (nom, dossier) => {
  if (!nom) return null;
  if (nom.startsWith('http') || nom.startsWith('/')) return nom;
  return dossier === 'photos_etudiants'
    ? `${baseURL}/api/photos/etudiants/${encodeURIComponent(nom)}`
    : `/common-images/${dossier}/${nom}`;
};
