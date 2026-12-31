/**
 * Réglages d'affichage (confort de lecture) : valeurs, profils de départ, cache du navigateur et application à la page.
 * On ne mémorise que des réglages, jamais un handicap ni le profil choisi (données de santé).
 */
export const REGLAGES_PAR_DEFAUT = Object.freeze({
  theme: null,
  tailleTexte: 'normale',
  liensSoulignes: false,
  espacementTexte: false,
  reduireAnimations: false,
});

export const TAILLES_TEXTE = [
  { valeur: 'normale', libelle: 'Normale' },
  { valeur: 'grande', libelle: 'Grande' },
  { valeur: 'tres_grande', libelle: 'Très grande' },
];

/** Un profil coche des réglages ; il n'est pas enregistré. */
export const PROFILS = [
  { code: 'vision', libelle: 'Vision', reglages: { tailleTexte: 'grande', liensSoulignes: true } },
  { code: 'lecture', libelle: 'Lecture', reglages: { espacementTexte: true } },
  { code: 'attention', libelle: 'Attention', reglages: { reduireAnimations: true } },
];

const CLE_CACHE = 'uniservices.affichage';

/** Ne garde que les réglages connus et valides. */
export function normaliser(source) {
  const reglages = { ...REGLAGES_PAR_DEFAUT };
  if (['clair', 'sombre'].includes(source?.theme)) reglages.theme = source.theme;
  if (TAILLES_TEXTE.some(taille => taille.valeur === source?.tailleTexte)) reglages.tailleTexte = source.tailleTexte;
  for (const cle of ['liensSoulignes', 'espacementTexte', 'reduireAnimations']) {
    if (typeof source?.[cle] === 'boolean') reglages[cle] = source[cle];
  }
  return reglages;
}

export const estParDefaut = reglages => Object.entries(REGLAGES_PAR_DEFAUT).every(([cle, valeur]) => reglages[cle] === valeur);

/** { reglages, origine } : origine désigne le compte dont viennent les réglages, null s'ils ont été choisis hors connexion. */
export function lireCache() {
  try {
    const cache = JSON.parse(window.localStorage.getItem(CLE_CACHE));
    return { reglages: normaliser(cache?.reglages), origine: cache?.origine ?? null };
  } catch {
    return { reglages: { ...REGLAGES_PAR_DEFAUT }, origine: null };
  }
}

export function ecrireCache(reglages, origine) {
  try {
    window.localStorage.setItem(CLE_CACHE, JSON.stringify({ reglages, origine }));
  } catch {
    // Stockage indisponible (navigation privée) : les réglages valent pour la page en cours.
  }
}

export function appliquerAuDocument(reglages, racine = document.documentElement) {
  racine.classList.toggle('a11y-texte-grand', reglages.tailleTexte === 'grande');
  racine.classList.toggle('a11y-texte-tres-grand', reglages.tailleTexte === 'tres_grande');
  racine.classList.toggle('a11y-liens', reglages.liensSoulignes);
  racine.classList.toggle('a11y-espacement', reglages.espacementTexte);
  racine.classList.toggle('a11y-animations', reglages.reduireAnimations);
}
