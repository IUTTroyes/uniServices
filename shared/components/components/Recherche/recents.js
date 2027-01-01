/**
 * Derniers résultats ouverts depuis la recherche, mémorisés dans ce navigateur et propres à chaque compte.
 * Ils ne donnent aucun droit : l'écran visé contrôle l'accès comme d'habitude.
 */
const MAXIMUM = 6;
const cle = (compte) => `uniservices:recherche:recents:${compte}`;

export const lireRecents = (compte) => {
  if (!compte) return [];
  try {
    const liste = JSON.parse(localStorage.getItem(cle(compte)) ?? '[]');
    return Array.isArray(liste) ? liste.filter((element) => typeof element?.lien === 'string') : [];
  } catch {
    return [];
  }
};

export const ajouterRecent = (compte, { type, id, titre, sousTitre, icone, lien }) => {
  if (!compte || !lien) return;
  const liste = [{ type, id, titre, sousTitre, icone, lien }, ...lireRecents(compte).filter((element) => element.lien !== lien)];
  try {
    localStorage.setItem(cle(compte), JSON.stringify(liste.slice(0, MAXIMUM)));
  } catch {
    // Stockage indisponible (navigation privée) : la recherche fonctionne sans mémoire.
  }
};

export const effacerRecents = (compte) => {
  try {
    localStorage.removeItem(cle(compte));
  } catch {
    // Rien à effacer.
  }
};
